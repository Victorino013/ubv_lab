<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/Database.php';
require_once __DIR__ . '/RolePolicy.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/AppSettings.php';
require_once __DIR__ . '/SmsService.php';
require_once __DIR__ . '/QrCodeService.php';
require_once __DIR__ . '/DbSessionHandler.php';
require_once __DIR__ . '/AuthService.php';
require_once __DIR__ . '/ReservationService.php';
require_once __DIR__ . '/InventoryService.php';
require_once __DIR__ . '/UserService.php';

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    if (APP_IS_SERVERLESS && PHP_SAPI !== 'cli') {
        session_set_save_handler(new DbSessionHandler(), true);
    }

    session_name('UBVLABSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => es_peticion_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (isset($_GET['engine']) && motor_valido($_GET['engine']) && RolePolicy::can('sistema.infraestructura')) {
    Database::seleccionarEngine((string) $_GET['engine']);
} elseif (!RolePolicy::can('sistema.infraestructura')) {
    Database::seleccionarEngine(LECTURA_PREDETERMINADA);
}

if (!headers_sent() && PHP_SAPI !== 'cli') {
    ob_start();
}

$previousExceptionHandler = set_exception_handler(static function (Throwable $error): void {
    registrar_error($error, 'excepción no controlada');

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        http_response_code(500);
    }

    if (defined('UBV_AJAX') || es_solicitud_json()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok' => false,
            'mensaje' => 'No fue posible completar la operación.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }

    $errorTitle = 'Solicitud no completada';
    require __DIR__ . '/error_page.php';
    exit;
});
