<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$size = (int) ($_GET['size'] ?? 320);
$size = max(128, min(1024, $size));
$download = isset($_GET['download']) && (string) $_GET['download'] === '1';

try {
    $url = AppSettings::systemUrl();
    $svg = QrCodeService::renderSvg($url, $size, 4);

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    if ($download) {
        header('Content-Disposition: attachment; filename="ubv-lab-acceso-qr.svg"');
    }

    echo $svg;
    exit;
} catch (Throwable $exception) {
    registrar_error($exception, 'api/qr');
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No fue posible generar el código QR.';
    exit;
}
