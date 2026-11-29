<?php
declare(strict_types=1);

define('UBV_AJAX', true);

require_once dirname(__DIR__) . '/includes/session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response([
        'ok' => false,
        'mensaje' => 'Método no permitido.',
    ], 405);
}

csrf_guard('configuracion.php');

$action = (string) ($_POST['accion'] ?? '');
$color = strtolower(limpiar_texto($_POST['color'] ?? '', 7));
$userId = (int) usuario_id();

if ($action !== 'guardar_color' || !color_valido($color)) {
    json_response([
        'ok' => false,
        'mensaje' => 'Seleccione un color válido.',
    ], 422);
}

try {
    $userService = new UserService();
    $savedColor = $userService->actualizarColor($userId, $color);

    AuthService::refreshSession($userId);

    json_response([
        'ok' => true,
        'color' => $savedColor,
        'mensaje' => 'Color guardado en MySQL y PostgreSQL.',
    ]);
} catch (InvalidArgumentException $validationError) {
    json_response([
        'ok' => false,
        'mensaje' => $validationError->getMessage(),
    ], 422);
} catch (Throwable $exception) {
    registrar_error($exception, 'api/preferencias');

    json_response([
        'ok' => false,
        'mensaje' => 'No fue posible guardar el color.',
    ], 500);
}
