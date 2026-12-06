<?php
declare(strict_types=1);

/**
 * Suite de pruebas de interfaz de módulos - UBV Lab
 * Ejecutar desde consola: C:\xampp\php\php.exe tests/run.php
 *
 * Principio: la interfaz de cada módulo es la superficie de prueba.
 * Todos los datos temporales creados durante las pruebas se limpian en bloques finally.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo ejecutable por CLI.');
}

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/PortalRepository.php';
require_once dirname(__DIR__) . '/includes/ReportService.php';
require_once dirname(__DIR__) . '/config/Installer.php';

$passed = 0;
$failed = 0;
$errors = [];

$test = static function (string $name, callable $fn) use (&$passed, &$failed, &$errors): void {
    try {
        $fn();
        $passed++;
        echo "  [OK]   {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        $errors[] = "{$name}: {$e->getMessage()}";
        echo "  [FAIL] {$name} -> {$e->getMessage()}\n";
    }
};

$assert = static function (bool $cond, string $message): void {
    if (!$cond) {
        throw new RuntimeException($message);
    }
};

$assertThrows = static function (string $expectedClass, callable $fn, ?string $contains = null): void {
    try {
        $fn();
    } catch (Throwable $e) {
        if (!($e instanceof $expectedClass)) {
            throw new RuntimeException("Se esperaba {$expectedClass}, se lanzó " . get_class($e) . ': ' . $e->getMessage());
        }
        if ($contains !== null && !str_contains($e->getMessage(), $contains)) {
            throw new RuntimeException("Mensaje '{$e->getMessage()}' no contiene '{$contains}'");
        }
        return;
    }

    throw new RuntimeException("Se esperaba excepción {$expectedClass}, pero no se lanzó ninguna.");
};

echo "\n=== UBV Lab · Suite de Pruebas de Módulos ===\n\n";

/* ------------------------------------------------------------
   1. RolePolicy (RBAC puro en memoria)
   ------------------------------------------------------------ */
$test('RolePolicy: permisos, jerarquía, pestañas y alcances por rol', static function () use ($assert): void {
    $admin = ['id' => 1, 'nombre_rol' => 'Administrador'];
    $docente = ['id' => 2, 'nombre_rol' => 'Docente'];
    $estudiante = ['id' => 3, 'nombre_rol' => 'Estudiante'];

    $assert(RolePolicy::level('Administrador') > RolePolicy::level('Docente'), 'Jerarquía Admin > Docente');
    $assert(RolePolicy::level('Docente') > RolePolicy::level('Estudiante'), 'Jerarquía Docente > Estudiante');

    $assert(RolePolicy::allowedTabs($admin) === ['reservas', 'equipos', 'usuarios', 'academico'], 'Pestañas Admin');
    $assert(RolePolicy::allowedTabs($docente) === ['reservas', 'equipos', 'usuarios', 'academico'], 'Pestañas Docente');
    $assert(RolePolicy::allowedTabs($estudiante) === ['reservas', 'equipos'], 'Pestañas Estudiante');

    $assert(RolePolicy::reservationScope($admin) === 'all', 'Scope Admin');
    $assert(RolePolicy::reservationScope($docente) === 'docente', 'Scope Docente');
    $assert(RolePolicy::reservationScope($estudiante) === 'own', 'Scope Estudiante');

    $assert(RolePolicy::can('reportes.ver_sql', $admin) && !RolePolicy::can('reportes.ver_sql', $docente), 'SQL solo Admin');
    $assert(RolePolicy::can('reportes.ver', $docente) && !RolePolicy::can('reportes.ver', $estudiante), 'Reportes Admin+Docente');
    $assert(RolePolicy::canManageUsers($admin) && RolePolicy::canManageUsers($docente) && !RolePolicy::canManageUsers($estudiante), 'Gestión de usuarios');
    $assert(RolePolicy::canManageEquipment($admin) && !RolePolicy::canManageEquipment($docente), 'Inventario solo Admin');

    $assert(RolePolicy::canAssignReservationTo(['id_usuario' => 3, 'nombre_rol' => 'Estudiante'], $docente), 'Docente asigna a Estudiante');
    $assert(!RolePolicy::canAssignReservationTo(['id_usuario' => 1, 'nombre_rol' => 'Administrador'], $docente), 'Docente no asigna a Admin');
    $assert(!RolePolicy::canDeleteReservation(['id_usuario' => 3], $docente), 'Docente no elimina reservas físicamente');
    $assert(RolePolicy::canDeleteReservation(['id_usuario' => 3], $admin), 'Admin sí puede eliminar reservas');
    $assert(!RolePolicy::canDeleteUser(['id_usuario' => 1, 'nombre_rol' => 'Administrador'], $admin), 'Admin no puede auto-eliminarse');
});

/* ------------------------------------------------------------
   2. Utilidades puras, contraste WCAG y sanitización
   ------------------------------------------------------------ */
$test('Helpers: contraste WCAG, tema, normalización de identificadores y validadores', static function () use ($assert): void {
    $assert(color_contraste_texto('#fde047') === '#0f172a', 'Amarillo claro -> texto oscuro');
    $assert(color_contraste_texto('#0d6efd') === '#ffffff', 'Azul primario -> texto blanco');

    $_COOKIE['ubv_theme_mode'] = 'light';
    $assert(theme_mode() === 'light', 'Cookie light');
    $_COOKIE['ubv_theme_mode'] = 'invalid<x>';
    $assert(theme_mode() === 'dark', 'Cookie inválida cae a dark');
    unset($_COOKIE['ubv_theme_mode']);

    $assert(normalizar_identificador('V-30123456') === '30123456', 'Normaliza prefijo V-');
    $assert(normalizar_identificador('e 12345678') === '12345678', 'Normaliza prefijo e');
    $assert(normalizar_identificador('+58 414-1234567') === '04141234567', 'Normaliza teléfono internacional +58');
    $assert(normalizar_identificador('0412-991-1223') === '04129911223', 'Normaliza teléfono local con guiones');
    $assert(mask_email('victor@ubv.edu.ve') === 'vi••••@ubv.edu.ve', 'Enmascara correo');
    $assert(mask_phone('04141234567') === '0414••••567', 'Enmascara teléfono');
    $assert(trayecto_normalizado('2') === 'Trayecto II', 'Normaliza trayecto');
    $assert(turno_normalizado('manana') === 'Mañana', 'Normaliza turno');
    $assert(password_valida('Clave1') && !password_valida('sololetas'), 'Validador de contraseña');
    $assert(telefono_valido('04141234567') && !telefono_valido('02121234567'), 'Validador de teléfono móvil');

    // Tipografía exclusiva Linux, SmsService en la nube (Vonage/Infobip/Twilio/Webhook) y QrCodeService nativo
    $assert(AppSettings::isValidFont('ubuntu') && AppSettings::isValidFont('libertinus_serif') && AppSettings::isValidFont('ubuntu_mono'), 'Catálogo exclusivo de fuentes Linux');
    $assert(!AppSettings::isValidFont('merriweather') && !AppSettings::isValidFont('poppins'), 'Fuentes no-Linux excluidas');
    $hrefSingle = AppSettings::googleFontsHref('cantarell', false);
    $hrefAll = AppSettings::googleFontsHref('cantarell', true);
    $assert(str_contains($hrefSingle, 'Cantarell') && str_contains($hrefSingle, 'Ubuntu+Mono'), 'Google Fonts carga fuente Linux activa + mono');
    $assert(str_contains($hrefAll, 'Libertinus+Serif') && str_contains($hrefAll, 'Noto+Serif') && str_contains($hrefAll, 'Fira+Sans'), 'Google Fonts catálogo Linux completo');

    $assert(SmsService::toE164('04141234567', '+58') === '+584141234567', 'Conversión E.164 Venezuela');
    $capturedSms = [];
    SmsService::setConfigOverride(['provider' => 'whatsapp_direct', 'country_code' => '+58']);
    try {
        $assert(SmsService::isConfigured(), 'WhatsApp directo debe estar listo sin configuración');
        $waRes = SmsService::sendRecoveryCode('04141234567', 'Víctor', '654321');
        $assert(
            $waRes['provider'] === 'whatsapp_direct'
            && is_string($waRes['whatsapp_url'])
            && str_starts_with($waRes['whatsapp_url'], 'https://wa.me/584141234567?text=')
            && str_contains($waRes['whatsapp_url'], '654321'),
            'WhatsApp directo construye enlace wa.me válido con código OTP'
        );
    } finally {
        SmsService::setConfigOverride(null);
    }

    SmsService::setConfigOverride(['provider' => 'callmebot', 'callmebot_apikey' => '1234567', 'country_code' => '+58']);
    SmsService::setTransport(static function (array $cfg, string $e164, string $code, string $message) use (&$capturedSms): void {
        $capturedSms[] = compact('e164', 'code', 'message');
    });
    try {
        $assert(SmsService::isConfigured(), 'SmsService CallMeBot debe reportarse configurado');
        $res = SmsService::sendRecoveryCode('04141234567', 'Víctor', '654321');
        $assert($res['provider'] === 'callmebot' && $res['e164'] === '+584141234567' && $res['whatsapp_url'] === null, 'CallMeBot envía automáticamente sin enlace wa.me');
        $assert(count($capturedSms) === 1 && str_contains($capturedSms[0]['message'], '654321'), 'SmsService entrega el código real al transporte');
    } finally {
        SmsService::setTransport(null);
        SmsService::setConfigOverride(null);
    }

    $qrMatrix = QrCodeService::encodeMatrix('https://ubv-lab.vercel.app/');
    $assert(count($qrMatrix) === 29 && count($qrMatrix[0]) === 29, 'QR para URL de 27 bytes usa Versión 3 (29x29)');
    $qrSvg = QrCodeService::renderSvg('https://ubv-lab.vercel.app/', 240);
    $assert(str_starts_with($qrSvg, '<svg ') && str_contains($qrSvg, 'viewBox="0 0 37 37"'), 'SVG QR válido con quiet zone de 4 módulos');
});

/* ------------------------------------------------------------
   3. AuthService + MailerService (seam de transporte en memoria)
   ------------------------------------------------------------ */
$test('AuthService + MailerService: login, bloqueo, recuperación OTP con adaptador en memoria y desbloqueo', static function () use ($assert, $assertThrows): void {
    $userService = new UserService();
    $adminActor = ['id' => 1, 'nombre_rol' => 'Administrador'];
    $tempCedula = '99112233';
    $tempEmail = 'suite.otp@ubv.edu.ve';
    $tempSmtpFile = sys_get_temp_dir() . '/ubv_lab_test_smtp_' . bin2hex(random_bytes(4)) . '.json';
    $tempUserId = 0;
    $sentEmails = [];

    MailerService::setConfigPath($tempSmtpFile);
    MailerService::setTransport(static function (
        array $config,
        string $toEmail,
        string $recipientName,
        string $subject,
        string $htmlBody,
        string $textBody
    ) use (&$sentEmails): void {
        $sentEmails[] = compact('config', 'toEmail', 'recipientName', 'subject', 'htmlBody', 'textBody');
    });

    try {
        MailerService::saveConfig([
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'smtp_username' => 'lab.test@gmail.com',
            'smtp_password' => 'abcd efgh ijkl mnop',
            'smtp_from_name' => 'UBV Lab Test',
        ]);
        $savedCfg = MailerService::getConfig();
        $assert($savedCfg['password'] === 'abcdefghijklmnop', 'saveConfig debe eliminar espacios en clave de aplicación Gmail');
        $assert(MailerService::isConfigured(), 'MailerService debe reportarse configurado con archivo temporal');

        $tempUserId = $userService->registrarPublico([
            'cedula' => $tempCedula,
            'nombre' => 'Suite',
            'apellido' => 'Prueba',
            'correo' => $tempEmail,
            'telefono' => '04129911223',
            'clave' => 'Inicial1',
            'clave_confirmacion' => 'Inicial1',
            'pregunta' => PREGUNTAS_SEGURIDAD[1],
            'respuesta' => 'Maracaibo',
        ]);

        // 3 intentos fallidos bloquean la cuenta
        $_SESSION = [];
        for ($i = 0; $i < 3; $i++) {
            $assertThrows(InvalidArgumentException::class, static fn () => AuthService::authenticate($tempCedula, 'Incorrecta9'));
        }
        $assert(AuthService::refreshSession($tempUserId) === null, 'Cuenta bloqueada no debe pasar refreshSession');

        // Recuperación por código OTP interceptado mediante el adaptador en memoria
        AuthService::iniciarRecuperacion($tempEmail);
        AuthService::cambiarMetodoRecuperacion('codigo');
        $masked = AuthService::enviarCodigoRecuperacion();
        $assert(str_contains($masked, '@ubv.edu.ve'), 'enviarCodigoRecuperacion retorna correo enmascarado');
        $assert(count($sentEmails) === 1 && $sentEmails[0]['toEmail'] === $tempEmail, 'El adaptador de transporte debe recibir exactamente 1 correo');

        // Cooldown impide reenvío inmediato
        $assertThrows(InvalidArgumentException::class, static fn () => AuthService::enviarCodigoRecuperacion(), 'Espere');

        // Extraer código real de 6 dígitos del cuerpo enviado
        $matched = preg_match('/([0-9]{6})/', $sentEmails[0]['textBody'], $m) === 1;
        $assert($matched, 'El correo de recuperación debe incluir un código numérico de 6 dígitos');
        $otp = $m[1];

        // Código incorrecto falla, código real verifica
        $wrongOtp = $otp === '000000' ? '111111' : '000000';
        $assertThrows(InvalidArgumentException::class, static fn () => AuthService::verificarCodigoRecuperacion($wrongOtp), 'incorrecto');
        AuthService::verificarCodigoRecuperacion($otp);
        $assert(AuthService::estadoRecuperacion()['step'] === 3, 'Paso 3 alcanzado tras verificar OTP');

        // Restablecer clave y autenticar
        AuthService::restablecerClaveRecuperacion('Desbloqueo9', 'Desbloqueo9');
        $hydrated = AuthService::authenticate('V-' . $tempCedula, 'Desbloqueo9');
        $assert((int) $hydrated['id'] === $tempUserId, 'Login exitoso tras recuperación OTP por correo');
        AuthService::destroySession(false);

        // Recuperación por código SMS real buscando directamente por teléfono (+58) con adaptador en memoria
        $sentSmsCodes = [];
        SmsService::setConfigOverride(['provider' => 'vonage', 'vonage_api_key' => 'a1b2c3d4', 'vonage_api_secret' => 'secret123456', 'country_code' => '+58']);
        SmsService::setTransport(static function (array $cfg, string $e164, string $code, string $message) use (&$sentSmsCodes): void {
            $sentSmsCodes[] = compact('e164', 'code', 'message');
        });
        try {
            $smsFlow = AuthService::iniciarRecuperacion('+58 412-9911223');
            $assert($smsFlow['metodo'] === 'telefono', 'Buscar por teléfono debe preseleccionar método SMS');
            $delivery = AuthService::enviarCodigoTelefono();
            $assert($delivery['e164'] === '+584129911223' && count($sentSmsCodes) === 1, 'enviarCodigoTelefono despacha SMS real al E.164');
            $smsOtp = (string) $sentSmsCodes[0]['code'];
            $assert(codigo_verificacion_valido($smsOtp), 'Código SMS enviado debe ser de 6 dígitos');
            $assertThrows(InvalidArgumentException::class, static fn () => AuthService::enviarCodigoTelefono(), 'Espere');

            $wrongSms = $smsOtp === '000000' ? '111111' : '000000';
            $assertThrows(InvalidArgumentException::class, static fn () => AuthService::verificarCodigoTelefono($wrongSms), 'incorrecto');
            AuthService::verificarCodigoTelefono($smsOtp);
            $assert(AuthService::estadoRecuperacion()['step'] === 3, 'Paso 3 alcanzado tras verificar OTP SMS');
            AuthService::restablecerClaveRecuperacion('SmsClave9', 'SmsClave9');
            $hydratedSms = AuthService::authenticate($tempCedula, 'SmsClave9');
            $assert((int) $hydratedSms['id'] === $tempUserId, 'Login exitoso tras recuperación OTP SMS');
            AuthService::destroySession(false);
        } finally {
            SmsService::setTransport(null);
            SmsService::setConfigOverride(null);
        }
        $assert($_SESSION === [], 'destroySession limpia $_SESSION');
    } finally {
        MailerService::setTransport(null);
        MailerService::setConfigPath(null);
        if (is_file($tempSmtpFile)) {
            @unlink($tempSmtpFile);
        }
        if ($tempUserId > 0) {
            $userService->eliminar($tempUserId, $adminActor);
            Database::syncPostgresSequences();
        }
    }
});

/* ------------------------------------------------------------
   4. ReservationService (reloj inyectable) + InventoryService
   ------------------------------------------------------------ */
$test('ReservationService (reloj inyectable) + InventoryService: ventanas, anti-choque, En uso, vencimiento y turnos', static function () use ($assert, $assertThrows): void {
    $tz = new DateTimeZone(APP_TIMEZONE);
    $admin = Database::fetchOne("SELECT u.id_usuario AS id, r.nombre_rol FROM usuarios u INNER JOIN roles r ON r.id_rol = u.id_rol WHERE LOWER(r.nombre_rol) = 'administrador' LIMIT 1");
    $estudiante = Database::fetchOne("SELECT u.id_usuario AS id, r.nombre_rol FROM usuarios u INNER JOIN roles r ON r.id_rol = u.id_rol WHERE LOWER(r.nombre_rol) = 'estudiante' LIMIT 1");
    $secManana = Database::fetchOne("SELECT id_seccion, codigo_seccion, turno FROM secciones WHERE turno LIKE 'Ma%' LIMIT 1");
    $eqDisp = Database::fetchOne("SELECT id_equipo FROM equipos WHERE estado = 'Disponible' LIMIT 1");
    $mat = Database::fetchOne('SELECT id_materia FROM materias LIMIT 1');

    $assert($admin && $estudiante && $secManana && $eqDisp && $mat, 'Catálogos base requeridos');

    // Simular un miércoles aislado (2020-01-08 08:30 AM) para no afectar reservas reales de 2026+
    $simDay = new DateTimeImmutable('2020-01-08 08:30:00', $tz); // Miércoles
    $simDate = $simDay->format('Y-m-d');
    $resSvc = new ReservationService(static fn (): DateTimeImmutable => $simDay);
    $invSvc = new InventoryService();

    // Rechaza fecha pasada respecto al reloj simulado
    $assertThrows(InvalidArgumentException::class, static function () use ($resSvc, $estudiante, $eqDisp, $mat, $secManana): void {
        $resSvc->crear([
            'id_usuario' => (int) $estudiante['id'],
            'id_equipo' => (int) $eqDisp['id_equipo'],
            'id_materia' => (int) $mat['id_materia'],
            'id_seccion' => (int) $secManana['id_seccion'],
            'fecha_reserva' => '2020-01-07',
            'hora_inicio' => '08:00',
            'hora_fin' => '09:00',
        ], $estudiante);
    }, 'fechas pasadas');

    // Rechaza estudiante reservando a >30 días
    $assertThrows(InvalidArgumentException::class, static function () use ($resSvc, $estudiante, $eqDisp, $mat, $secManana): void {
        $resSvc->crear([
            'id_usuario' => (int) $estudiante['id'],
            'id_equipo' => (int) $eqDisp['id_equipo'],
            'id_materia' => (int) $mat['id_materia'],
            'id_seccion' => (int) $secManana['id_seccion'],
            'fecha_reserva' => '2020-02-19', // Miércoles > 30 días
            'hora_inicio' => '08:00',
            'hora_fin' => '09:00',
        ], $estudiante);
    }, '30 días');

    // Rechaza fin de semana (sábado 2020-01-11)
    $assertThrows(InvalidArgumentException::class, static function () use ($resSvc, $estudiante, $eqDisp, $mat, $secManana): void {
        $resSvc->crear([
            'id_usuario' => (int) $estudiante['id'],
            'id_equipo' => (int) $eqDisp['id_equipo'],
            'id_materia' => (int) $mat['id_materia'],
            'id_seccion' => (int) $secManana['id_seccion'],
            'fecha_reserva' => '2020-01-11',
            'hora_inicio' => '08:00',
            'hora_fin' => '09:00',
        ], $estudiante);
    }, 'días hábiles');

    $tempResId = 0;
    try {
        // Crear reserva en curso (08:00 - 10:00, reloj simulado = 08:30) -> equipo pasa a 'En uso'
        $tempResId = $resSvc->crear([
            'id_usuario' => (int) $estudiante['id'],
            'id_equipo' => (int) $eqDisp['id_equipo'],
            'id_materia' => (int) $mat['id_materia'],
            'id_seccion' => (int) $secManana['id_seccion'],
            'fecha_reserva' => $simDate,
            'hora_inicio' => '08:00',
            'hora_fin' => '10:00',
        ], $admin);

        $eqStateNow = (string) Database::fetchValue('SELECT estado FROM equipos WHERE id_equipo = ?', [(int) $eqDisp['id_equipo']]);
        $assert($eqStateNow === 'En uso', "El equipo debe pasar a 'En uso' durante la ventana activa (actual: {$eqStateNow})");

        // Anti-choque de equipo
        $assertThrows(InvalidArgumentException::class, static function () use ($resSvc, $admin, $eqDisp, $mat, $secManana, $simDate): void {
            $resSvc->crear([
                'id_usuario' => (int) $admin['id'],
                'id_equipo' => (int) $eqDisp['id_equipo'],
                'id_materia' => (int) $mat['id_materia'],
                'id_seccion' => (int) $secManana['id_seccion'],
                'fecha_reserva' => $simDate,
                'hora_inicio' => '09:00',
                'hora_fin' => '11:00',
            ], $admin);
        }, 'Choque de horario');

        // InventoryService bloquea cambio de turno de la sección con reserva activa conflictiva
        $assertThrows(InvalidArgumentException::class, static function () use ($invSvc, $secManana, $admin): void {
            $invSvc->actualizarSeccion((int) $secManana['id_seccion'], [
                'codigo_seccion' => (string) $secManana['codigo_seccion'],
                'turno' => 'Noche',
            ], $admin);
        }, 'fuera de ese horario');

        // Avanzar reloj simulado a 10:05 -> sincronizarVencimientos finaliza reserva y libera equipo
        $afterEnd = new DateTimeImmutable('2020-01-08 10:05:00', $tz);
        $finalized = ReservationService::sincronizarVencimientos('mysql', $afterEnd);
        $assert($finalized >= 1, 'sincronizarVencimientos debe finalizar la reserva vencida');

        $resStatus = (string) Database::fetchValue('SELECT estado_reserva FROM reservas_laboratorio WHERE id_reserva = ?', [$tempResId]);
        $eqStateAfter = (string) Database::fetchValue('SELECT estado FROM equipos WHERE id_equipo = ?', [(int) $eqDisp['id_equipo']]);
        $assert($resStatus === 'Finalizada', "La reserva vencida debe quedar Finalizada (actual: {$resStatus})");
        $assert($eqStateAfter === 'Disponible', "El equipo debe volver a Disponible tras vencer la reserva (actual: {$eqStateAfter})");
    } finally {
        if ($tempResId > 0) {
            $resSvc->eliminar($tempResId, $admin);
            ReservationService::sincronizarVencimientos('mysql');
            Database::syncPostgresSequences();
        }
    }
});

/* ------------------------------------------------------------
   5. ReportService & PortalRepository (RBAC + PDF/XLSX + Dual BD)
   ------------------------------------------------------------ */
$test('ReportService: RBAC Docente/Admin, paridad MySQL/PG y exportación PDF/XLSX', static function () use ($assert): void {
    $admin = Database::fetchOne("SELECT u.id_usuario AS id, u.cedula, r.nombre_rol FROM usuarios u INNER JOIN roles r ON r.id_rol = u.id_rol WHERE LOWER(r.nombre_rol) = 'administrador' LIMIT 1");
    $docente = Database::fetchOne("SELECT u.id_usuario AS id, u.cedula, r.nombre_rol FROM usuarios u INNER JOIN roles r ON r.id_rol = u.id_rol WHERE LOWER(r.nombre_rol) = 'docente' LIMIT 1");
    $assert($admin && $docente, 'Se requieren cuentas Admin y Docente');

    foreach (['inner', 'left', 'right', 'cross'] as $tab) {
        $mAdmin = ReportService::buildReport($tab, '', 'todos', 'mysql', $admin);
        $pAdmin = ReportService::buildReport($tab, '', 'todos', 'postgres', $admin);
        $assert(count($mAdmin['rows']) === count($pAdmin['rows']), "Admin report {$tab} distinto entre motores");

        $mDoc = ReportService::buildReport($tab, '', 'todos', 'mysql', $docente);
        $pDoc = ReportService::buildReport($tab, '', 'todos', 'postgres', $docente);
        $assert(count($mDoc['rows']) === count($pDoc['rows']), "Docente report {$tab} distinto entre motores");

        if ($tab === 'left') {
            $docCedulas = array_column($mDoc['rows'], 'cedula');
            $assert(!in_array($admin['cedula'], $docCedulas, true), 'Docente no debe ver al Admin en reporte LEFT');
        }
    }

    $rep = ReportService::buildReport('inner', '', 'todos', 'mysql', $admin);
    $pdf = ReportService::renderPdf($rep, ['generated_by' => 'Suite', 'role_label' => 'Administrador', 'include_engine' => true]);
    $xlsx = ReportService::renderXlsx($rep, ['generated_by' => 'Suite', 'role_label' => 'Administrador', 'include_engine' => true]);
    $assert(str_starts_with($pdf, '%PDF-1.4'), 'PDF 1.4 válido');
    $assert(str_starts_with($xlsx, "PK\x03\x04"), 'XLSX OOXML válido');
});

/* ------------------------------------------------------------
   6. Infraestructura: Installer, KPIs 4 estados y Paridad 100%
   ------------------------------------------------------------ */
$test('Infraestructura: prerrequisitos Installer, KPIs 4 estados y paridad 100% MySQL <-> PostgreSQL', static function () use ($assert): void {
    $prereqs = Installer::prerequisites();
    $details = array_column($prereqs, 'detail');
    $assert(in_array('zlib', $details, true), 'Installer debe verificar zlib');

    $admin = ['id' => 1, 'nombre_rol' => 'Administrador'];
    $km = (new PortalRepository('mysql'))->kpis($admin);
    $kp = (new PortalRepository('postgres'))->kpis($admin);
    $assert($km === $kp, 'KPIs deben ser idénticos entre MySQL y PostgreSQL');
    $sum = $km['equipos_disponibles'] + $km['equipos_en_uso'] + $km['equipos_mantenimiento'] + $km['equipos_fuera_servicio'];
    $assert($sum === $km['equipos_total'], 'Suma de 4 estados debe igualar equipos_total');

    $parity = Database::checkParity();
    $assert(!empty($parity['ok']), 'Paridad MySQL <-> PostgreSQL debe ser 100%');
});

echo "\nResultado: {$passed} aprobadas, {$failed} fallidas.\n";
if ($failed > 0) {
    fwrite(STDERR, "\nDetalles de fallos:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}
