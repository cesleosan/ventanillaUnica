<?php
// Alta de capturistas solo desde la consola local. Entrada: vut.nombre.apellido|NOMBRE COMPLETO
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function altaCapturistasVut(PDO $db, array $lineas, bool $crear): array {
    $lista = [];
    foreach ($lineas as $indice => $linea) {
        if (trim($linea) === '') continue;
        $campos = array_map('trim', explode('|', $linea));
        if (count($campos) !== 2 || !preg_match('/^vut\.[a-z0-9._-]{3,46}$/D', $campos[0])
            || !preg_match("/^[\\p{L} .'-]{3,150}$/uD", $campos[1]) || isset($lista[$campos[0]])) {
            throw new InvalidArgumentException('Revisa el formato o usuario repetido en la línea ' . ($indice + 1));
        }
        $lista[$campos[0]] = preg_replace('/ +/', ' ', $campos[1]);
    }
    if (!$lista) throw new InvalidArgumentException('Se esperaba una lista de usuarios por entrada estándar.');

    $existe = $db->prepare("SELECT usuario, modulo, activo FROM usuarios
        WHERE usuario = ? OR (modulo = 'VUT' AND TRIM(nombre_completo) = ?) LIMIT 1");
    $insertar = $db->prepare("INSERT INTO usuarios
        (usuario, nombre_completo, password, rol, modulo, activo)
        VALUES (?, ?, ?, 'capturista', 'VUT', 1)");
    $verificar = $db->prepare("SELECT password FROM usuarios WHERE usuario = ? AND modulo = 'VUT'
        AND rol = 'capturista' AND activo = 1");
    $claves = [];
    $db->beginTransaction();
    try {
        foreach ($lista as $usuario => $nombre) {
            $existe->execute([$usuario, $nombre]);
            $actual = $existe->fetch(PDO::FETCH_ASSOC);
            if ($actual) {
                $estado = $actual['modulo'] !== 'VUT' ? 'ocupado en otro módulo' :
                    ($actual['activo'] ? 'ya registrado en VUT' : 'inactivo en VUT');
                fwrite(STDERR, "$usuario: $estado, sin cambios.\n");
                continue;
            }
            if (!$crear) {
                fwrite(STDERR, "$usuario: pendiente de alta.\n");
                continue;
            }
            $clave = strtr(base64_encode(random_bytes(15)), '+/', '-_');
            $insertar->execute([$usuario, $nombre, password_hash($clave, PASSWORD_DEFAULT)]);
            $verificar->execute([$usuario]);
            if (!password_verify($clave, (string)$verificar->fetchColumn())) {
                throw new RuntimeException("No se pudo confirmar el perfil de $usuario.");
            }
            $claves[$usuario] = $clave;
        }
        $db->commit();
        return $claves;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) return;
try {
    if ($argc !== 2 || !in_array($argv[1], ['--revisar', '--crear'], true)) {
        throw new InvalidArgumentException('Usa --revisar o --crear y una línea por cuenta: vut.usuario|NOMBRE');
    }
    // El administrador local de MariaDB se autentica por socket en el servidor VUT.
    $db = new PDO('mysql:host=localhost;dbname=censo_tlalpan;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
    $claves = altaCapturistasVut($db, file('php://stdin'), $argv[1] === '--crear');
    foreach ($claves as $usuario => $clave) {
        fwrite(STDOUT, "$usuario\t$clave\n");
    }
    fwrite(STDERR, 'Cuentas nuevas: ' . count($claves) . PHP_EOL);
} catch (Throwable $e) {
    fwrite(STDERR, 'No se completó el alta: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
