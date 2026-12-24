<?php

/** Completa la plantilla de Excel de VUT sin cargar todas las filas en memoria. */
final class ReporteVut {
    private const PLANTILLA = __DIR__ . '/../Views/ventanilla/reporte.xlsx';
    private const HOJA = 'xl/worksheets/sheet1.xml';

    public static function descargar(iterable $filas): void {
        $dir = sys_get_temp_dir() . '/vut-' . bin2hex(random_bytes(16));
        if (!mkdir($dir, 0700)) {
            throw new RuntimeException('No se pudo preparar el reporte.');
        }
        $archivo = $dir . '/tramites.xlsx';
        $hoja = $dir . '/datos.xml';
        try {
            if (!copy(self::PLANTILLA, $archivo)) {
                throw new RuntimeException('No se pudo abrir la plantilla del reporte.');
            }
            if (class_exists(ZipArchive::class)) {
                $zip = new ZipArchive();
                if ($zip->open($archivo) !== true) {
                    throw new RuntimeException('Plantilla de Excel no disponible.');
                }
                self::escribirHoja($hoja, $zip->getFromName(self::HOJA), $filas);
                if (!$zip->addFile($hoja, self::HOJA) || !$zip->close()) {
                    throw new RuntimeException('No se pudo cerrar el reporte.');
                }
            } else {
                // Las instalaciones PHP sin ext-zip pueden usar el soporte ZIP de Phar.
                $zip = new PharData($archivo);
                self::escribirHoja($hoja, $zip[self::HOJA]->getContent(), $filas);
                $zip->addFile($hoja, self::HOJA);
                unset($zip);
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="Tramites-VUT.xlsx"');
            header('Cache-Control: private, no-store');
            readfile($archivo);
        } finally {
            unset($zip);
            if (is_file($hoja)) unlink($hoja);
            if (is_file($archivo)) unlink($archivo);
            rmdir($dir);
        }
    }

    private static function escribirHoja(string $ruta, string $base, iterable $filas): void {
        $inicio = strpos($base, '<x:row r="2"');
        $fin = strpos($base, '<x:pageMargins');
        if ($inicio === false || $fin === false) {
            throw new RuntimeException('Estructura de plantilla VUT no válida.');
        }
        $stream = fopen($ruta, 'wb');
        if (!$stream) throw new RuntimeException('No se pudo abrir la hoja.');
        try {
            self::escribir($stream, substr($base, 0, $inicio));
            $n = 1;
            foreach ($filas as $fila) {
                if (++$n > 1048576) {
                    throw new InvalidArgumentException('Hay demasiadas filas. Reduce el rango de fechas.');
                }
                $modalidad = implode(' / ', array_filter([$fila['modalidad'], $fila['detalle']], static fn($v) => (string)$v !== ''));
                $datos = ['A'=>$fila['folio'], 'B'=>$fila['ingreso'], 'C'=>$fila['estado'],
                    'D'=>$fila['materia'], 'E'=>$fila['nombre_tramite'], 'F'=>$modalidad, 'G'=>$fila['titular']];
                $celdas = '';
                foreach ($datos as $col => $valor) {
                    $valor = (string)$valor;
                    if ($col === 'B') {
                        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', substr($valor, 0, 10), new DateTimeZone('UTC'));
                        if ($fecha && $fecha->format('Y-m-d') === substr($valor, 0, 10)) {
                            $serie = intdiv($fecha->getTimestamp(), 86400) + 25569;
                            $celdas .= '<x:c r="B'.$n.'" s="11"><x:v>'.$serie.'</x:v></x:c>';
                        }
                        continue;
                    }
                    // Texto explícito, nunca fórmulas procedentes de la captura.
                    $valor = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $valor);
                    $texto = htmlspecialchars($valor, ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
                    $estilo = $col === 'A' ? 9 : 8;
                    $celdas .= '<x:c r="'.$col.$n.'" s="'.$estilo.'" t="inlineStr"><x:is><x:t xml:space="preserve">'
                        . $texto . '</x:t></x:is></x:c>';
                }
                self::escribir($stream, '<x:row r="'.$n.'">'.$celdas.'</x:row>');
            }
            self::escribir($stream, '</x:sheetData><x:autoFilter ref="A1:G'.$n.'"/>' . substr($base, $fin));
        } finally {
            fclose($stream);
        }
    }

    private static function escribir($stream, string $xml): void {
        if (fwrite($stream, $xml) !== strlen($xml)) {
            throw new RuntimeException('No se pudo completar la hoja.');
        }
    }
}
