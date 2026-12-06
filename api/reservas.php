<?php
declare(strict_types=1);

define('UBV_AJAX', true);

require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__) . '/includes/PortalRepository.php';

try {
    $filters = limpiar_filtros_reserva($_GET);
    $repository = new PortalRepository();
    ReservationService::sincronizarSiCorresponde($repository->engine(), 30);
    $reservas = $repository->reservas($filters, current_user());
} catch (Throwable $exception) {
    registrar_error($exception, 'api/reservas');
    json_response([
        'ok' => false,
        'mensaje' => 'No fue posible consultar las reservas.',
    ], 500);
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Total-Count: ' . count($reservas));
header('X-Read-Engine: ' . e($repository->engineLabel()));

require APP_ROOT . '/includes/partials/reservas_rows.php';
