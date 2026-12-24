<?php   

use Dompdf\Dompdf;
use Dompdf\Options;

require_once __DIR__ . '/../config/session.php';

class VentanillaController {
private $db;

    public function __construct() {
        // 1. CARGAR CONFIGURACIÓN PRIMERO (Esto define DB_HOST, DB_USER, etc.)
        require_once '../app/config/config.php';

        // 2. CARGAR LIBRERÍAS Y MODELOS
        require_once '../app/Libraries/Database.php';
        require_once '../app/Models/Ventanilla.php';

        // 3. INSTANCIAR
        // Usamos la barra invertida \ porque las clases están en el espacio global
        // y el controlador tiene el namespace App\Controllers
        $database = new \Database(); 
        $this->db = $database->getConnection();
    }

    /**
     * Usuario VUT autenticado en la sesión actual.
     */
    private function usuarioActualVut(): ?array {
        vut_iniciar_sesion();

        $usuario = $_SESSION['user'] ?? null;

        if (!is_array($usuario) || empty($usuario['id'])) {
            return null;
        }

        $modulo = strtoupper((string)($usuario['modulo'] ?? $_SESSION['modulo'] ?? ''));

        return $modulo === 'VUT' ? $usuario : null;
    }

    /**
     * Exige una sesión VUT antes de mostrar o modificar información sensible.
     */
    private function exigirUsuarioVut(bool $json = false): array {
        $usuario = $this->usuarioActualVut();

        if ($usuario !== null) {
            return $usuario;
        }

        if ($json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => 'Tu sesión no está activa. Inicia sesión para continuar.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        header('Location: index.php?route=home');
        exit;
    }

    private function rolActualVut(): string {
        $usuario = $this->usuarioActualVut();

        return strtolower((string)(
            $usuario['rol']
            ?? $usuario['role']
            ?? $_SESSION['rol']
            ?? ''
        ));
    }

    private function puedeVerTodasLasSolicitudes(): bool {
        return in_array($this->rolActualVut(), ['root', 'supervisor', 'consulta', 'capturista', 'admin', 'administrador'], true);
    }

    private function puedeEditarSolicitudes(): bool {
        return in_array($this->rolActualVut(), ['root', 'supervisor', 'capturista', 'admin', 'administrador'], true);
    }

    private function exigirPermisoEdicion(bool $json = false): void {
        $this->exigirUsuarioVut($json);

        if ($this->puedeEditarSolicitudes()) {
            return;
        }

        if ($json) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => 'Tu perfil es de consulta y no puede modificar solicitudes.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        http_response_code(403);
        die('Tu perfil es de consulta y no puede modificar solicitudes.');
    }

    /**
     * La consulta global de capturistas no concede edición ni cambios de estado ajenos.
     */
    private function exigirAccesoSolicitud(int $idSolicitud, bool $json = false, bool $escritura = false): void {
        $usuario = $this->exigirUsuarioVut($json);

        if ($this->puedeVerTodasLasSolicitudes() && (!$escritura || $this->rolActualVut() !== 'capturista')) {
            return;
        }

        $modelo = new \Ventanilla($this->db);

        if ($modelo->solicitudPerteneceAUsuario($idSolicitud, (int)$usuario['id'])) {
            return;
        }

        if ($json) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => 'No tienes permiso para realizar esta acción en el folio.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        http_response_code(403);
        die('No tienes permiso para realizar esta acción en el folio.');
    }
    // Aquí simulamos la Base de Datos con la info de tu Word
    private function getCatalogoTramites() {
        return [
            'Protección Civil' => [
                'Autorización para la instalación y quema de pirotecnia y efectos especiales' => [ //check
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                    'Formato TTLALPAN_AIQ_1 debidamente requisitado (Original y copia)',
                    'Identificación oficial vigente (Credencial para votar, Pasaporte, Cartilla del Servicio Militar Nacional, Cédula Profesional, en su caso documento migratorio). Original y copia para cotejo',
                    'Documentos de acreditación de personalidad jurídica (Carta Poder firmada ante dos testigos con ratificación de las firmas ante Notario Público, Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite, Poder Notarial e Identificación Oficial del representante o apoderado, Acta Constitutiva, Poder Notarial e Identificación Oficial del representante o apoderado). Original y copia',
                    'En caso de pirotecnia en exteriores: Copia del Permiso General otorgado por la Secretaría de la Defensa Nacional. Copia del Permiso de Transporte de sustancias peligrosas otorgado por la Secretaría de Comunicaciones y Transporte.',
                    'Copia de Póliza de Seguro que Ampare la Responsabilidad Civil y Daños a Terceros.  Carta de Corresponsabilidad del Tercer Acreditado. ',
                    'Constancias de capacitación expedidas por institución o terceros acreditados.',
                    'Copia del contrato de prestación de servicio entre el organizador y el permisionario.',
                    'Croquis y análisis de riesgos en un rango de 500 metros. Croquis y análisis de riesgo del área en que se detonarán.',
                    'Relación de artificios pirotécnicos especificando cantidad y potencia, así como gráfica de altura y expansión. Programa de Quema.',
                    'Propuesta de distancias mínimas de seguridad y, en su caso, medidas de seguridad adicionales previstas.',
                    'Procedimientos de emergencia que considere al menos los siguientes riesgos: Heridos, incendio, detonación imprevista, robo, condiciones climáticas adversas, sabotaje y sismo.',
                    'Carta responsiva de carga vigente de los extintores a utilizar.',
                    'Relación del personal técnico pirotécnico designado por el permisionario, especificando el responsable del traslado, montaje y quema de los artificios pirotécnicos. Adjuntando copia de identificación oficial.'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual se autoriza la instalación y quema de pirotecnia en espectáculos públicos y tradicionales en la Alcaldía, con los parámetros de seguridad para salvaguardar la integridad física y psicológica de los asistentes a dichos eventos.',
                        'costo' => 'Sin Costo',
                        'materia' => '20 Protección Civil',
                        'tiempo' => '30 Días Hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]

                ]
            ],
            'Via Pública' => [
                'Permiso para ejercer actividades comerciales en Romerías en Vía Pública' => [ //check
                    'requisitos' => [
                    'Formato TTLALPAN_PRVP_1, por duplicado debidamente requisitados, con firmas autógrafas.',
                    'Identificación oficial de la persona interesada (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Documento que acredita el carácter de representante o apoderado (Carta poder firmada ante dos testigos con ratificación firmas ante Notario Público, Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite o Poder Notarial e identificación oficial del representante o apoderado). (Original y copia)',
                    'Comprobante de Domicilio no mayor a tres meses de expedición (Agua, Luz, Teléfono o Predial) (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (CURP). (1 Copia simple)',
                    'Comprobante de pago de derechos del año anterior en caso de ser autorizada (no aplica para solicitudes nuevas). (1 Copia simple)',
                    'Croquis de localización'
                    ],
                    'detalles' => [
                        'observaciones' => 'a)	La autoridad llevará a cabo la revisión y el análisis de factibilidad de la solicitud, considerando lo siguiente:
                                            b)	Las Romerías solo podrán realizarse en las fechas y temporadas establecidas, y únicamente podrán comercializarse bienes y productos de temporada autorizados.
                                            c)	El Órgano Político Administrativo asignará los espacios y determinará las dimensiones del local o puesto para el desarrollo de la actividad comercial en las Romerías.
                                            d)	No se otorgarán permisos para vender o distribuir, artículos de procedencia ilegal, juegos pirotécnicos, material inflamable o explosivo y bebidas embriagantes.
                                            e)	En caso de no contar con el Comprobante de pago de derechos, se deberá presentar una certificación de pago por los derechos de uso o aprovechamiento de bienes del dominio público, correspondiente al año en que se realiza la solicitud.
                                            ',
                        'costo' => 'Código Fiscal Vigente',
                        'materia' => '22 Via Pública',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'Sí. en: pagina.cdmx.gob.mx ',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h'
                    ]
                ]
            ],
            'Giros Mercantiles' => [
                //Autorización, aviso o permiso
                'Autorización, aviso o permiso para la celebración de espectáculos públicos' => [ //check
                    'requisitos' => [
                    'Formato de solicitud TTLALPAN_AAPP_1 debidamente requisitado (Original y copia)',
                    'Identificación Oficial del solicitante (Original y copia para cotejo)',
                    'Documento con el que se acredite el carácter de representante o apoderado (Original y copia para cotejo)',
                    'Permiso o Aviso expedido por la Secretaría de Desarrollo Económico que ampare el funcionamiento del establecimiento mercantil y/o Revalidación correspondiente. (Una copia simple)',
                    'Visto bueno para la celebración de espectáculos públicos masivos en lo relativo a extintores, señalización para el caso de incendio y sismos, rutas de evacuación y salidas de emergencia. (Original y copia para cotejo)',
                    'Comprobante de pago de derechos contemplado en el artículo 256 inciso a), fracción II del Código Fiscal de la Ciudad de México, por la supervisión de campo en el lugar donde se celebren espectáculos públicos masivos. (Original)',
                    'Comprobante de pago de derechos contemplado en el artículo 256 inciso b) del Código Fiscal de la Ciudad de México, respecto a los servicios de Protección Ciudadana proporcionados por la Secretaría de Seguridad Pública de la Ciudad de México, en su caso. (Original)',
                    'Comprobante de pago de derechos contemplado en el artículo 257 del Código Fiscal de la Ciudad de México, respecto a los servicios de prevención de incendios, en su caso. (Original)',
                    'Para permiso y autorización para la realización de Ferias en la vía pública de los pueblos, barrios y colonias de la Ciudad de México, presentar los requisitos adicionales señalados en el formato TTLALPAN_AAPP_1'
                    ],
                    'detalles' => [
                        'observaciones' => 'a)	Trámite mediante el cual las y los particulares obtienen autorización, aviso o permiso, para presentar espectáculos en lugares públicos o privados según sea el caso.',
                        'costo' => 'Sin Costo',
                        'materia' => '22 Giros Mercantiles',
                        'tiempo' => 'Inmediata (se envía a la DGJG para su revisión derivado que en la VUT el trámite cumple con los requisitos para su registro, falta el análisis del contenido del mismo).',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Solicitud de la tarifa autorizada para estacionamiento público' => [
                    'requisitos' => [
                    'Formato TTLAPAN_ATEP_1 por duplicado debidamente requisitado con firmas autógrafas',
                    'Declaración de apertura o Licencia de Funcionamiento según sea el caso. (Original y copia)',
                    'Identificación Oficial (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Acta Constitutiva de la Persona Moral, así como del Poder Notarial donde se acreditará la Representación Legal acompañada de Identificación Oficial del Representante Legal (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional), en su caso. (Original y copia)',
                    'Póliza de Seguro Vigente que ampare el número de cajones de Estacionamientos Manifestados. (Original y copia)',
                    'Visto bueno de Seguridad y Operación. (Original y copia)',
                    'Programa Interno de Protección Civil. (Original y copia)',
                    'Contrato de Arrendamiento o Escritura pública. (Original y copia)',
                    'Ultima tarifa autorizada.'
                    ],
                    'detalles' => [
                        'observaciones' => 'De conformidad con el Artículo 14 del Reglamento de Estacionamientos Públicos del Distrito Federal, hoy Ciudad de México, el propietario o administrador queda notificado que deberá colocar la cartulina autorizada en la caseta de cobro a la vista del público.',
                        'costo' => 'Sin Costo',
                        'materia' => '22 Giros Mercantiles',
                        'tiempo' => 'Indefinido',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ]
            ],
            'Mercados' => [
                'Autorización de cambio de giro de local en Mercado Público' => [
                    'tipo_captura' => 'mercado',
                    'requisitos' => [  
                    'Formato TTLALPAN ACG_1 debidamente requisitado (Original y copia)',
                    '3 fotografías tamaño credencial',
                    'Cédula de empadronamiento (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (CURP) (1 copia simple)',
                    'Documento de Identificación oficial (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional) (Original y copia para cotejo)',
                    'Comprobantes de pago de derechos por el uso y utilización de Locales de Mercados Públicos del Distrito Federal correspondiente al año en que se realiza la solicitud y de los cuatro años anteriores. (Original y copia para cotejo)',
                    'Comprobante de no adeudo al Fideicomiso del Mercado, correspondiente al año en que se realiza la solicitud y de los cuatro años anteriores (tratándose de los Mercados Públicos en Auto Administración) (Original y copia para cotejo)',
                    'Autorización sanitaria expedida por la Secretaría de Salud (para aquellos comerciantes que para el ejercicio de sus actividades la requieran) (Original y copia para cotejo)',
                    'Documento que acredita el carácter de representante o apoderado, en su caso (Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite, Carta Poder firmada ante dos testigos con ratificación de las firmas ante notario o Poder Notarial e Identificación Oficial del Representante o apoderado) (Original y copia para cotejo)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite que deben realizar las y los locatarios de mercados públicos, para poder ejercer un giro diferente del señalado en la cédula de empadronamiento precedente, con quince días hábiles previos a la fecha en que se pretenda cambiar de giro.',
                        'costo' => 'Sin Costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Autorización de remodelación de local' => [
                    'tipo_captura' => 'mercado',
                    'requisitos' => [
                    'Formato TTLALPAN _ARL_1 debidamente requisitado (Original y copia)',
                    'Cédula de empadronamiento. (Original y copia para cotejo)',
                    'Dictamen técnico de la Dirección de Patrimonio Cultural Urbano de la Secretaría de Desarrollo Urbano y Vivienda, en caso de que el inmueble esté catalogado con valor patrimonial. (Original y copia para cotejo)',
                    'Autorización del Instituto Nacional de Antropología e Historia, en caso de que el inmueble esté catalogado con valor histórico. (1 copia simple y original para cotejo, 5. Documento de Identificación oficial del titular (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional) (1copia simple y original para cotejo)',
                    'Autorización del Instituto Nacional de Bellas Artes, en caso de que el inmueble esté catalogado con valor artístico. (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (CURP) (1 copia simple)',
                    'Documento que acredita el carácter de representante o apoderado (Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite, Carta Poder firmada ante dos testigos con ratificación de las firmas ante notario o Poder Notarial e Identificación Oficial del Representante o apoderado). (Original y copia para cotejo)',
                    'Opinión favorable de la Dirección General de Obras y Desarrollo Urbano, emitida por el Órgano Político - Administrativo correspondiente. (Original y copia para cotejo)',
                    'Comprobantes de pago de derechos por el uso y utilización de Locales de Mercados Públicos del Distrito Federal del año de la solicitud y cuatro años anteriores. (1 copia simple)',
                    'Opinión favorable de la Dirección General de Protección Civil, emitida por el Órgano Político - Administrativo correspondiente. (Original y copia para cotejo)',
                    'Comprobante de no adeudo al Fideicomiso del Mercado, en su caso, (tratándose de los Mercados Públicos en Auto Administración) correspondiente al año en que se realiza la solicitud y cuatro años anteriores. (1 copia simple)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual las y los locatarios realizan obras de mantenimiento, reparación o remodelación del local, sin variar sus características esenciales.',
                        'costo' => 'Sin Costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Autorización hasta por 90 días para que una persona distinta del empadronado pueda ejercer el comercio en puestos permanentes o temporales en Mercados Públicos por cuenta del empadronado' => [
                    'tipo_captura' => 'mercado',
                    'requisitos' => [
                    'Formato TTLALPAN_A9D_1 debidamente requisitado (Original y copia)',
                    'Clave Única de Registro de Población (CURP) (1 copia simple)',
                    'Cédula de empadronamiento (Original y copia para cotejo)',
                    'Comprobantes de pago de derechos por el uso y utilización de Locales de Mercados Públicos del Distrito Federal correspondiente al año en que se realiza la solicitud y de los cuatro años anteriores. (1 copia simple)',
                    'Documento de Identificación oficial del titular de la cédula de empadronamiento (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Documento de identificación oficial de la persona que ejercerá la actividad comercial en nombre del titular (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (1 copia simple)',
                    'Comprobante de no adeudo al Fideicomiso del Mercado, correspondiente al año en que se realiza la solicitud y de los cuatro años anteriores (tratándose de los Mercados Públicos en Auto Administración). (1 copia simple)',
                    'Autorización sanitaria expedida por la Secretaría de Salud (para aquellos comerciantes que para el ejercicio de sus actividades la requieran). (Original y copia para cotejo)',
                    'Documento que acredita el carácter de representante o apoderado (Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite, Carta Poder firmada ante dos testigos con ratificación de las firmas ante notario o Poder Notarial e Identificación Oficial del Representante o apoderado). (Original y copia para cotejo)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual se obtiene la autorización para que una persona distinta al empadronado realice actividades comerciales en mercados públicos, por un periodo de hasta 90 días.',
                        'costo' => 'Sin Costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Autorización para el traspaso de derechos de Cédula de Empadronamiento del local en Mercado Público' => [
                    'tipo_captura' => 'mercado',
                    'requisitos' => [
                    'Formato TTLALPAN_ATDN_1 debidamente requisitado. (Original y copia)',
                    'Clave Única de Registro de Población (CURP) del titular (cedente). (1 copia simple)',
                    'Cédula de empadronamiento. (Original y copia para cotejo)',
                    'Fotografías tamaño credencial del cesionario.',
                    'Documento de Identificación oficial del titular (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional) (1 copia simple y original para cotejo). Documento de Identificación oficial del cesionario (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Comprobantes de pago de derechos por el uso y utilización de Locales de Mercados Públicos del Distrito Federal del año en que se realiza la solicitud y de los cuatro años anteriores. (1 copia simple)',
                    'Autorización sanitaria expedida por la Secretaría de Salud (para aquellos. comerciantes que para el ejercicio de sus actividades la requieran). (Original y copia para cotejo)',
                    'Comprobante de no adeudo al Fideicomiso del Mercado, correspondiente al año en que se realiza la solicitud y de los cuatro años anteriores (tratándose de los Mercados Públicos en Auto Administración) (1 copia simple). Clave Única de Registro de Población (CURP) del cesionario. (1 copia simple)',
                    'Documento que acredita el carácter de representante o apoderado, en su caso (Carta poder firmada ante dos testigos con ratificación de las firmas ante Notario Público, Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite o Poder Notarial e identificación oficial del representante o apoderado). (Original y copia para cotejo)',
                    'Comprobante de domicilio del cesionario (Persona que recibe los derechos) (Recibo del Servicio de Luz, Boleta de Servicio de Agua o Estado de Cuenta de Servicio Telefónico, no mayor a tres meses de antigüedad). (Original y copia para cotejo)',
                    'Acta de nacimiento del cesionario (Original y copia para cotejo)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual la o el titular de la cédula de empadronamiento traspasa sus derechos por voluntad propia a otra persona para ejercer la actividad comercial establecida en la cédula.',
                        'costo' => 'Sin Costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Cambio de nombre del titular de la cédula de empadronamiento de locales en Mercados públicos por fallecimiento del empadronado' => [
                    'requisitos' => [
                    'Formato TTLALPAN_CND_1 debidamente requisitado. (Original y copia)',
                    '3 fotografías tamaño credencial del interesado.',
                    'Cédula de empadronamiento. (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (CURP) del interesado (1 copia simple). 5. Documento de Identificación oficial (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Autorización sanitaria expedida por la Secretaría de Salud (para aquellos. comerciantes que para el ejercicio de sus actividades la requieran). (Original y copia para cotejo)',
                    'Acta de nacimiento del interesado. (Original y copia para cotejo)',
                    'Acta de defunción del titular de la cédula de empadronamiento. (Original y copia para cotejo)',
                    'Documento que acredita el carácter de representante o apoderado (Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite, Carta Poder firmada ante dos testigos con ratificación de las firmas ante notario o Poder Notarial e Identificación Oficial del Representante o apoderado). (Original y copia para cotejo)',
                    'Comprobante de domicilio del interesado (Recibo del Servicio de Luz, Boleta de Servicio de Agua o Estado de Cuenta de Servicio Telefónico, no mayor a tres meses de antigüedad). (Original y copia para cotejo)',
                    'Comprobantes de pago de derechos por el uso y utilización de Locales de Mercados Públicos del Distrito Federal correspondiente al año en que se realiza la solicitud y de los cuatro años anteriores. (1 copia simple)',
                    'Comprobante de no adeudo al Fideicomiso del Mercado, correspondiente al año en que se realiza la solicitud y de los cuatro años anteriores (tratándose de los Mercados Públicos en Auto Administración). (1 copia simple)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite que debe realizar quien acredite tener el derecho de preferencia sobre la cédula de empadronamiento para continuar con la práctica del comercio, en virtud del fallecimiento de la o el empadronado.',
                        'costo' => 'Sin Costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '40 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                //Nuevo o reexpedición
                'Cédula de empadronamiento para ejercer actividades comerciales en mercados públicos o su Reexpedición' => [
                    'requisitos' => [
                    'Formato TTLALPAN_REE_1 debidamente requisitado. (Original y copia)',
                    'Acta de nacimiento. (Original y copia para cotejo)',
                    '3 fotografías tamaño credencial. (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (CURP). (1 copia simple)',
                    'Documento de Identificación oficial (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Documento que acredita el carácter de representante o apoderado, en su caso (Carta poder firmada ante dos testigos con ratificación de las firmas ante Notario Público, Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite o Poder Notarial e identificación oficial del representante o apoderado). (Original y copia para cotejo)',
                    'Documento expedido por autoridad competente para el caso de robo y/o extravío, tratándose de reexpedición de la cédula. (Original y copia para cotejo)',
                    'Comprobante de domicilio no mayor a tres meses de antigüedad (Recibo de luz, boleta de servicio de agua o estado de cuenta de servicio telefónico). (Original y copia para cotejo)',
                    'Cédula de empadronamiento para el caso de actualización, tratándose de reexpedición. (Original y copia para cotejo)',
                    'Autorización sanitaria expedida por la Secretaría de Salud (para aquellos comerciantes que para el ejercicio de sus actividades la requieran). (Original y copia para cotejo)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite que deben realizar las personas físicas que pretendan ejercer actividades comerciales en mercados públicos o las y los locatarios que requieran la reexpedición por causa de robo, extravío o cambio por actualización.',
                        'costo' => 'Sin Costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Permiso para ejercer actividades comerciales en Romerías' => [
                    'requisitos' => [
                    'Formato TTLALPAN_ AAPP_1 debidamente requisitado. (Original y copia)',
                    'Documento de identificación oficial de la persona que ejercerá la actividad comercial a nombre del titular de la cédula de empadronamiento (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Cédula de empadronamiento. (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (CURP). (1 copia simple)',
                    'Documento que acredita el carácter de representante o apoderado (Carta poder firmada ante dos testigos con ratificación de las firmas ante Notario Público, Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite o Poder Notarial e identificación oficial del representante o apoderado). (Original y copia para cotejo)',
                    'Documento de Identificación oficial del interesado (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Comprobante de pago de la contribución que proceda conforme a lo establecido en el Código Fiscal del Distrito Federal o en los ordenamientos legales que se emitan, por el periodo correspondiente, en su caso. (1 copia simple)',
                    'Comprobante de pago de derechos por el uso y utilización de Locales de Mercados Públicos del Distrito Federal, correspondiente al año en que se realiza la solicitud. (1 copia simple)',
                    'Refrendo correspondiente al año en que se realiza la solicitud. (Original y copia para cotejo)',
                    'Comprobante de no adeudo al Fideicomiso del Mercado, en su caso, correspondiente al año en que se realiza la solicitud (tratándose de los Mercados Públicos en Auto Administración). (1 copia simple)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite que deben realizar las y los titulares de la cédula de empadronamiento, que pretendan ejercer actividades comerciales en romerías de mercados públicos, con al menos 15 días de anticipación a la fecha de inicio de las mismas.',
                        'costo' => 'Sin costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Refrendo de empadronamiento para ejercer actividades comerciales en Mercados Públicos' => [
                    'requisitos' => [
                    'Formato TTLALPAN_ AAPP_1 debidamente requisitado. (Original y copia)',
                    'Documento de Identificación oficial del interesado (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Documento de identificación oficial de la persona que ejercerá la actividad comercial a nombre del titular de la cédula de empadronamiento (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional). (Original y copia para cotejo)',
                    'Cédula de empadronamiento. (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (CURP) (1 copia simple)',
                    'Documento que acredita el carácter de representante o apoderado (Carta poder firmada ante dos testigos con ratificación de las firmas ante Notario Público, Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite o Poder Notarial e identificación oficial del representante o apoderado). (Original y copia para cotejo)',
                    'Refrendo correspondiente al año en que se realiza la solicitud. (Original y copia para cotejo)',
                    'Comprobante de pago de derechos por el uso y utilización de Locales de Mercados Públicos del Distrito Federal, correspondiente al año en que se realiza la solicitud. (1 copia simple)',
                    'Comprobante de pago de la contribución que proceda conforme a lo establecido en el Código Fiscal del Distrito Federal o en los ordenamientos legales que se emitan, por el periodo correspondiente, en su caso. (1 copia simple)',
                    'Comprobante de no adeudo al Fideicomiso del Mercado, en su caso, correspondiente al año en que se realiza la solicitud (tratándose de los Mercados Públicos en Auto Administración). (1 copia simple)'
                    ],
                    'detalles' => [
                        'sin_predio' => true,
                        'observaciones' => 'Trámite mediante el cual la o el titular de la cédula de empadronamiento refrenda las causas que dieron origen al empadronamiento',
                        'costo' => 'Sin costo',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'Sí. en: pagina.cdmx.gob.mx ',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Solicitud de exención del pago de derechos por ejercer el comercio en la vía pública' => [
                    'tipo_captura' => 'via_publica',
                    'requisitos' => [
                    'Formato TTLALPAN_SED_1, debidamente requisitado. (Original y copia)',
                    'Identificación Oficial (Credencial para votar, Pasaporte, Cédula Profesional o Cartilla del Servicio Militar Nacional) (Original y copia para cotejo)',
                    'Comprobante de domicilio (Agua, Predio, Teléfono o Luz). (Original y copia para cotejo)',
                    'Documento(s) públicos fehaciente y vigente con que se acredite alguno de los supuestos para ser exento de pago. (Original y copia para cotejo)',
                    'Último recibo de pago que acredite estar al corriente con los derechos por el uso y explotación de la vía pública. (Original y copia para cotejo)',
                    'Documento que acredita el carácter de representante o apoderado, en su caso (Carta poder firmada ante dos testigos con ratificación de las firmas ante Notario Público, Carta Poder firmada ante dos testigos e identificación oficial del interesado y de quien realiza el trámite o Poder Notarial e identificación oficial del representante o apoderado). (Original y copia para cotejo)'
                    ],
                    'detalles' => [
                        'observaciones' => 'a)	Trámite que tiene como objetivo que los comerciantes que pertenecen a grupos vulnerables puedan obtener una exención o reducción en el pago por el uso y aprovechamiento de las vías y áreas públicas. 
                                            b)	Esta solicitud es necesaria para que los comerciantes puedan ejercer su actividad comercial en la vía pública sin tener que cubrir los costos asociados a la ocupación del espacio público.
                                            ',
                        'costo' => 'Sí. Articulo 248',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Permiso para ejercer el comercio en la vía pública personalísimo, temporal, revocable e intransferible y su renovación' => [
                    'tipo_captura' => 'via_publica',
                    'requisitos' => [
                    'Formato TTLALPAN_PEC_1 debidamente requisitado. (Original y copia)',
                    'Identificación Oficial (credencial para votar, pasaporte, cartilla militar o para extranjeros FM-2 O FM-3).  (Original y copia para cotejo)',
                    'Clave Única de Registro de Población (C.U.R.P.) (1 copia simple)',
                    'Comprobante de pago de derechos (una vez aceptada la solicitud). (Original y copia para cotejo)',
                    'Comprobante de domicilio (agua, predio, teléfono o luz) con una antigüedad menor a 3 meses desde la fecha de expedición. (Original y copia para cotejo)',
                    'Dos fotografías tamaño credencial blanco y negro o a color'
                    ],
                    'detalles' => [
                        'observaciones' => 'a)	Autorización que permite a un ciudadano vender o ofrecer bienes o servicios en la vía pública, dentro de una demarcación territorial específica.
                                            b)	La renovación de este permiso es necesaria para mantener la autorización vigente y seguir ejerciendo el comercio legalmente
                                            ',
                        'costo' => 'Sí. Código Fiscal Vigente',
                        'materia' => '10 Mercados',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]

                ]
            ],
            'Servicios Legales' => [
                'Expedición de copias certificadas que obren en los archivos de la Delegación' => [
                    'tipo_captura' => 'servicios_legales',
                    'requisitos' => [
                    'Formato TTLALPAN_ECC_1 debidamente requisitado. (Original y copia)',
                    'Documentos de identificación oficial. (Original y copia para cotejo)',
                    'Documentos de acreditación de personalidad jurídica. (Original y copia para cotejo)',
                    'Documentos con los que se acredite interés jurídico, copia certificada y/o copia simple (ejemplo: Sentencia Judicial). (Original y copia para cotejo)',
                    '5.	Comprobante de pago de derechos, una vez que la autoridad señale el monto a pagar por las copias solicitadas. (1 copia simple)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual se solicita la expedición de copias simples o certificadas de los documentos que obran en los archivos de las dependencias, órganos desconcentrados y Alcaldías de la Administración Pública de la Ciudad de México.',
                        'costo' => 'Sí. Articulo 248',
                        'materia' => '15 Servicios Legales',
                        'tiempo' => '7 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Expedición de Certificado de Residencia' => [
                    'tipo_captura' => 'servicios_legales',
                    'requisitos' => [
                    'Formato de solicitud TTLALPAN_ECR_1, debidamente requisitado. (Original y copia)',
                    'Documentos de identificación oficial. (Original y copia para cotejo)',
                    'Comprobantes de domicilio. (Original y copia para cotejo)',
                    'Comprobante de pago de derechos. (Original y copia para cotejo)',
                    'Dos fotografías tamaño infantil (blanco y negro o color).',
                    'En caso de que el interesado sea extranjero, documento vigente que acredite la legal estancia en el país. (Original y copia para cotejo)',
                    'En caso de que los comprobantes de domicilio no se encuentren a nombre del interesado: Manifestación por escrito del titular del inmueble, y copia de su identificación oficial, de que el solicitante reside en el domicilio señalado desde hace más de 6 meses; o dos cartas testimoniales de dos vecinos y sus respectivas identificaciones oficiales y comprobantes de domicilio a nombre de los mismos, manifestando bajo protesta de decir verdad que conocen y reside el solicitante en el domicilio señalado o cualquier otra prueba que lo acredite.',
                    'En caso de ser menor de edad: a) Acta de nacimiento. (Original y copia para cotejo)',
                    'b) Documento escolar (Certificado de estudios, credencial escolar, constancia con fotografía).',
                    'c) Identificación oficial del padre o tutor. (Original y copia para cotejo)',
                    'd) Comprobante de domicilio del padre o tutor. (Original y copia para cotejo)'
                    ],
                    'detalles' => [ 
                        'observaciones' => 'Trámite para obtener el documento que permite a las y los habitantes de la demarcación territorial acreditar que su domicilio legal se encuentra dentro de la misma con una antigüedad de al menos de seis meses un día.',
                        'costo' => 'Sí. Articulo 248',
                        'materia' => '15 Servicios Legales',
                        'tiempo' => '15 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],

                'Solicitud de Visita de Verificación Administrativa' => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                        'Formato TTLALPAN_SVV_1 debidamente requisitado. (Original y copia)',
                        'Identificación Oficial Persona Física: Credencial para votar o Cédula profesional o Cartilla del Servicio Militar Nacional o Pasaporte o Carta de Naturalización. (Original y copia para cotejo)',
                        'Identificación Oficial Persona Moral: Acta constitutiva, Poder Notarial e   Identificación Oficial del representante o apoderado. (Original y copia para cotejo)',
                        'En su caso fotografías.'
                    ],
                    'detalles' => [
                        'observaciones' => 'Servicio mediante el cual se da atención a las quejas o inconformidades sobre Protección Civil, estacionamientos públicos, establecimientos mercantiles, construcciones, mercados, protección a la salud de los no fumadores, y espectáculos públicos en los que se hayan detectado posibles irregularidades.',
                        'costo' => 'Sí. Articulo 248',
                        'materia' => '15 Servicios Legales',
                        'tiempo' => '40 Días hábiles',
                        'en_linea' => 'Sí. 311.locatel.cdmx.gob.mx',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],

            ],
            'Obras y Desarrollo Urbano' => [
                'Expedición de Constancia de Alineamiento y/o Número Oficial' => [
                    'requisitos' => [
                    'Formato TTLALPAN_CAY_1, en dos tantos originales debidamente requisitado, con firmas autógrafas.',
                    'Tratándose de persona física, identificación oficial vigente con fotografía (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). (Copia simple y original para cotejo).',
                    'Podrá realizar el trámite una persona acreditada con carta poder firmada ante dos testigos, presentando su identificación oficial vigente con fotografía (cualquiera de las señaladas) y de la persona interesada. Copia simple y original para cotejo. En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente con fotografía (cualquiera de las señaladas). Copia simple y original para cotejo. Título de Propiedad o Documento con el que se acredite la legal posesión. Original y copia simple para cotejo. adicionalmente una copia simple del documento que acredite la propiedad o posesión del predio',
                    'Tratándose de persona moral, Acta Constitutiva y Poder Notarial que acredite la personalidad de representante legal e identificación oficial vigente con fotografía de esta persona (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). (Copia simple y original para cotejo).',
                    'Comprobante de pago de derechos correspondiente. (Copia simple y original para cotejo).',
                    'Documento que acredite la propiedad o posesión del predio. (Copia simple y original para cotejo).'
                    ],
                    'detalles' => [
                        'observaciones' => 'El trámite de número oficial mediante el cual la Secretaria de Planeación, Ordenamiento Territorial y Coordinación Metropolitana o la Alcaldía asigna un número oficial para cada predio que tenga frente a la vía pública, solo el número oficial deberá colocarse en la parte visible de la entrada de cada predio y ser claramente legible a una distancia mínima de 20 metros. El trámite de alineamiento es la traza sobre el terreno que limita el predio respectivo con la vía pública en uso, determinada en los planos debidamente aprobados. El alineamiento contendrá las afectaciones y las restricciones de carácter urbano que señale la Ley y su Reglamento.',
                        'costo' => 'Sí. Art. 233 y 234 del Código Fiscal Vigente',
                        'materia' => '5 Obras',
                        'tiempo' => '6 Días hábiles',
                        'en_linea' => 'Si. en: https://ventanilla.construccion.cdmx.gob.mx',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                /*'Registro de Manifestación de Construcción Tipo A' => [
                    'requisitos' => [
                    'Formato TTLALPAN_RMC_3 debidamente requisitado',
                    'Identificación oficial con fotografía',
                    'Constancia de alineamiento y número oficial vigente',
                    'Plano o croquis con ubicación y superficie',
                    'Constancia de no adeudo de Predial y Agua'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite que permite realizar la construcción de hasta una vivienda unifamiliar de hasta 120 m2 construidos, ampliación de vivienda unifamiliar que no rebase 120 m2 construidos, reparación o modificación de vivienda unifamiliar, cambio de techos o entrepisos, construcción de bardas de hasta 5.5 m de altura, apertura de claros no mayores a 4 m e instalación de cisternas, fosas sépticas o albañales, en suelo urbano, en su caso, Revalidación o autorización de uso y ocupación',
                        'costo' => 'Si en base al Art 185 A Fracc. I inciso a y b Código Fiscal Vigente',
                        'materia' => '5 Obras',
                        'tiempo' => 'Inmediata (se envía a la DGDOU para su revisión derivado que en la VUT el trámite cumple con los requisitos para su registro, falta el análisis del contenido del mismo), y el área resolverá en 3 días hábiles en caso necesario se dará Revalidación.',
                        'en_linea' => 'Sí. en: https://ventanilla.construccion.cdmx.gob.mx',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],*/
                'Licencia de Anuncios Denominativos en Inmuebles ubicados en Vías Secundarias' => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                        'Formato TTLALPAN_LAD_1 debidamente requisitado. Original y copia Tratándose de persona física, identificación oficial vigente con fotografía (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). Original y copia para cotejo.',
                        'Podrá realizar el trámite una persona acreditada con carta poder firmada ante dos testigos, presentando su identificación oficial vigente con fotografía (cualquiera de las señaladas) y de la persona interesada. Original y copia para cotejo En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente con fotografía (cualquiera de las señaladas). Original y copia para cotejo',
                        'Tratándose de persona moral, Acta Constitutiva y Poder Notarial que acredite la personalidad de representante legal e identificación oficial vigente con fotografía de esta persona (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). Original y copia para cotejo En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente (cualquiera de las señaladas). Original y copia para cotejo',
                        'Comprobante de pago de derechos correspondiente. Original y copia para cotejo',
                        'Escritura del inmueble donde se pretende instalar el anuncio. 1 copia simple',
                        'Contrato de arrendamiento entre el poseedor o propietario del inmueble y el solicitante, en su caso. 1 copia simple',
                        'Carnet del Director o Directora Responsable de Obra y en su caso de cada Corresponsable. 1 copia simple',
                        'Constancia de no adeudo de impuesto predial emitida por la Administración Tributaria. Original y copia para cotejo',
                        'Constancia de no adeudo de agua, emitida por el Sistema de Aguas de la Ciudad de México. Original y copia para cotejo',
                        'Declaración bajo protesta de decir verdad de la persona responsable de la obra, en la que señale que no se afectarán árboles con motivo de las obras que pudieran llevarse a cabo con motivo de la instalación del anuncio.',
                        'Perspectiva o render de la edificación, en la que se considere también el anuncio de que se trate.',
                        'Cálculos estructurales y memoria estructural, tratándose de autosoportados y pantallas electrónicas.',
                        'Opinión técnica favorable de la Secretaría de Gestión Integral de Riesgos y Protección Civil de que el anuncio no representa un riesgo para la integridad física o patrimonial de las personas, salvo que se trate de anuncios pintados directamente en la fachada.',
                        'Póliza de seguro de responsabilidad civil por daños a terceros.',
                        'Tratándose de anuncios denominativos auto soportados, dictamen emitido por Director o Directora de Obra Responsable y, en su caso, por Corresponsable en Seguridad Estructural, en el que se señale que el diseño para la instalación del anuncio cumple con los criterios que en materia de riesgos establezca la Secretaría de Gestión Integral de Riesgos y Protección Civil.',
                        'Planos acotados y a escala:',
                        'a. De plantas y alzados;',
                        'b. Estructurales, tratándose de auto soportados;',
                        'c. De instalación eléctrica, en su caso, y',
                        'd. De iluminación, en su caso.',
                        'Los planos deberán incluir diseño, materiales estructurales, acabados, color, texturas, dimensiones y demás especificaciones técnicas del anuncio, así como una fotografía del inmueble. A su vez, los pies de plano correspondientes contendrán croquis de ubicación del anuncio, escala gráfica, fecha, nombre del plano y su número, nombres y firmas de la persona solicitante, Director o Directora Responsable de Obra, y en su caso, Corresponsable.',
                        'Los documentos previstos para este trámite deben entregarse tanto en versión digital como impresa y contener la firma de la persona solicitante y del Director o Directora Responsable de Obra.'
                    ],
                    'detalles' => [
                        'observaciones' => 'La licencia de anuncio denominativo permite a una persona física o moral instalar un anuncio que contenga una denominación, logotipo o emblema y eslogan con los que se identifica la edificación o local comercial donde se desarrolla la actividad que corresponda al anuncio.',
                        'costo' => 'Sí. Art 193 Fracc. V inciso b) del Código Fiscal Vigente',
                        'materia' => '5 Obras',
                        'tiempo' => '30 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Autorización para romper el pavimento o hacer cortes en las banquetas y guarniciones en la vía pública para llevar a cabo su mantenimiento'    => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                    'Formato TTLALPAN_ARP_1; debidamente requisitado. (Original y copia)',
                    'a) Copia de la identificación oficial del interesado y/o del representante legal',
                    'b) Copia del documento con el que acredite la personalidad del representante legal, en su caso',
                    'Tratándose de persona física con identificación oficial vigente con fotografía Tratándose de persona física, identificación oficial vigente con fotografía (credencial persona para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). (Copia simple y original para cotejo).',
                    'Podrá realizar el trámite una persona acreditada con carta poder firmada ante dos testigos, presentando su identificación oficial vigente con fotografía (cualquiera de las señaladas) y de la persona interesada. (Copia simple y original para cotejo). En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente con fotografía (cualquiera de las señaladas). (Copia simple y original para cotejo).',
                    'Tratándose de persona moral, Acta Constitutiva y Poder Notarial que acredite la personalidad de representante legal e identificación oficial vigente con fotografía de esta persona (credencial para votar, pasaporte, licencia de conducir, Cartilla del| Servicio Militar Nacional o cédula profesional). (Copia simple y original para cotejo).',
                    'En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente (cualquiera de las señaladas para cotejo y original Copia simple)',
                    'Reporte Fotográfico del antes y después de la obra.'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual se obtiene la autorización, para que las personas físicas o morales puedan romper el pavimento, o llevar a cabo la reconstrucción de banquetas y guarniciones del o los inmuebles de los cuales son propietarios, bajo su propio costo.',
                        'costo' => 'Sin costo',
                        'materia' => '5 Obras',
                        'tiempo' => '40 Días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                // Nuevo o Revalidación
                'Visto Bueno de Seguridad y Operación de las Instalaciones y su Renovación' => [
                    'requisitos' => [
                    'Formato TTLALPAN_RVB_1, en dos tantos originales debidamente requisitado, con firmas autógrafas.',
                    'Identificación oficial con fotografía (carta de naturalización o cartilla de servicio militar nacional o cédula profesional o pasaporte o certificado de nacionalidad mexicana o credencial para votar o licencia para conducir) (Original y copia para cotejo, persona física)',
                    'Documento con el que se acredite la personalidad, en los casos de representante legal (Acta Constitutiva). (Original y copia para cotejo).',
                    'Carnets Vigentes',
                    'Constancia de Seguridad Estructural sólo cuando el inmueble pertenezca al Grupo A o Subgrupo B1, de conformidad con el Artículo 139 fracciones I y II inciso a) del Reglamento de Construcciones para el Distrito Federal, Delegación C.P. Domicilio para oír y recibir notificaciones y documentos en la Ciudad De México * Los datos solicitados en este bloque son obligatorios. No. Exterior No. Interior Colonia Entidad Federativa Nombre del Notario, Corredor Público o Juez Inscripción en el Registro Público de la Propiedad y de Comercio Instrumento o documento con el que acredita la representación. (Original y copia)',
                    'La declaración bajo protesta de decir verdad del Director Responsable de Obra y el Corresponsable en Instalaciones, en su caso, de que la edificación e instalaciones correspondientes reúnen las condiciones de seguridad previstas por el Reglamento de Construcciones para el Distrito Federal para su operación y funcionamiento.',
                    'En el caso de giros industriales, debe acompañarse de la responsiva de un Corresponsable en Instalaciones, asimismo, la declaración del propietario y del Director Responsable de Obra de que en la construcción que se trate se cuenta con los equipos y sistemas de seguridad para situaciones de emergencia, cumpliendo con las Normas y las Normas Oficiales Mexicanas correspondientes, tanto la responsiva como las manifestaciones correspondientes se encuentran incluidas en este formato.',
                    'Declaración de la persona propietaria y el Director o Directora Responsable de Obra que la construcción cuenta con los equipos y sistemas de seguridad para situaciones de emergencia por lo que se cumple con las obligaciones derivadas de las Normas Oficiales Mexicanas y demás normatividad aplicable.',
                    'En su caso, los resultados de las pruebas a las que se refieren los artículos 185 y 186 del Reglamento de Construcciones para el Distrito Federal, cuando sea necesario comprobar la seguridad de una estructura por medio de pruebas de carga en los siguientes casos:',
                    'a) En las obras provisionales o de recreación que puedan albergar a más de 100 personas; determinado por el dictamen técnico de estabilidad o seguridad estructural expedido por un Corresponsable en Seguridad Estructural',
                    'b) Cuando no exista suficiente evidencia teórica o experimental para juzgar en forma confiable la seguridad de la estructura en cuestión, y *Cuando la Delegación previa opinión de la Secretaría de Obras y Servicios lo determine conveniente en razón de duda en la calidad y resistencia de los materiales o en cuanto al proyecto estructural y a los procedimientos constructivos',
                    'c) Cuando la Alcaldía previa opinión de la Secretaria de Obras y Servicios, lo determine conveniente en razón de duda en la calidad y resistencia de los materiales o en cuanto al proyecto estructural y a los procedimientos constructivos.'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite que se realiza para las edificaciones e instalaciones como: escuelas públicas o privadas y cualquier otra edificación destinadas a la enseñanza; centros de reunión, como cines, teatros, salas de conciertos, salas de conferencias, auditorios, cabarets, discotecas y cualquier otro con una capacidad de ocupación superior a las 50 personas con uso distinto al habitacional, instalaciones deportivas o recreativas que sean objeto de explotación mercantil, con una capacidad de ocupación superior a las 50 personas, ferias con aparatos mecánicos, circos, carpas y cualesquier otro con usos semejantes, ascensores para personas, montacargas, escaleras mecánicas o cualquier otro mecanismo de transporte electromecánico, y edificaciones o locales donde se realicen actividades de algún giro industrial en las que excedan la ocupación de 40 m2, hospitales y clínicas, albercas con iluminación subacuática, estaciones de servicio para expendio de combustible y carburantes, así como plataformas de aterrizaje y despegue de helicópteros.',
                        'costo' => 'Sin costo',
                        'materia' => '5 Obras',
                        'tiempo' => 'Inmediata (se envía a la DGDOU para su revisión derivado que en la VUT el trámite cumple con los requisitos para su registro, falta el análisis del contenido del mismo).',
                        'en_linea' => 'Sí. en: https://ventanilla.construccion.cdmx.gob.mx  ',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Expedición de Licencia de Construcción Especial. Revalidación de la Licencia de Construcción Especial y Aviso de Terminación de Obra o Autorización de Uso y Ocupación, en su caso' => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                    'Formato TTLALPAN_LCE_1, en dos tantos originales debidamente requisitados, con firmas autógrafas.',
                    'Identificación oficial con fotografía (credencial para votar o licencia para conducir o cartilla del servicio militar nacional o pasaporte o cédula profesional o carta de naturalización o certificado de nacionalidad mexicana) Original y copia.',
                    'Documento que acredite la personalidad del representante legal, de resultar aplicable. (Acta Constitutiva, Poder Notarial, Carta Poder). Original y copia',
                    'Comprobante de pago de derechos, el cual debe presentarse posterior al ingreso de la solicitud una vez que la autoridad informe al interesado el monto a pagar. (original y copia)',
                    'Constancia de Adeudos de Predial emitida por la Administración Tributaria y el Sistema de Aguas de la Ciudad de México en la que se acredite que se encuentran al corriente de sus obligaciones. (original y copia)',
                    'Constancia de Adeudos de Agua emitida por la Administración Tributaria y el Sistema de Aguas de la Ciudad de México en la que se acredite que se encuentran al corriente de sus obligaciones. (original y copia)',
                    'a) En caso, de que la Licencia de Construcción Especial se solicite para que la obra se realice en la vía pública no serán necesarias presentar las Constancias de Adeudos.',
                    'Constancia de alineamiento y número oficial vigente. (original y copia)',
                    'Certificado único de zonificación de uso de suelo o certificado único de zonificación del suelo digital o certificado de acreditación de uso del suelo por derechos adquiridos, los cuales deberán ser verificados y firmados por el Director Responsable de Obra y/o Corresponsable en Diseño Urbano y Arquitectónico, en su caso. (original y copia)',
                    'Proyecto alternativo de captación y aprovechamiento de aguas pluviales y de tratamiento de aguas residuales aprobados por el Sistema de Aguas de la Ciudad de México. (original y copia)',
                    'Dos tantos del proyecto arquitectónico de la obra en planos a escala, de acuerdo a lo establecido en el formato TTLALPAN_LCE_1.',
                    'Memoria descriptiva de proyecto, de acuerdo a lo establecido en el formato TTLALPAN_LCE_1',
                    'Dos tantos de los proyectos de las instalaciones hidráulicas incluyendo el uso de sistemas para calentamiento de agua por medio del aprovechamiento de la energía solar, conforme a los artículos 82, 83 y 89 del Reglamento de Construcciones para el Distrito Federal, sanitarias, eléctricas, de gas e instalaciones especiales y otras que se requieran, en los que se debe incluir como mínimo: plantas, cortes e isométricos en su caso, mostrando las trayectorias de tuberías, alimentaciones, así como el diseño y memorias correspondientes; incluyendo la descripción de los dispositivos que cumplan con los requerimientos establecidos por el Reglamento y sus Normas en cuanto a salidas y muebles hidráulicos y sanitarios, equipos de extinción de fuego, sistema de captación y aprovechamiento de aguas pluviales en azotea y otras que considere el proyecto. Deberán estar firmados por el propietario o poseedor, por el proyectista indicando su número de cédula profesional, por el Director Responsable de Obra y el Corresponsable en Instalaciones, en su caso.',
                    'Dos tantos del proyecto estructural de la obra en planos debidamente acotados, con las especificaciones señaladas en el formato TTLALPAN_LCE_1.',
                    'Memoria de cálculo en la cual se describirán con el nivel de detalle suficiente para que puedan ser evaluados por un especialista externo al proyecto, debiéndose respetar los contenidos señalados en lo dispuesto en la memoria estructural consignada en el artículo 53 fracción I, inciso e) del Reglamento. Copia simple y original para cotejo.',
                    'Proyecto de protección a colindancias y estar firmados por el proyectista indicando su número de cédula profesional, así como el Director Responsable de Obra y el Corresponsable en Seguridad Estructural, en su caso. Copia simple y original para cotejo.',
                    'Dos tantos del estudio de mecánica de suelos del predio de acuerdo con los alcances y lo establecido en las Normas Técnicas Complementarias para Diseño y Construcción de Cimentaciones del Reglamento, incluyendo los procedimientos constructivos de la excavación, muros de contención y cimentación, así como las recomendaciones de protección a colindancias. Deberá estar firmado por el especialista indicando su número de cédula profesional, así como por el Director Responsable de Obra y por el Corresponsable en Seguridad Estructural, en su caso.',
                    'Para el caso, de las edificaciones que pertenezcan al grupo A o subgrupo B1, según el artículo 139 del Reglamento, o para las edificaciones del subgrupo B2, acuse de ingreso de la orden de revisión del proyecto estructural emitido por el Instituto para la Seguridad de las Construcciones en la Ciudad de México. Copia simple y original para cotejo.',
                    'Libro de bitácora de obra foliado, para ser sellado por la Secretaría de Desarrollo Urbano y Vivienda o la Delegación, el cual debe conservarse en la obra, realizando su apertura en el sitio con la presencia de los autorizados para usarla, quienes lo firmarán en ese momento. Original.',
                    'Responsiva del Director Responsable de Obra del proyecto de la obra, así como de los Corresponsables en Seguridad Estructural, en Diseño Urbano y Arquitectónico e Instalaciones, las cuales se encuentran incluidas en este formato.',
                    'Dictamen favorable del estudio de impacto ambiental, en su caso. Copia simple y original para cotejo.',
                    'Póliza vigente del seguro de responsabilidad civil por daños a terceros en las obras clasificadas en el Grupo A y Subgrupo B1, según el artículo 139 de este Reglamento. Por un monto asegurado no menor del 10% del costo total de la obra construida por el tiempo de vigencia de la licencia de construcción especial. Copia simple y original para cotejo.',
                    'Dictamen técnico favorable de la Secretaría de Desarrollo Urbano y Vivienda cuando se trate de Áreas de Conservación Patrimonial y/o inmuebles afectos al patrimonio cultural urbano o sus colindantes; y/o visto bueno del Instituto Nacional de Bellas Artes y/o la licencia del Instituto Nacional de Antropología e Historia para el caso de un monumento histórico, artístico o arqueológico, según sea su ámbito de competencia de acuerdo con lo establecido en la Ley Federal en la materia. Copia simple y original para cotejo.'
                    ],
                    'detalles' => [
                        'observaciones' => 'La licencia de construcción especial es el documento que expide la Secretaría de Desarrollo Urbano y Vivienda o la Alcaldía a las y los solicitantes para poder construir, ampliar, modificar, reparar, instalar, demoler, desmantelar una obra o instalación, colocar tapial, excavar cuando no sea parte del proceso de construcción de un edificio, así como para realizar estas actividades en suelo de conservación.',
                        'costo' => 'Sí. Art 186 del Código Fiscal Vigente depende de la modalidad',
                        'materia' => '5 Obras',
                        'tiempo' => '1 o hasta 30 días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Expedición de Licencia de Relotificación y su Revalidación' => [
                    'requisitos' => [
                    'Formato TTLALPAN_ELR_1, en dos tantos originales debidamente requisitados, con firmas autógrafas.',
                    'Boleta predial del último bimestre de cada inmueble involucrado. (Original y copia para cotejo)',
                    'Certificado Único de Zonificación de Uso del Suelo o Certificado Único de Zonificación del Suelo Digital o Certificado de Acreditación de Uso del Suelo por Derechos Adquiridos. (Original y copia para cotejo)',
                    'Constancia de alineamiento y número oficial. (Original y copia para cotejo)',
                    'Escritura de propiedad del o de los inmuebles. (Original y copia simple)',
                    'Croquis en original y dos tantos que contengan, de acuerdo a lo establecido en el formato TTLALPAN_ELR_1',
                    'Constancia de Adeudos de Predial y Agua emitida por la Administración Tributaria y el Sistema de Aguas de la Ciudad de México en la que se acredite que se encuentran al corriente de sus obligaciones. (Original y copia)',
                    'Avalúo vigente de los terrenos, para el cálculo de los derechos. Original y copia',
                    'Comprobante de pago del 1% del valor del Avaluó para la Licencia de Relotificación en original y copia, el cual debe presentar posterior al ingreso de la solicitud una vez que la autoridad informe al interesado el monto a pagar',
                    'Identificación oficial con fotografía. (Original y copia)',
                    'Documento con el que se acredite la personalidad, en los casos de representante legal. (Original y copia)',
                    'b) Tratándose de licencias de relotificación, para predios mayores a 10 veces el lote tipo que marquen los Programas Delegacionales:',
                    'En el caso de que requiera estudio de impacto urbano o urbano-ambiental, dictamen aprobatorio de la Secretaría. (Original y copia)',
                    'Registros de declaración de apertura o licencias de funcionamiento, en su caso. Original y copia',
                    'Registro de manifestación de construcción, en su caso. (Original y copia)',
                    'Licencia de Construcción Especial, en su caso. (Original y copia)',
                    'Croquis de localización del polígono a relotificar, a escala de 1:500 a 1:5000, según sea su dimensión. (Original y copia)',
                    'Memoria descriptiva, impresa y en medio magnético. (Original y copia)',
                    'La relación de propietarios e interés, con expresión de la naturaleza y cuantía de su derecho; impresa y en medio magnético. (Original y copia)',
                    'La propuesta de adjudicación de inmuebles resultantes, con determinación de su uso y designación nominal de los adjudicatarios; impresa y en medio magnético. (Original y copia)',
                    'El avalúo de los inmuebles que se adjudicarán; impreso y en medio magnético. (Original y copia)',
                    'El avalúo de los derechos, edificaciones, construcciones o plantaciones que deben extinguirse o destruirse para la ejecución del proyecto de relotificación, impreso y en medio magnético. (Original y copia)',
                    'La cuenta de liquidación provisional, impresa y en medio magnético. (Original y copia)',
                    'Los planos catastrales con división de predios, impreso y en medio magnético. (Original y copia)',
                    'El plano de situación y relación con el entorno urbano, impreso y en medio magnético. (Original y copia)',
                    'El plano de delimitación del polígono a relotificar, de acuerdo a lo establecido en el formato TTLALPAN_ELR_1',
                    'Los planos de zonificación que contengan la expresión gráfica de las normas de ordenación a que se refieren los Programas, impreso y en medio magnético. (Original y copia)',
                    'El plano de clasificación y avalúo de las superficies adjudicadas, impreso y en medio magnético. (Original y copia)',
                    'El plano de adjudicación con expresión de los linderos de los inmuebles adjudicados, impreso y en medio magnético. (Original y copia)',
                    'Los planos impresos que se entregarán en una escala comprendida entre 1:500 y 1:5000, con la calidad suficiente para que puedan percibirse los linderos y la simbología utilizada, impreso y en medio magnético. (Original y copia)',
                    'Proyecto de Relotificación. (Original y copia)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual dos o más propietarias y/o de un inmueble pretendan, agrupar varios inmuebles comprendidos en un polígono de actuación sujeto a mejoramiento, para su nueva división, o rectificar los linderos de dos o más predios colindantes.',
                        'costo' => 'Sí. Art 188 del Código Fiscal Vigente 1% del valor del avalúo',
                        'materia' => '13 Obras',
                        'tiempo' => '60 días hábiles, para emitir resolución, una vez que se tenga favorable, realiza el pago y contará con 3 días hábiles, presenta pago y tendrá 15 días hábiles de Revalidación.',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                //Nuevo o Revalidación
                'Expedición de Licencia de Subdivisión, Fusión y Revalidación.' => [
                    'requisitos' => [
                    'Formato TTLALPAN_ELS_1 en dos tantos originales debidamente requisitados, con firmas autógrafas.',
                    'Documento con el que se acredite la personalidad, en los casos de representante legal. (Original y copia para cotejo)',
                    'Identificación oficial con fotografía (carta de naturalización o cartilla de servicio militar nacional o cédula profesional o pasaporte o certificado de nacionalidad mexicana o credencial para votar o licencia para conducir). (Original y copia para cotejo)',
                    'Boleta predial del último bimestre. (Original y copia para cotejo)',
                    '5.Certificado Único de Zonificación de Usos del Suelo. (Original y copia)',
                    'Constancia de alineamiento y/o número oficial. (Original y copia para cotejo)',
                    'Croquis en original y dos tantos que contengan, en la parte superior, la situación actual del o de los inmuebles, consignando las calles colindantes, la superficie y linderos reales del predio y, en la parte inferior, el anteproyecto de fusión o subdivisión, consignando también las calles colindantes, la superficie y linderos del predio o predios resultantes.',
                    'Escritura de propiedad del o de los inmuebles que pretende subdividir. (Original y copia simple para cotejo)',
                    'Constancia de Adeudos de Predial y Agua emitida por la Administración Tributaria y el Sistema de Aguas de la Ciudad de México en la que se acredite que se encuentran al corriente de sus obligaciones. (Original y copia)',
                    'Avalúos del o de los terrenos. (Original y copia) En caso de ser aprobada la solicitud y una vez que el interesado reciba la notificación por la autoridad correspondiente se presentará el o los avalúos del o de los terrenos, elaborados de conformidad con el Manual de Procedimientos Técnicos de Evaluación Inmobiliaria, así como de Autorización y Registro de Personas para practicar Avalúos expedido por la Secretaría de Finanzas de la Ciudad de México',
                    'Comprobante de pago de los derechos de la Licencia de Subdivisión o Fusión en original y copia, el cual debe presentar posterior al ingreso de la solicitud una vez que la autoridad informe al interesado el monto a pagar'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual las y los propietarios de los predios podrán obtener la licencia que les permita llevar a cabo la subdivisión o fusión de un predio.',
                        'costo' => 'Sí. Art 188 del Código Fiscal Vigente 1% del valor del avalúo',
                        'materia' => '13 Obras',
                        'tiempo' => '30 días hábiles para emitir resolución en caso de ser negativo, y contara, 5 días para subsanar y nuevamente emiten resolución positiva concluye el trámite.',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Registro de Constancia de Verificación de Seguridad Estructural y su Renovación' => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                    'Formato TTLALPAN_CSE_1, en dos tantos originales debidamente requisitados, con firmas autógrafas.',
                    'Tratándose de persona física, identificación oficial vigente con fotografía (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). Copia simple y original para cotejo. Podrá realizar el trámite una persona acreditada con carta poder firmada ante dos testigos, presentando su identificación oficial vigente con fotografía (cualquiera de las señaladas) y de la persona interesada. Copia simple y original para cotejo. En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente con fotografía (cualquiera de las señaladas). Copia simple y original para cotejo.',
                    'Tratándose de persona moral, Acta Constitutiva y Poder Notarial que acredite la personalidad de representante legal e identificación oficial vigente con fotografía de esta persona (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). Copia simple y original para cotejo. En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente (cualquiera de las señaladas). Copia simple y original para cotejo.',
                    'Carnets vigentes del Director o Directora Responsable de Obra y del Corresponsable de Instalaciones vigentes. Copia simple y original para cotejo. Carnet Vigente.'
                    ],
                    'detalles' => [
                        'observaciones' => 'a)	El Registro de la Constancia de Seguridad Estructural se debe solicitar cuando el inmueble pertenezca al grupo A (edificaciones cuya falla estructural podría causar un número elevado de pérdidas de vidas humanas, o constituir un peligro significativo por contener sustancias tóxicas o explosivas, y edificaciones cuyo funcionamiento es esencial ante una emergencia urbana) o subgrupo B1 (edificaciones de más de 30 m de altura o con más de 6,000 m2 de área total construida, ubicadas en las zonas I y II a que se aluden en el artículo 170 del Reglamento de Construcciones para el Distrito Federal, y construcciones de más de 15 m de altura o más de 3,000 m2 de área total construida, en zona III; en ambos casos las áreas se refieren a un solo cuerpo de edificio que cuente con medios propios de desalojo: acceso y escaleras, incluyendo las áreas de anexos, como pueden ser los propios cuerpos de escaleras. El área de un cuerpo que no cuente con medios propios de desalojo se adicionará a la de aquel otro a través del cual se desaloje.)',
                        'costo' => 'Sin costo',
                        'materia' => '5 Obras',
                        'tiempo' => 'Inmediata (se envía a la DGDOU para su revisión derivado que en la VUT el trámite cumple con los requisitos para su registro, falta el análisis del contenido del mismo).',
                        'en_linea' => 'Sí. en: https://ventanilla.construccion.cdmx.gob.mx  ',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                //NUEVO, REVALIDACION, AVISO DE TERMINO DE OBRA
                'Registro de Manifestación de Construcción Tipo A, revalidación del registro y aviso de terminación de obra' => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                    'Formato TTLALPAN_RMC_3, en dos tantos originales, debidamente requisitados, con firmas autógrafas.',
                    'Identificación oficial con fotografía (carta de naturalización o cartilla de servicio militar nacional o cédula profesional o pasaporte o certificado de nacionalidad mexicana o credencial para votar o licencia para conducir) (Original y copia para cotejo). Persona física',
                    'Documento con el que se acredite la personalidad, en los casos de representante legal. (Original y copia)',
                    'Comprobante de pago de los derechos establecidos en el Código Fiscal de la Ciudad de México. (Original y copia)',
                    'Constancia de alineamiento y número oficial vigente, excepto para apertura de claros de 1.5 m como máximo en construcciones hasta de dos niveles, si no se afectan elementos estructurales y no se cambia total o parcialmente el uso o destino del inmueble; e instalación o construcción de cisternas, fosas sépticas o albañales. (Original y copia)',
                    'Plano o croquis que contenga la ubicación, superficie del predio, metros cuadrados por construir, distribución y dimensiones de los espacios, área libre, y en su caso, número de cajones de estacionamiento. (Original y copia)',
                    'Aviso de intervención registrado por la Secretaría de Desarrollo Urbano y Vivienda, cuando el inmueble se encuentre en área de conservación patrimonial de la Ciudad de México. (Original y copia)',
                    'Para el caso de construcciones que requieran la instalación de tomas de agua y conexión a la red de drenaje, la solicitud y comprobante del pago de derechos. (Original y copia)',
                    'Autorización emitida por autoridad competente (INHA, INBAL, SPOTMET) cuando la obra se realice en inmuebles afectos al patrimonio cultural, urbano o que este ubicada en áreas de conservación patrimonial, incluyendo las zonas de monumentos declaradas por la federación. (Original y copia simple para cotejo)',
                    'Constancia de no adeudo de impuesto predial emitida por la Administración Tributaria. (Original y copia simple para cotejo)',
                    'Constancia de no adeudo de agua emitida por el Secretaria de Gestión Integral del Agua de la Ciudad de México. (Original y copia simple para cotejo)',
                    'En caso de ampliación, se debe presentar Licencia de Construcción, Registro de Manifestación de Construcción o Registro de Obra Ejecutada de la edificación original e identificar en el plano o croquis la edificación original y área de ampliación. (Original y copia simple para cotejo)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite mediante el cual se obtiene la autorización para que las personas físicas o morales puedan construir, ampliar, modificar, reparar, instalar, demoler o desmantelar una obra o instalación, colocar tapial, excavar cuando no sea parte del proceso de construcción de un edificio, así como para realizar estas actividades en suelo de conservación.',
                        'costo' => 'Sí. Art 186 del Código Fiscal Vigente depende de la modalidad',
                        'materia' => '5 Obras',
                        'tiempo' => '1 o hasta 30 días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Registro de Manifestación de Construcción Tipo B, C, Revalidación del registro y Aviso de terminación de obra, Uso y Ocupación' => [
                    'requisitos' => [
                    'Formato de solicitud TTLAPAN_RMC_1 en dos tantos originales debidamente requisitados, con firmas autógrafas.',
                    'Tratándose de persona física, identificación oficial vigente con fotografía (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). Copia simple y original para cotejo. Podrá realizar el trámite una persona acreditada con carta poder firmada ante dos testigos, presentando su identificación oficial vigente con fotografía (cualquiera de las señaladas) y de la persona interesada. Copia simple y original para cotejo. En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente con fotografía (cualquiera de las señaladas). Copia simple y original para cotejo.',
                    'Tratándose de persona moral, Acta Constitutiva y Poder Notarial que acredite la personalidad de representante legal e identificación oficial vigente con fotografía de esta persona (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional). Copia simple y original para cotejo. En caso de que se acredite a una persona distinta para oír y recibir notificaciones, también deberá presentar identificación oficial vigente (cualquiera de las señaladas). Copia simple y original para cotejo.',
                    'Comprobante de Pago de los derechos establecidos en el Código Fiscal de la Ciudad de México. Original y copia',
                    'Constancia de no adeudo de impuesto predial emitida por la Administración Tributaria. Copia simple y original para cotejo.',
                    'Constancia de no adeudo de agua, emitida por el Sistema de Aguas de la Ciudad de México. Copia simple y original para cotejo.',
                    'Constancia de alineamiento y número oficial vigente. Original y copia',
                    'Certificado Único de Zonificación de Uso del Suelo o Certificado Único de Zonificación del Suelo Digital o Certificado de Acreditación de Uso del Suelo por Derechos Adquiridos, los cuales deberán ser verificados y firmados por el Director Responsable de Obra y/o Corresponsable en Diseño Urbano y Arquitectónico, en su caso. Original y copia',
                    'Dos tantos del proyecto arquitectónico de la obra en planos a escala, de acuerdo a lo establecido en el formato TTLAPAN_RMC_1.',
                    'Memoria Descriptiva del proyecto de acuerdo a lo establecido en el formato TTLAPAN_RMC_1.',
                    'Dos tantos de los proyectos de las instalaciones hidráulicas incluyendo el uso de sistemas para calentamiento de agua por medio del aprovechamiento de la energía solar, de acuerdo a los requerimientos del formato TTLAPAN_RMC_1.',
                    'Dos tantos del proyecto estructural de la obra en planos debidamente acotados, de acuerdo a lo establecido en el formato TTLAPAN_RMC_1.',
                    'Memoria de Cálculo Estructural, será expedida en papel membretado de la Empresa o del proyectista, en donde conste su número de cédula profesional y firma, así como, la descripción del proyecto, localización, número de niveles subterráneos y uso conforme a lo establecido en el artículo 53 inciso e), séptimo párrafo del Reglamento de Construcciones para el Distrito Federal. Original y copia',
                    'Proyecto de protección a colindancias firmados por el proyectista indicando su número de cédula profesional, así como el Director Responsable de Obra y el Corresponsable en Seguridad Estructural, en su caso. Original y copia',
                    'Estudio de mecánica de suelos del predio de acuerdo con los alcances y lo establecido en las Normas Técnicas Complementarias para Diseño y Construcción de Cimentaciones del Reglamento, incluyendo los procedimientos constructivos de la excavación, muros de contención y cimentación, así como las recomendaciones de protección a colindancias. El estudio debe estar firmado por el especialista indicando su número de cédula profesional, así como por el Director Responsable de Obra y por el Corresponsable en Seguridad Estructural, en su caso. (por duplicado) 12. Para el caso de las edificaciones que pertenezcan al grupo A o subgrupo B1, según el artículo 139 del Reglamento, o para las edificaciones del subgrupo B2, acuse de ingreso de la orden de revisión del proyecto estructural emitido por el Instituto para la Seguridad de las Construcciones de la Ciudad de México. Original y copia',
                    'Para el caso de las edificaciones que pertenezcan al grupo A o subgrupo B1, según el artículo 139 del Reglamento, o para las edificaciones del subgrupo B2, acuse de ingreso de la solicitud de la constancia de “Registro de la Revisión por parte del Corresponsable de seguridad Estructural, del Proyecto Estructural, emitido por el Instituto para la Seguridad de las Construcciones de la Ciudad de México. Original y copia.',
                    'Libro de bitácora de obra foliado, para ser sellado por la Secretaría de Desarrollo Urbano y Vivienda o la Delegación, el cual debe conservarse en la obra, realizando su apertura en el sitio con la presencia de los autorizados para usarla, quienes lo firmarán en ese momento. Original',
                    'Responsiva del Director Responsable de Obra del proyecto de la obra, así como de los Corresponsables en los supuestos señalados en el artículo 36 del Reglamento de Construcciones para el Distrito Federal. Se encuentra en este formato de solicitud.',
                    'Póliza vigente del seguro de responsabilidad civil por daños a terceros en las obras clasificadas en el grupo A y subgrupo B1, según el artículo 139 del Reglamento de Construcciones para el Distrito Federal, por un monto asegurado no menor del 10% del costo total de la obra construida por el tiempo de vigencia de la Manifestación de Construcción. Copia simple y original para cotejo.',
                    'Para el caso de construcciones que requieran la instalación de tomas de agua y conexión a la red de drenaje, la solicitud y comprobante del pago de derechos. Copia simple y original para cotejo. Aviso ante el Instituto, cuando se trate de trabajos para la rehabilitación sísmica de edificios dañados.',
                    'Dictamen de Factibilidad de Servicios Hidráulicos. Copia simple y original para cotejo',
                    'Dictamen favorable del estudio del impacto urbano o impacto urbano ambiental, en su caso. Copia simple y original para cotejo.',
                    'Presentar acuse de recibo de la Declaratoria Ambiental ante la Secretaría del Medio Ambiente, cuando se trate de proyectos habitacionales de más de 20 viviendas. Copia simple y original para cotejo.',
                    'En zonas de conservación patrimonial con valor histórico, artístico o arqueológico, licencia del Instituto Nacional de Antropología e Historia, visto bueno del Instituto Nacional de Bellas Artes o dictamen de la Secretaría de Desarrollo Urbano y Vivienda, en su caso. Copia simple y original para cotejo.',
                    'En caso de trabajos para la rehabilitación sísmica de edificios dañados, aviso ante el Instituto para la Seguridad de las Construcciones en la Ciudad de México. Copia simple y original para cotejo.'
                    ],
                    'detalles' => [
                        'observaciones' => 'El Registro de manifestación de construcción tipo B es el trámite que se realiza para construir, ampliar, reparar o modificar una obra o instalación de uso no habitacional o mixto de hasta 5,000 m2 o hasta 10,000 m2 con uso habitacional. El Registro de manifestación de construcción tipo C es el trámite que se realiza para construir, ampliar, reparar o modificar una obra o instalación de uso no habitacional o mixto de más de 5,000 m2 o más de 10,000 m2 con uso habitacional, o construcciones que requieran de dictamen de impacto urbano o impacto urbano-ambiental.',
                        'costo' => 'Sí. Art 185 A Fracc. II inciso a y b, Fracc. III inciso a y b, Art 185 B Fracc. I inciso a y b, Fracc. II inciso a y b Código Fiscal Vigente 181, 182, 300, 301',
                        'materia' => '5 Obras',
                        'tiempo' => 'Inmediata (se envía a la DGDOU para su revisión derivado que en la VUT el trámite cumple con los requisitos para su registro, falta el análisis del contenido del mismo), 5 días hábiles para el Trámite de Uso y Ocupación.',
                        'en_linea' => 'Sí. en: https://ventanilla.construccion.cdmx.gob.mx',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                'Registro de Obra Ejecutada' => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                    'Formato TTLALPAN_ROE_1, en dos tantos originales debidamente requisitados y con firmas autógrafas.',
                    'Identificación oficial con fotografía (carta de naturalización o cartilla de servicio militar nacional o cédula profesional o pasaporte o certificado de nacionalidad mexicana o credencial para votar o licencia para conducir) (Original y copia).',
                    'Documento con el que se acredite la personalidad, en los casos de representante legal. (Original y copia).',
                    'Comprobante de pago de derechos, de acuerdo al tipo de obra, el cual debe presentarse posterior al ingreso de la solicitud una vez que la autoridad informe al interesado el monto a pagar. Original y copia y Comprobante de pago de la sanción equivalente del 5 al 10% del valor de las construcciones en proceso o terminadas, el cual debe presentar posterior al ingreso de la solicitud una vez que la autoridad informe al interesado el monto a pagar.',
                    'Constancia de alineamiento y número oficial vigente. (Original y copia)',
                    'Para el caso de construcciones que requieran la instalación de tomas de agua y conexión a la red de drenaje, la solicitud y comprobante del pago de derechos. (Original y copia)',
                    'Constancia de Adeudos de predial por la Administración Tributaria de la Ciudad de México en la que se acredite que se encuentra al corriente de sus contribuciones. (Original y copia). En caso, de que la obra se haya ejecutado en la vía pública no serán necesarias presentar las Constancias de Adeudos',
                    'Constancias del pago de Adeudos del agua emitida y el Sistema de Aguas de la Ciudad de México en la que se acredite que se encuentra al corriente de sus contribuciones. (Original y copia). En caso, de que la obra se haya ejecutado en la vía pública no serán necesarias presentar las Constancias de Adeudos',
                    'Avalúo emitido por un valuador registrado ante la Secretaría de Finanzas. (Original y copia, conforme al formato)',
                    'Demás documentos que el Reglamento de Construcciones para el Distrito Federal y otras disposiciones exijan para el registro de manifestación de construcción o para expedición de licencia de construcción especial, con las responsivas de un Director de Obra, y de los Corresponsables (se encuentran dentro de este formato), en su caso. De acuerdo al artículo 72 del Reglamento de Construcciones para el Distrito Federal.'
                    ],
                    'detalles' => [
                        'observaciones' => 'Trámite que otorga el registro a una obra ejecutada cuando esta se haya realizado sin contar con el registro de manifestación de construcción o licencia de construcción especial, y se demuestre que cumple con las disposiciones normativas y los Programas Delegacionales de Desarrollo Urbano.',
                        'costo' => 'Sí. Art. 253 del Reglamento de Construcciones 10% del valor del avalúo',
                        'materia' => '5 Obras',
                        'tiempo' => '20 días hábiles',
                        'en_linea' => 'No',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ],
                //Demolicion, suelo de conservacion, fusion/subdivision
                'Constancia de Publicitación Vecinal para Construcciones que Requieren Registro de Manifestación Tipo B o C, Licencias Especiales' => [
                    'tipo_captura' => 'predio',
                    'requisitos' => [
                    'Formato TTLALPAN_CPV_1 debidamente requisitado. (Original y copia)',
                    'Identificación oficial vigente (credencial para votar, pasaporte, licencia de conducir, Cartilla del Servicio Militar Nacional o cédula profesional) de las personas: solicitante, su representante legal y acreditada para oír y recibir notificaciones, en su caso. (Original y copia para cotejo)',
                    'Tratándose de persona moral, acta constitutiva y documento que acredite la personalidad de representante legal. (Original y copia para cotejo)',
                    'Constancia de alineamiento y número oficial vigente, (Original y copia para cotejo)',
                    'Certificado Único de Zonificación de Uso del Suelo o certificado de acreditación de uso del suelo por derechos adquiridos o el resultado de la consulta del Sistema de Información Geográfica relativo al uso y factibilidades del predio. (Original y copia para cotejo)',
                    'Un tanto del proyecto arquitectónico de la obra en planos a escala, debidamente acotados y con las especificaciones de los materiales, acabados y equipos a utilizar, en los que se debe incluir, como mínimo: croquis de localización del predio, levantamiento del estado actual, indicando las construcciones y árboles existentes; planta de conjunto, mostrando los límites del predio y la localización y uso de las diferentes partes edificadas y áreas exteriores; plantas arquitectónicas, indicando el uso de los distintos locales y las circulaciones, con el mobiliario fijo que se requiera; cortes y fachadas; cortes por fachada, cuando colinden en vía pública y detalles arquitectónicos interiores y de obra exterior; plantas, cortes e isométricos en su caso, de las instalaciones hidrosanitarias, eléctricas, gas, instalaciones especiales y otras, mostrando las trayectorias de tuberías, alimentaciones y las memorias correspondientes.',
                    'Memoria descriptiva, la cual contendrá como mínimo: el listado de locales construidos y áreas libres de que consta la obra, con la superficie y el número de ocupantes o usuarios de cada uno; los requerimientos mínimos de acceso y desplazamiento de personas con discapacidad, cumpliendo con las Normas correspondientes; coeficientes de ocupación y de utilización del suelo, de acuerdo a los Programas General, Delegacionales y/o Parciales, en su caso. (Original)',
                    'La descripción de los dispositivos que provean el cumplimiento de los requerimientos establecidos por la Ley en cuanto a salidas y muebles hidrosanitarios, niveles de iluminación y superficies de ventilación de cada local, visibilidad en salas de espectáculos, resistencia de los materiales al fuego, circulaciones y salidas de emergencia, equiposde extinciónde fuego, y diseño де las instalaciones hidrosanitarias, eléctricas, де gas и otras que se requieran. Estos documentos deben estar firmados por el propietario o poseedor, por el Director Responsable де Obra и los Corresponsables en Diseño Urbano и Arquitectónico и en Instalaciones. (Original).',
                    'Un tanto del proyecto estructural	de la obra	en planos debidamente acotados, con especificaciones que contengan una descripción completa	y detallada	de las características	de la estructura incluyendo su cimentación. Se especificarán en ellos los datos esenciales	del diseño como las cargas vivas y los coeficientes sísmicos considerados y las calidades de materiales. Se indicarán los procedimientos de construcción recomendados, cuando éstos difieran de los tradicionales.',
                    'Responsiva del Director Responsable de Obra del proyecto de la obra, así como de los Corresponsables en los supuestos señalados en el artículo 36 del Reglamento, las cuales se encuentran incluidas en este formato.',
                    'Presentar dictamen favorable del estudio de impacto urbano o impacto urbano ambiental, para los casos señalados en la fracción III del artículo 51 del Reglamento de Construcciones para el Distrito Federal. Es decir, para el caso de usos no habitacionales o mixtos de más de 5,000m2 o más de 10,000m2 con uso habitacional, o construcciones que lo requieran. (Original)',
                    'Acuse de recibo del aviso de ejecución de obras ante la Secretaría del Medio Ambiente, cuando se trate de proyectos habitacionales de más de 20 viviendas. (Original)',
                    'Cuando se trate de zonas de conservación del Patrimonio Histórico, Artístico y Arqueológico de la Federación o área de conservación patrimonial de la Ciudad de México, se requiere, además, cuando corresponda, el dictamen técnico de la Secretaría de Desarrollo Urbano y Vivienda, el visto bueno del Instituto Nacional de Bellas Artes y/o la licencia del Instituto Nacional de Antropología e Historia, así como la responsiva de un Corresponsable en Diseño Urbano y Arquitectónico. (Original)',
                    'En el caso de ampliaciones, modificaciones o reparaciones en edificaciones existentes, se debe presentar, de la obra original, la licencia de construcción especial o el registro de manifestación de construcción o el registro de obra ejecutada, así como indicar en planos la edificación original y el área donde se realizarán estos trabajos. (Original)',
                    'Manifestación de Construcción de que se trate y sus requisitos establecidos en el Reglamento de Construcciones para el Distrito Federal.',
                    'Deberán mostrarse en planos los detalles de conexiones, cambios de nivel y aberturas para ducto, en original. Los planos anteriores deben incluir el proyecto de protección a colindancias y el estudio de mecánica de suelos cuando proceda, de acuerdo con lo establecido en el Reglamento de Construcciones para el Distrito Federal. Estos documentos deben estar firmados por el Director Responsable de Obra y el Corresponsable en Seguridad Estructural, en su caso. (Original)'
                    ],
                    'detalles' => [
                        'observaciones' => 'Constancia que se emite para las Construcciones de Manifestación tipo “B” o “C”, del impacto vecinal',
                        'costo' => 'Sin costo',
                        'materia' => '5 Obras',
                        'tiempo' => '40 días hábiles',
                        'en_linea' => 'Sí. en: https://ventanilla.construccion.cdmx.gob.mx',
                        'ubicacion' => 'Ventanilla Única de Trámites: Plaza de la Constitución # 1, Tlalpan Centro, C.P. 14000 de lunes a viernes de 9:00 a 14:00 h.'
                    ]
                ]
                
            ]
        ];
    }



/**
 * Normaliza texto para comparar trámites del catálogo.
 */
private function normalizarTextoCatalogo(string $value): string {
    $value = strtr(trim($value), [
        'á'=>'a', 'é'=>'e', 'í'=>'i', 'ó'=>'o', 'ú'=>'u', 'ü'=>'u', 'ñ'=>'n',
        'Á'=>'A', 'É'=>'E', 'Í'=>'I', 'Ó'=>'O', 'Ú'=>'U', 'Ü'=>'U', 'Ñ'=>'N'
    ]);
    $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    $value = $value === false ? '' : $value;
    $value = strtoupper($value);
    $value = preg_replace('/\s+/', ' ', $value);
    return trim((string)$value);
}

/**
 * Obtiene detalles del trámite desde el catálogo interno.
 */
private function obtenerDetallesCatalogoTramite(string $materia, string $tramite): array {
    $catalogo = $this->getCatalogoTramites();
    $materiaNorm = $this->normalizarTextoCatalogo($materia);
    $tramiteNorm = $this->normalizarTextoCatalogo($tramite);

    foreach ($catalogo as $materiaKey => $tramites) {
        if ($this->normalizarTextoCatalogo((string)$materiaKey) !== $materiaNorm) {
            continue;
        }

        foreach ($tramites as $tramiteKey => $info) {
            if ($this->normalizarTextoCatalogo((string)$tramiteKey) === $tramiteNorm) {
                return is_array($info['detalles'] ?? null) ? $info['detalles'] : [];
            }
        }
    }

    return [];
}

/**
 * Extrae el número de días del texto de tiempo del trámite.
 * Ejemplos: "30 Días Hábiles" => 30, "Inmediata" => 0, "Indefinido" => null.
 */
private function extraerDiasPlazo(?string $tiempo): ?int {
    $tiempo = trim((string)$tiempo);

    if ($tiempo === '') {
        return null;
    }

    $normal = $this->normalizarTextoCatalogo($tiempo);

    if (strpos($normal, 'INMEDIATA') !== false || strpos($normal, 'INMEDIATO') !== false) {
        return 0;
    }

    if (strpos($normal, 'INDEFINIDO') !== false) {
        return null;
    }

    if (preg_match('/(\d+)/', $normal, $m)) {
        return (int)$m[1];
    }

    return null;
}

/**
 * Suma días hábiles de lunes a viernes. No considera feriados todavía.
 */
private function sumarDiasHabiles(string $fechaBase, int $dias): string {
    $fecha = new \DateTime($fechaBase);
    $fecha->setTime(0, 0, 0);

    if ($dias <= 0) {
        return $fecha->format('Y-m-d');
    }

    $agregados = 0;

    while ($agregados < $dias) {
        $fecha->modify('+1 day');
        $diaSemana = (int)$fecha->format('N');

        if ($diaSemana <= 5) {
            $agregados++;
        }
    }

    return $fecha->format('Y-m-d');
}

/**
 * Agrega al payload el plazo y la fecha estimada de entrega.
 */
private function enriquecerPayloadFechasEntrega(array $payload): array {
    $solicitud = $payload['solicitud'] ?? [];
    if (!is_array($solicitud)) {
        $solicitud = [];
    }

    $materia = (string)($solicitud['materia'] ?? '');
    $tramite = (string)($solicitud['tramite'] ?? '');

    // La serie depende del trámite exacto (Obras tiene claves 5 y 13), nunca del navegador.
    $detalles = $this->obtenerDetallesCatalogoTramite($materia, $tramite);
    if (!empty($detalles['sin_predio'])) {
        // Las pestañas abiertas antes del cambio aún pueden enviar el domicilio.
        foreach (array_keys($payload['especificos'] ?? []) as $campo) {
            if (stripos($campo, 'PREDIO_') === 0) unset($payload['especificos'][$campo]);
        }
    }

    $plazo = trim((string)($detalles['tiempo'] ?? $solicitud['plazo_tramite'] ?? ''));
    $dias = $this->extraerDiasPlazo($plazo);
    $fechaBase = date('Y-m-d');
    $fechaEstimada = $dias === null ? null : $this->sumarDiasHabiles($fechaBase, $dias);

    $payload['tramite_detalles'] = $detalles;
    $payload['solicitud']['plazo_tramite'] = $plazo;
    $payload['solicitud']['fecha_estimada_entrega'] = $fechaEstimada;
    $payload['solicitud']['fecha_ingreso_calculada'] = date('Y-m-d H:i:s');
    $payload['META_TIEMPO_RESPUESTA'] = $plazo;
    $payload['META_FECHA_ESTIMADA_ENTREGA'] = $fechaEstimada;

    return $payload;
}

/**
 * Normaliza el punto geográfico cuando el capturista lo proporciona.
 * Las coordenadas quedan tanto en específicos (para el detalle EAV) como en
 * una sección propia del payload principal de la solicitud.
 */
private function validarYNormalizarUbicacionMapa(array $payload): array {
    $especificos = $payload['especificos'] ?? [];

    if (!is_array($especificos)) {
        $especificos = [];
    }

    $latitudRaw = $especificos['UBICACION_LATITUD']
        ?? $especificos['ubicacion_latitud']
        ?? null;
    $longitudRaw = $especificos['UBICACION_LONGITUD']
        ?? $especificos['ubicacion_longitud']
        ?? null;

    $latitudNormalizada = str_replace(',', '.', trim((string)$latitudRaw));
    $longitudNormalizada = str_replace(',', '.', trim((string)$longitudRaw));

    if ($latitudNormalizada === '' && $longitudNormalizada === '') {
        unset($especificos['UBICACION_LATITUD'], $especificos['ubicacion_latitud'],
              $especificos['UBICACION_LONGITUD'], $especificos['ubicacion_longitud']);
        $payload['especificos'] = $especificos;
        unset($payload['ubicacion_mapa']);
        return $payload;
    }

    if ($latitudNormalizada === '' || $longitudNormalizada === '') {
        throw new \Exception('Completa la latitud y longitud o deja ambas coordenadas vacías.');
    }

    if (!is_numeric($latitudNormalizada) || !is_numeric($longitudNormalizada)) {
        throw new \Exception('Las coordenadas de la ubicación no tienen un formato válido.');
    }

    $latitud = (float)$latitudNormalizada;
    $longitud = (float)$longitudNormalizada;

    if ($latitud < -90 || $latitud > 90) {
        throw new \Exception('La latitud de la ubicación debe estar entre -90 y 90.');
    }

    if ($longitud < -180 || $longitud > 180) {
        throw new \Exception('La longitud de la ubicación debe estar entre -180 y 180.');
    }

    $latitudFinal = number_format($latitud, 6, '.', '');
    $longitudFinal = number_format($longitud, 6, '.', '');

    unset($especificos['ubicacion_latitud'], $especificos['ubicacion_longitud']);
    $especificos['UBICACION_LATITUD'] = $latitudFinal;
    $especificos['UBICACION_LONGITUD'] = $longitudFinal;

    $payload['especificos'] = $especificos;
    $payload['ubicacion_mapa'] = [
        'latitud' => $latitudFinal,
        'longitud' => $longitudFinal,
        'proveedor_mapa' => 'OpenStreetMap / HOT'
    ];

    return $payload;
}

   public function guardar() {
    /**
     * Guarda la solicitud completa recibida desde JS.
     * Devuelve JSON limpio para que fetch() no falle.
     */

    ini_set('display_errors', 0);
    error_reporting(E_ALL);

    ob_start();

    header('Content-Type: application/json; charset=utf-8');

    try {
        $usuario = $this->exigirUsuarioVut(true);
        $this->exigirPermisoEdicion(true);

        if (!file_exists('../app/config/config.php')) {
            throw new \Exception("Config no encontrado.");
        }

        require_once '../app/config/config.php';
        require_once '../app/Libraries/Database.php';
        require_once '../app/Models/Ventanilla.php';

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            throw new \Exception("Acceso no autorizado.");
        }

        $database = new \Database();
        $dbConn = $database->getConnection();

        if (!$dbConn) {
            throw new \Exception("Fallo de conexión a la base de datos.");
        }

        $json = file_get_contents('php://input');

        if (!$json || trim($json) === '') {
            throw new \Exception("No se recibió información para guardar.");
        }

        $payload = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception("JSON malformado: " . json_last_error_msg());
        }

        if (!is_array($payload)) {
            throw new \Exception("El payload recibido no tiene formato válido.");
        }

        if (empty($payload['solicitud']['tramite'])) {
            throw new \Exception("No se recibió el trámite de la solicitud.");
        }

        $payload = $this->validarYNormalizarUbicacionMapa($payload);

        $payload['auditoria']['capturado_por'] = [
            'id' => (int)$usuario['id'],
            'usuario' => (string)($usuario['usuario'] ?? ''),
            'nombre' => (string)($usuario['nombre'] ?? $usuario['name'] ?? ''),
            'rol' => (string)($usuario['rol'] ?? $usuario['role'] ?? ''),
            'fecha' => date('Y-m-d H:i:s')
        ];

        $payload = $this->enriquecerPayloadFechasEntrega($payload);

        $modelo = new \Ventanilla($dbConn);
        $resultado = $modelo->guardarSolicitudCompleta($payload);

        if (empty($resultado['success'])) {
            throw new \Exception($resultado['error'] ?? 'Error desconocido en el modelo.');
        }

        ob_clean();

        echo json_encode([
            'success' => true,
            'folio'   => $resultado['folio'] ?? null,
            'id'      => $resultado['id'] ?? null,
            'message' => 'Solicitud registrada correctamente.'
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    } catch (\Throwable $e) {
        ob_clean();

        http_response_code(400);

        error_log("ERROR EN VentanillaController::guardar(): " . $e->getMessage());

        echo json_encode([
            'success' => false,
            'error'   => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    ob_end_flush();
    exit;
}


/**
 * Genera el comprobante PDF dinámico.
 */
public function generarComprobante() {
    /**
     * Este buffer protege el PDF de warnings/notices que podrían romper
     * el binario enviado por Dompdf.
     */
    ob_start();

    $id_solicitud = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

    if (!$id_solicitud) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        die("Error: referencia de solicitud inválida o no proporcionada.");
    }

    $this->exigirAccesoSolicitud((int)$id_solicitud, false);

    try {
        require_once '../app/config/config.php';
        require_once '../app/Libraries/Database.php';
        require_once '../app/Models/Ventanilla.php';
        require_once '../app/Libraries/dompdf/autoload.inc.php';

        $database = new \Database();
        $dbConnection = $database->getConnection();

        if (!$dbConnection) {
            throw new \Exception("No se pudo conectar con la base de datos.");
        }

        $modelo = new \Ventanilla($dbConnection);

        $registro = $modelo->obtenerTodoParaPDF($id_solicitud);

        if (!$registro || !is_array($registro)) {
            throw new \Exception("La solicitud ID {$id_solicitud} no existe en los registros institucionales.");
        }

        /**
         * Datos finales que usará acuse_pdf.php
         */
        $datos = $this->prepararDatosParaAcuse($registro);

        error_log("=== DATOS FINALES PARA PDF ===");
        error_log(print_r($datos, true));

        /**
         * Configuración de Dompdf.
         * Uso clases totalmente calificadas para que no dependas de los use
         * del encabezado del archivo.
         */
        $options = new \Dompdf\Options();

        $projectRoot = realpath(__DIR__ . '/../../');

        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'Helvetica');
        $options->set('isHtml5ParserEnabled', true);

        if ($projectRoot) {
            $options->set('chroot', $projectRoot);
        }

        $dompdf = new \Dompdf\Dompdf($options);

        /**
         * Limpiar cualquier salida anterior antes de renderizar la vista.
         */
        if (ob_get_length()) {
            ob_clean();
        }

        /**
         * Render de la vista.
         * IMPORTANTE: usar require, no require_once.
         */
        $vistaPdf = '../app/Views/ventanilla/acuse_pdf.php';

        if (!file_exists($vistaPdf)) {
            throw new \Exception("No se encontró la vista del PDF: {$vistaPdf}");
        }

        require $vistaPdf;

        /**
         * Aquí nace $html.
         */
        $html = ob_get_clean();

        /**
         * Debug HTML.
         */
        $debugPath = __DIR__ . '/../../debug_acuse.html';
        @file_put_contents($debugPath, $html);

        error_log("HTML PDF LENGTH: " . strlen($html));

        if (trim($html) === '') {
            throw new \Exception("La vista acuse_pdf.php generó HTML vacío.");
        }

        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $folio = $datos['folio'] ?? $registro['folio'] ?? 'SIN_FOLIO';
        $folio = preg_replace('/[^A-Z0-9_\-]/i', '_', (string)$folio);

        $nombreArchivo = "Acuse_VUD_{$folio}.pdf";

        $dompdf->stream($nombreArchivo, [
            "Attachment" => false
        ]);

        exit;

    } catch (\Throwable $e) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        error_log("ERROR EN VentanillaController::generarComprobante(): " . $e->getMessage());

        die("Error crítico en la generación del comprobante: " . $e->getMessage());
    }
}


/**
 * Helper interno para obtener el primer valor válido de varios arrays/llaves.
 */
private function valDesde(array $sources, array $keys, $default = '') {
    foreach ($sources as $source) {
        if (!is_array($source)) {
            continue;
        }

        foreach ($keys as $key) {
            if (isset($source[$key]) && $source[$key] !== null && trim((string)$source[$key]) !== '') {
                return trim((string)$source[$key]);
            }
        }
    }

    return $default;
}


/**
 * Helper para convertir un valor a string seguro.
 */
private function limpiarValor($value, $default = '') {
    if ($value === null) {
        return $default;
    }

    if (is_array($value)) {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    $value = trim((string)$value);

    return $value === '' ? $default : $value;
}


/**
 * Prepara un array 100% compatible con la vista del PDF.
 *
 * Convierte el payload anidado:
 * - solicitud
 * - bifurcacion
 * - interesado
 * - representante_legal
 * - persona_autorizada
 * - especificos
 * - recibos
 * - requisitos_validados
 *
 * en una estructura híbrida:
 * - conserva arrays originales
 * - genera aliases planos
 * - genera REQ_1, REQ_2, etc.
 * - genera aliases para predio, mercado, interesado y bifurcación
 */
private function prepararDatosParaAcuse(array $registro): array
{
    $payload = [];

    if (isset($registro['payload']) && trim((string)$registro['payload']) !== '') {
        $payload = json_decode($registro['payload'], true);

        if (!is_array($payload)) {
            $payload = [];
        }
    }

    /**
     * Si obtenerTodoParaPDF() ya hizo array_merge($solicitud, $payload),
     * también tomamos datos desde $registro como respaldo.
     */
    $solicitud = $payload['solicitud']
        ?? ($registro['solicitud'] ?? []);

    $bifurcacion = $payload['bifurcacion']
        ?? ($registro['bifurcacion'] ?? []);

    $interesado = $payload['interesado']
        ?? ($registro['interesado'] ?? []);

    $representanteLegal = $payload['representante_legal']
        ?? ($registro['representante_legal'] ?? []);

    $personaAutorizada = $payload['persona_autorizada']
        ?? ($registro['persona_autorizada'] ?? []);

    $especificos = $payload['especificos']
        ?? ($registro['especificos'] ?? []);

    $recibos = $payload['recibos']
        ?? ($registro['recibos'] ?? []);

    $firmas = $payload['firmas']
        ?? ($registro['firmas'] ?? []);

    $firmaRecibido = $payload['firma_recibido']
        ?? ($registro['firma_recibido_datos'] ?? []);

    if (!is_array($firmaRecibido)) {
        $firmaRecibido = [];
    }

    $requisitosValidados = $payload['requisitos_validados']
        ?? ($registro['requisitos_validados'] ?? []);

    $observaciones = $payload['observaciones']
        ?? ($registro['observaciones'] ?? '');

    if (!is_array($solicitud)) $solicitud = [];
    if (!is_array($bifurcacion)) $bifurcacion = [];
    if (!is_array($interesado)) $interesado = [];
    if (!is_array($representanteLegal)) $representanteLegal = [];
    if (!is_array($personaAutorizada)) $personaAutorizada = [];
    if (!is_array($especificos)) $especificos = [];
    if (!is_array($recibos)) $recibos = [];
    if (!is_array($requisitosValidados)) $requisitosValidados = [];

    $intBase = $interesado['datos'] ?? [];
    $intDin  = $interesado['datos_dinamicos'] ?? [];

    if (!is_array($intBase)) $intBase = [];
    if (!is_array($intDin)) $intDin = [];

    /**
     * Array final:
     * - Primero registro
     * - Luego solicitud
     * - Luego interesado
     * - Luego específicos y recibos
     *
     * Esto permite que la vista use llaves planas.
     */
    $datos = array_merge(
        $registro,
        $solicitud,
        $intBase,
        $intDin,
        $especificos,
        $recibos
    );

    /**
     * Conservamos estructuras originales para el PDF dinámico nuevo.
     */
    $datos['payload'] = $payload;
    $datos['solicitud'] = $solicitud;
    $datos['bifurcacion'] = $bifurcacion;
    $datos['interesado'] = $interesado;
    $datos['representante_legal'] = $representanteLegal;
    $datos['persona_autorizada'] = $personaAutorizada;
    $datos['especificos'] = $especificos;
    $datos['recibos'] = $recibos;
    $datos['requisitos_validados'] = $requisitosValidados;
    $datos['firmas'] = is_array($firmas) ? $firmas : [];
    $datos['firma_recibido'] = $firmaRecibido;

    /**
     * Firma adicional de recibido/autorizado.
     * Se guarda cuando el trámite pasa a AUTORIZADO.
     */
    $datos['ESTADO_PROCESO'] = strtoupper($this->valDesde(
        [$registro, $datos],
        ['ESTADO_PROCESO', 'estado_proceso'],
        ''
    ));

    // El modelo entrega firma_recibido como arreglo incluso cuando no hay imagen.
    $datos['FIRMA_RECIBIDO'] = $this->valDesde(
        [$firmaRecibido, $registro, $datos],
        ['imagen', 'FIRMA_RECIBIDO'],
        is_string($registro['firma_recibido'] ?? null) ? trim($registro['firma_recibido']) : ''
    );

    $datos['FIRMA_RECIBIDO_NOMBRE'] = $this->valDesde(
        [$firmaRecibido, $registro, $datos],
        ['nombre', 'FIRMA_RECIBIDO_NOMBRE', 'firma_recibido_nombre'],
        ''
    );

    $datos['FIRMA_RECIBIDO_FECHA'] = $this->valDesde(
        [$firmaRecibido, $registro, $datos],
        ['fecha', 'FIRMA_RECIBIDO_FECHA', 'firma_recibido_fecha'],
        ''
    );

    $datos['FIRMA_RECIBIDO_OBSERVACIONES'] = $this->valDesde(
        [$firmaRecibido, $registro, $datos],
        ['observaciones', 'FIRMA_RECIBIDO_OBSERVACIONES', 'firma_recibido_observaciones'],
        ''
    );

    /**
     * Encabezado.
     */
    $datos['META_TRAMITE_NOMBRE'] = $this->valDesde(
        [$solicitud, $registro, $datos],
        ['tramite', 'TRAMITE', 'nombre_tramite', 'META_TRAMITE_NOMBRE'],
        'NO ESPECIFICADO'
    );

    $datos['META_MATERIA'] = $this->valDesde(
        [$solicitud, $registro, $datos],
        ['materia', 'MATERIA', 'META_MATERIA'],
        'N/A'
    );

    $datos['fecha_creacion'] = $this->valDesde(
        [$registro, $datos],
        ['fecha_ingreso', 'fecha_creacion', 'created_at', 'FECHA_INGRESO'],
        date('Y-m-d H:i:s')
    );

    $datos['PLAZO_TRAMITE'] = $this->valDesde(
        [$solicitud, $registro, $datos],
        ['plazo_tramite', 'PLAZO_TRAMITE', 'META_TIEMPO_RESPUESTA'],
        ''
    );

    $datos['FECHA_ESTIMADA_ENTREGA'] = $this->valDesde(
        [$solicitud, $registro, $datos],
        ['fecha_estimada_entrega', 'FECHA_ESTIMADA_ENTREGA', 'META_FECHA_ESTIMADA_ENTREGA'],
        ''
    );

    $datos['OBSERVACIONES'] = $this->limpiarValor($observaciones, '');

    /**
     * Bifurcación plana.
     */
    $datos['BIFURCACION_CLAVE'] = $this->valDesde(
        [$bifurcacion, $datos],
        ['clave', 'CLAVE', 'BIFURCACION_CLAVE'],
        ''
    );

    $datos['BIFURCACION_MODALIDAD'] = $this->valDesde(
        [$bifurcacion, $datos],
        ['modalidad', 'MODALIDAD', 'BIFURCACION_MODALIDAD'],
        ''
    );

    $datos['BIFURCACION_MODALIDAD_TEXTO'] = $this->valDesde(
        [$bifurcacion, $datos],
        ['modalidad_texto', 'MODALIDAD_TEXTO', 'BIFURCACION_MODALIDAD_TEXTO'],
        ''
    );

    $datos['BIFURCACION_DETALLE'] = $this->valDesde(
        [$bifurcacion, $datos],
        ['detalle', 'DETALLE', 'BIFURCACION_DETALLE'],
        ''
    );

    $datos['BIFURCACION_DETALLE_TEXTO'] = $this->valDesde(
        [$bifurcacion, $datos],
        ['detalle_texto', 'DETALLE_TEXTO', 'BIFURCACION_DETALLE_TEXTO'],
        ''
    );

    /**
     * Interesado físico/moral.
     */
    $datos['INTERESADO_NOMBRES'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['INTERESADO_NOMBRES', 'INTERESADO_NOMBRE', 'NOMBRES'],
        ''
    );

    $datos['INTERESADO_APE_PATERNO'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        [
            'INTERESADO_APE_PATERNO',
            'INTERESADO_PATERNO',
            'INTERESADO_APELLIDO_PATERNO',
            'APELLIDO_PATERNO'
        ],
        ''
    );

    $datos['INTERESADO_APE_MATERNO'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        [
            'INTERESADO_APE_MATERNO',
            'INTERESADO_MATERNO',
            'INTERESADO_APELLIDO_MATERNO',
            'APELLIDO_MATERNO'
        ],
        ''
    );

    $datos['INTERESADO_RFC'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['INTERESADO_RFC', 'RFC'],
        ''
    );

    $datos['INTERESADO_TELEFONO'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['INTERESADO_TELEFONO', 'TELEFONO', 'MORAL_TELEFONO'],
        ''
    );

    $datos['INTERESADO_EMAIL'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['INTERESADO_EMAIL', 'EMAIL', 'MORAL_EMAIL'],
        ''
    );

    $datos['MORAL_RAZON_SOCIAL'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['MORAL_RAZON_SOCIAL', 'RAZON_SOCIAL'],
        ''
    );

    $datos['MORAL_RFC'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['MORAL_RFC'],
        ''
    );

    $datos['MORAL_TELEFONO'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['MORAL_TELEFONO'],
        ''
    );

    $datos['MORAL_EMAIL'] = $this->valDesde(
        [$intDin, $intBase, $datos],
        ['MORAL_EMAIL'],
        ''
    );

    /**
     * Domicilio del interesado.
     */
    $datos['INTERESADO_ALCALDIA'] = $this->valDesde(
        [$intBase, $datos],
        ['INTERESADO_ALCALDIA', 'ALCALDIA', 'SELECT_ALCALDIA'],
        ''
    );

    $datos['INTERESADO_COLONIA'] = $this->valDesde(
        [$intBase, $datos],
        ['INTERESADO_COLONIA', 'COLONIA_NOMBRE', 'SELECT_COLONIA', 'COLONIA'],
        ''
    );

    $datos['INTERESADO_CALLE'] = $this->valDesde(
        [$intBase, $datos],
        ['INTERESADO_CALLE', 'CALLE'],
        ''
    );

    $datos['INTERESADO_NUMERO_EXTERIOR'] = $this->valDesde(
        [$intBase, $datos],
        ['INTERESADO_NUMERO_EXTERIOR', 'NUMERO_EXTERIOR', 'NUM_EXT'],
        ''
    );

    $datos['INTERESADO_CP'] = $this->valDesde(
        [$intBase, $datos],
        ['INTERESADO_CP', 'CP', 'CODIGO_POSTAL'],
        ''
    );

    /**
     * Mercado.
     */
    $datos['MERCADO_NOMBRE'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_NOMBRE'],
        ''
    );

    $datos['MERCADO_LOCAL'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_LOCAL'],
        ''
    );

    $datos['MERCADO_GIRO'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_GIRO'],
        ''
    );

    $datos['MERCADO_ALCALDIA'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_ALCALDIA'],
        ''
    );

    $datos['MERCADO_COLONIA_NOMBRE'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_COLONIA_NOMBRE', 'MERCADO_COLONIA', 'MERCADO_COLONIA_MANUAL'],
        ''
    );

    $datos['MERCADO_CALLE'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_CALLE'],
        ''
    );

    $datos['MERCADO_NUM_EXT'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_NUM_EXT', 'MERCADO_NUMERO_EXTERIOR'],
        ''
    );

    $datos['MERCADO_CP'] = $this->valDesde(
        [$especificos, $datos],
        ['MERCADO_CP'],
        ''
    );

    /**
     * Predio / ubicación del objeto.
     */
    $datos['PREDIO_ALCALDIA'] = $this->valDesde(
        [$especificos, $datos],
        ['PREDIO_ALCALDIA'],
        ''
    );

    $datos['PREDIO_COLONIA_NOMBRE'] = $this->valDesde(
        [$especificos, $datos],
        ['PREDIO_COLONIA_NOMBRE', 'PREDIO_COLONIA', 'PREDIO_COLONIA_NOLISTA'],
        ''
    );

    $datos['PREDIO_CALLE'] = $this->valDesde(
        [$especificos, $datos],
        ['PREDIO_CALLE'],
        ''
    );

    $datos['PREDIO_NUMERO_EXTERIOR'] = $this->valDesde(
        [$especificos, $datos],
        ['PREDIO_NUMERO_EXTERIOR', 'PREDIO_NUM_EXT'],
        ''
    );

    $datos['PREDIO_CODIGO_POSTAL'] = $this->valDesde(
        [$especificos, $datos],
        ['PREDIO_CODIGO_POSTAL', 'PREDIO_CP'],
        ''
    );

    /**
     * Representante legal plano.
     */
    $datos['LEG_NOMBRES'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_NOMBRES', 'LEGAL_NOMBRES'],
        ''
    );

    $datos['LEG_PATERNO'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_PATERNO', 'LEGAL_PATERNO', 'LEGAL_APELLIDO_PATERNO'],
        ''
    );

    $datos['LEG_MATERNO'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_MATERNO', 'LEGAL_MATERNO', 'LEGAL_APELLIDO_MATERNO'],
        ''
    );

    $datos['LEG_RFC'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_RFC', 'LEGAL_RFC'],
        ''
    );

    $datos['LEG_TELEFONO'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_TELEFONO', 'LEGAL_TELEFONO'],
        ''
    );

    $datos['LEG_EMAIL'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_EMAIL', 'LEGAL_EMAIL'],
        ''
    );

    $datos['LEG_DOC_PERSONALIDAD'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_DOC_PERSONALIDAD', 'LEGAL_DOC_PERSONALIDAD', 'LEGAL_DOCUMENTO_PERSONALIDAD'],
        ''
    );

    $datos['LEG_DOM_DEL'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_DOM_DEL', 'LEG_ALCALDIA', 'LEGAL_ALCALDIA'],
        ''
    );

    $datos['LEG_DOM_COLONIA'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_DOM_COLONIA', 'LEG_COLONIA', 'LEGAL_COLONIA'],
        ''
    );

    $datos['LEG_DOM_CALLE'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_DOM_CALLE', 'LEGAL_CALLE', 'LEGAL_DOMICILIO_CALLE', 'LEG_DIRECCION_SIMPLE'],
        ''
    );

    $datos['LEG_DOM_NUM_EXT'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_DOM_NUM_EXT', 'LEGAL_NUMERO_EXTERIOR', 'LEGAL_DOMICILIO_NUMERO_EXTERIOR'],
        ''
    );

    $datos['LEG_DOM_CP'] = $this->valDesde(
        [$representanteLegal, $datos],
        ['LEG_DOM_CP', 'LEGAL_CP', 'LEGAL_CODIGO_POSTAL'],
        ''
    );

    /**
     * Persona autorizada plana.
     */
    $datos['AUT_NOMBRES'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_NOMBRES', 'AUTORIZADA_NOMBRES'],
        ''
    );

    $datos['AUT_PATERNO'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_PATERNO', 'AUTORIZADA_PATERNO', 'AUTORIZADA_APELLIDO_PATERNO'],
        ''
    );

    $datos['AUT_MATERNO'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_MATERNO', 'AUTORIZADA_MATERNO', 'AUTORIZADA_APELLIDO_MATERNO'],
        ''
    );

    $datos['AUT_RFC'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_RFC', 'AUTORIZADA_RFC'],
        ''
    );

    $datos['AUT_TELEFONO'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_TELEFONO', 'AUTORIZADA_TELEFONO'],
        ''
    );

    $datos['AUT_EMAIL'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_EMAIL', 'AUTORIZADA_EMAIL'],
        ''
    );

    $datos['AUT_DOC_PERSONALIDAD'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_DOC_PERSONALIDAD', 'AUTORIZADA_DOCUMENTO_PERSONALIDAD', 'AUTORIZADA_DOC_PERSONALIDAD'],
        ''
    );

    $datos['AUT_DOM_DEL'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_DOM_DEL', 'AUTORIZADA_DOM_DEL', 'AUTORIZADA_ALCALDIA'],
        ''
    );

    $datos['AUT_DOM_COLONIA'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_DOM_COLONIA', 'AUTORIZADA_DOM_COLONIA', 'AUTORIZADA_COLONIA'],
        ''
    );

    $datos['AUT_DOM_CALLE'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_DOM_CALLE', 'AUTORIZADA_DOMICILIO_CALLE', 'AUT_DOM_CALLE_MANUAL', 'AUTORIZADA_DOMICILIO_CALLE_MANUAL'],
        ''
    );

    $datos['AUT_DOM_NUM_EXT'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_DOM_NUM_EXT', 'AUTORIZADA_DOMICILIO_NUMERO_EXTERIOR'],
        ''
    );

    $datos['AUT_DOM_CP'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_DOM_CP', 'AUTORIZADA_DOM_CP', 'AUTORIZADA_CODIGO_POSTAL'],
        ''
    );

    $datos['AUT_DOMICILIO_PROCESAL'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_DOMICILIO_PROCESAL', 'AUTORIZADA_DOMICILIO_PROCESAL'],
        ''
    );

    $datos['AUT_PERSONA_NOMBRE_EXTRA'] = $this->valDesde(
        [$personaAutorizada, $datos],
        ['AUT_PERSONA_NOMBRE_EXTRA', 'AUTORIZADA_PERSONA_NOMBRE_EXTRA'],
        ''
    );

    /**
     * Requisitos: genera REQ_1, REQ_2, etc.
     */
    if (is_array($requisitosValidados)) {
        foreach ($requisitosValidados as $i => $req) {
            $req = $this->limpiarValor($req, '');

            if ($req !== '') {
                $datos['REQ_' . ($i + 1)] = $req;
            }
        }
    }

    /**
     * Recibos planos, por si el PDF viejo los necesita.
     */
    if (is_array($recibos)) {
        foreach ($recibos as $key => $value) {
            $upperKey = strtoupper((string)$key);
            $datos[$upperKey] = $this->limpiarValor($value, '');
        }
    }

    /**
     * Específicos planos en mayúscula, para máxima compatibilidad.
     */
    if (is_array($especificos)) {
        foreach ($especificos as $key => $value) {
            $upperKey = strtoupper((string)$key);

            if (!isset($datos[$upperKey])) {
                $datos[$upperKey] = $this->limpiarValor($value, '');
            }
        }
    }

    return $datos;
}


/**
 * Carga la vista principal de Ventanilla.
 */
public function index() {
    vut_iniciar_sesion();

    try {
        $usuario = $this->exigirUsuarioVut(false);
        $this->exigirPermisoEdicion(false);

        $catalogoCompleto = $this->getCatalogoTramites();
        $materias = array_keys($catalogoCompleto);

        $data = [
            'pageTitle'     => 'Ventanilla Única de Trámites - Tlalpan',
            'user'          => $usuario,
            'materias'      => $materias,
            'catalogo_json' => $catalogoCompleto
        ];

        $viewContent = '../app/Views/ventanilla/index.php';
        require_once '../app/Views/layouts/main.php';

    } catch (\Throwable $e) {
        error_log("ERROR EN VentanillaController::index(): " . $e->getMessage());
        die("Error al cargar la interfaz de ventanilla: " . $e->getMessage());
    }
}





/**
 * Abre el formulario actual en modo edición.
 * No genera folio nuevo; precarga la solicitud existente.
 */
public function edit() {
    return $this->editar();
}

public function editar() {
    vut_iniciar_sesion();

    try {
        $usuario = $this->exigirUsuarioVut(false);
        $this->exigirPermisoEdicion(false);

        $idSolicitud = (int)($_GET['id'] ?? $_GET['id_solicitud'] ?? 0);

        if ($idSolicitud <= 0) {
            throw new \Exception('ID de solicitud inválido para edición.');
        }

        $this->exigirAccesoSolicitud($idSolicitud, false, true);

        $modelo = new \Ventanilla($this->db);

        if (!method_exists($modelo, 'obtenerSolicitudParaEditar')) {
            throw new \Exception('El modelo todavía no tiene el método obtenerSolicitudParaEditar().');
        }

        $solicitudEdit = $modelo->obtenerSolicitudParaEditar($idSolicitud);

        if (!$solicitudEdit) {
            throw new \Exception('No se encontró la solicitud que intentas editar.');
        }

        $catalogoCompleto = $this->getCatalogoTramites();
        $materias = array_keys($catalogoCompleto);

        $data = [
            'pageTitle'      => 'Editar solicitud VUT - Tlalpan',
            'user'           => $usuario,
            'materias'       => $materias,
            'catalogo_json'  => $catalogoCompleto,
            'modo_edicion'   => true,
            'id_solicitud'   => $idSolicitud,
            'solicitud_edit' => $solicitudEdit
        ];

        $viewContent = '../app/Views/ventanilla/index.php';
        require_once '../app/Views/layouts/main.php';

    } catch (\Throwable $e) {
        error_log('ERROR EN VentanillaController::editar(): ' . $e->getMessage());
        die('Error al abrir la edición de la solicitud: ' . $e->getMessage());
    }
}

/**
 * Guarda cambios de una solicitud existente.
 */
public function actualizar() {
    vut_iniciar_sesion();

    header('Content-Type: application/json; charset=utf-8');

    try {
        $usuario = $this->exigirUsuarioVut(true);
        $this->exigirPermisoEdicion(true);

        $raw = file_get_contents('php://input');
        $payload = json_decode($raw, true);

        if (!is_array($payload)) {
            throw new \Exception('Payload inválido para actualización.');
        }

        $idSolicitud = (int)($payload['id_solicitud'] ?? $payload['id'] ?? $_GET['id'] ?? 0);

        if ($idSolicitud <= 0) {
            throw new \Exception('ID de solicitud inválido para actualización.');
        }

        $this->exigirAccesoSolicitud($idSolicitud, true, true);

        unset($payload['id_solicitud'], $payload['id']);

        $payload = $this->validarYNormalizarUbicacionMapa($payload);

        $modelo = new \Ventanilla($this->db);

        $auditoriaExistente = $modelo->obtenerAuditoriaSolicitud($idSolicitud);
        $capturadoPor = $auditoriaExistente['capturado_por'] ?? null;

        if (!is_array($capturadoPor) || empty($capturadoPor['id'])) {
            $capturadoPor = [
                'id' => (int)$usuario['id'],
                'usuario' => (string)($usuario['usuario'] ?? ''),
                'nombre' => (string)($usuario['nombre'] ?? $usuario['name'] ?? ''),
                'rol' => (string)($usuario['rol'] ?? $usuario['role'] ?? ''),
                'fecha' => date('Y-m-d H:i:s')
            ];
        }

        $payload['auditoria'] = is_array($auditoriaExistente) ? $auditoriaExistente : [];
        $payload['auditoria']['capturado_por'] = $capturadoPor;
        $payload['auditoria']['actualizado_por'] = [
            'id' => (int)$usuario['id'],
            'usuario' => (string)($usuario['usuario'] ?? ''),
            'nombre' => (string)($usuario['nombre'] ?? $usuario['name'] ?? ''),
            'rol' => (string)($usuario['rol'] ?? $usuario['role'] ?? ''),
            'fecha' => date('Y-m-d H:i:s')
        ];

        $payload = $this->enriquecerPayloadFechasEntrega($payload);

        if (!method_exists($modelo, 'actualizarSolicitudCompleta')) {
            throw new \Exception('El modelo todavía no tiene el método actualizarSolicitudCompleta().');
        }

        $resultado = $modelo->actualizarSolicitudCompleta($idSolicitud, $payload);

        if (empty($resultado['success'])) {
            http_response_code(400);
        }

        echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    } catch (\Throwable $e) {
        http_response_code(500);
        error_log('ERROR EN VentanillaController::actualizar(): ' . $e->getMessage());

        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}


/**
 * Dashboard / bandeja principal de Ventanilla.
 */
public function dashboard() {
    vut_iniciar_sesion();

    try {
        $usuario = $this->exigirUsuarioVut(false);
        $modelo = new \Ventanilla($this->db);

        $data = [
            'pageTitle' => 'Dashboard VUT - Bandeja de Trámites',
            'user' => $usuario,
            'estados' => method_exists($modelo, 'etiquetasEstadosProceso') ? $modelo->etiquetasEstadosProceso() : [],
            'materias' => method_exists($modelo, 'obtenerMateriasDashboard') ? $modelo->obtenerMateriasDashboard() : [],
            'tramites' => method_exists($modelo, 'obtenerTramitesDashboard') ? $modelo->obtenerTramitesDashboard() : [],
            'puede_editar' => $this->puedeEditarSolicitudes()
        ];

        $viewContent = '../app/Views/ventanilla/dashboard.php';
        require_once '../app/Views/layouts/main.php';

    } catch (\Throwable $e) {
        error_log('ERROR EN VentanillaController::dashboard(): ' . $e->getMessage());
        die('Error al cargar dashboard de ventanilla: ' . $e->getMessage());
    }
}

private function filtrosBandeja(array $usuario): array {
    $filtros = [];
    foreach (['q', 'materia', 'tramite', 'estado', 'fecha_inicio', 'fecha_fin'] as $campo) {
        if (!is_string($_GET[$campo] ?? '')) {
            throw new InvalidArgumentException('Filtro no válido.');
        }
        $filtros[$campo] = trim($_GET[$campo] ?? '');
    }
    foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
        $fecha = $filtros[$campo];
        if ($fecha !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $p)
            || !checkdate((int)$p[2], (int)$p[3], (int)$p[1]))) {
            throw new InvalidArgumentException('Revisa las fechas del filtro.');
        }
    }
    if ($filtros['fecha_fin'] !== '' && $filtros['fecha_inicio'] > $filtros['fecha_fin']) {
        throw new InvalidArgumentException('La fecha inicial no puede ser posterior a la final.');
    }
    $filtros['estado'] = strtoupper($filtros['estado']);
    if ($filtros['estado'] !== '' && !in_array($filtros['estado'], (new Ventanilla($this->db))->estadosProcesoPermitidos(), true)) {
        throw new InvalidArgumentException('Estatus no válido.');
    }
    if (!$this->puedeVerTodasLasSolicitudes()) {
        $filtros['solo_propias'] = true;
        $filtros['usuario_id'] = (int)$usuario['id'];
    }
    if ($this->rolActualVut() === 'capturista') {
        $filtros['editor_propio'] = (int)$usuario['id'];
    }
    $filtros['puede_editar'] = $this->puedeEditarSolicitudes();
    return $filtros;
}

public function exportarExcel(): void {
    $usuario = $this->exigirUsuarioVut(true);
    try {
        $filtros = $this->filtrosBandeja($usuario);
        session_write_close();
        require_once __DIR__ . '/../Libraries/ReporteVut.php';
        $modelo = new Ventanilla($this->db);
        ReporteVut::descargar($modelo->filasReporte($filtros));
    } catch (Throwable $e) {
        $filtroInvalido = $e instanceof InvalidArgumentException;
        if (!$filtroInvalido) error_log('Error de exportación VUT: ' . $e->getMessage());
        http_response_code($filtroInvalido ? 400 : 500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => $filtroInvalido
            ? $e->getMessage() : 'No se pudo generar el Excel. Revisa el registro del servidor.']);
    }
}

public function dashboardData() {
    vut_iniciar_sesion();

    header('Content-Type: application/json; charset=utf-8');

    try {
        $usuario = $this->exigirUsuarioVut(true);
        $modelo = new \Ventanilla($this->db);

        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = (int)($_GET['limit'] ?? 25);
        if ($limit <= 0 || $limit > 200) {
            $limit = 25;
        }

        $filtros = $this->filtrosBandeja($usuario);
        $filtros['limit'] = $limit;
        $filtros['offset'] = ($page - 1) * $limit;

        $lista = $modelo->listarSolicitudesDashboard($filtros);
        $resumen = $modelo->obtenerResumenDashboard($filtros);

        echo json_encode([
            'success' => true,
            'summary' => $resumen,
            'rows' => $lista['rows'] ?? [],
            'total' => (int)($lista['total'] ?? 0),
            'page' => $page,
            'limit' => $limit,
            'pages' => max(1, (int)ceil(((int)($lista['total'] ?? 0)) / $limit))
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    } catch (\Throwable $e) {
        http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
        error_log('ERROR EN VentanillaController::dashboardData(): ' . $e->getMessage());

        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

/**
 * Cambia el estado de una solicitud desde el dashboard.
 */
public function cambiarEstado() {
    vut_iniciar_sesion();

    header('Content-Type: application/json; charset=utf-8');

    try {
        $this->exigirUsuarioVut(true);
        $this->exigirPermisoEdicion(true);

        $raw = file_get_contents('php://input');
        $payload = json_decode($raw, true);

        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $idSolicitud = (int)($payload['id_solicitud'] ?? $payload['id'] ?? 0);
        $estadoNuevo = strtoupper(trim((string)($payload['estado'] ?? $payload['estado_nuevo'] ?? '')));
        $observaciones = trim((string)($payload['observaciones'] ?? ''));
        $firmaRecibido = $payload['firma_recibido'] ?? null;

        if (!is_array($firmaRecibido)) {
            $firmaRecibido = null;
        }

        if ($idSolicitud <= 0) {
            throw new \Exception('ID de solicitud inválido.');
        }

        $this->exigirAccesoSolicitud($idSolicitud, true, true);

        if ($estadoNuevo === '') {
            throw new \Exception('Selecciona un estado válido.');
        }

        $usuarioId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
        $usuarioNombre = $_SESSION['user']['nombre']
            ?? $_SESSION['user']['name']
            ?? $_SESSION['nombre']
            ?? $_SESSION['usuario']
            ?? 'SISTEMA';

        $modelo = new \Ventanilla($this->db);
        $resultado = $modelo->cambiarEstadoSolicitud(
            $idSolicitud,
            $estadoNuevo,
            $observaciones,
            $usuarioId,
            $usuarioNombre,
            $firmaRecibido
        );

        if (empty($resultado['success'])) {
            http_response_code(400);
        }

        echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    } catch (\Throwable $e) {
        http_response_code(500);
        error_log('ERROR EN VentanillaController::cambiarEstado(): ' . $e->getMessage());

        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

/**
 * Detalle de una solicitud para modal del dashboard.
 */
public function detalle() {
    vut_iniciar_sesion();

    header('Content-Type: application/json; charset=utf-8');

    try {
        $usuario = $this->exigirUsuarioVut(true);
        $idSolicitud = (int)($_GET['id'] ?? $_GET['id_solicitud'] ?? 0);

        if ($idSolicitud <= 0) {
            throw new \Exception('ID de solicitud inválido.');
        }

        $this->exigirAccesoSolicitud($idSolicitud, true);

        $modelo = new \Ventanilla($this->db);
        $detalle = $modelo->obtenerDetalleDashboard($idSolicitud);

        if (!$detalle) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'error' => 'Solicitud no encontrada.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $detalle['puede_editar'] = $this->puedeEditarSolicitudes() && (
            $this->rolActualVut() !== 'capturista'
            || $modelo->solicitudPerteneceAUsuario($idSolicitud, (int)$usuario['id'])
        );
        echo json_encode([
            'success' => true,
            'data' => $detalle
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    } catch (\Throwable $e) {
        http_response_code(500);
        error_log('ERROR EN VentanillaController::detalle(): ' . $e->getMessage());

        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

}
