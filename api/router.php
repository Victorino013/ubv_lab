<?php
declare(strict_types=1);

/**
 * Front-controller seguro para despliegue en Vercel (vercel-php).
 * Aplica lista blanca estricta de rutas públicas (reemplaza las reglas .htaccess de Apache)
 * y ajusta SCRIPT_NAME / directorio de trabajo para preservar el comportamiento exacto de XAMPP.
 */

$root = dirname(__DIR__);
$rawPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$cleanPath = ltrim(rawurldecode($rawPath), '/');

if ($cleanPath === '') {
    $cleanPath = 'index.php';
}

$allowedRoutes = [
    'index.php' => 'index.php',
    'login.php' => 'login.php',
    'logout.php' => 'logout.php',
    'registro.php' => 'registro.php',
    'recuperar.php' => 'recuperar.php',
    'joins.php' => 'joins.php',
    'exportar_reporte.php' => 'exportar_reporte.php',
    'configuracion.php' => 'configuracion.php',
    'api/heartbeat.php' => 'api/heartbeat.php',
    'api/preferencias.php' => 'api/preferencias.php',
    'api/reservas.php' => 'api/reservas.php',
    'api/qr.php' => 'api/qr.php',
];

if (!isset($allowedRoutes[$cleanPath])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 · Recurso no disponible.';
    exit;
}

$targetRel = $allowedRoutes[$cleanPath];
$targetFile = $root . '/' . $targetRel;

if (!is_file($targetFile)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 · Recurso no encontrado.';
    exit;
}

$_SERVER['SCRIPT_NAME'] = '/' . $targetRel;
$_SERVER['PHP_SELF'] = '/' . $targetRel;
chdir(dirname($targetFile));

require $targetFile;
