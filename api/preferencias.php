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
$userId = (int) usuario_id();

try {
    if ($action === 'guardar_color') {
        $color = strtolower(limpiar_texto($_POST['color'] ?? '', 7));
        if (!color_valido($color)) {
            json_response([
                'ok' => false,
                'mensaje' => 'Seleccione un color válido.',
            ], 422);
        }

        $userService = new UserService();
        $savedColor = $userService->actualizarColor($userId, $color);

        AuthService::refreshSession($userId);

        json_response([
            'ok' => true,
            'color' => $savedColor,
            'mensaje' => 'Color guardado en MySQL y PostgreSQL.',
        ]);
    }

    if ($action === 'guardar_fuente') {
        $fontKey = trim((string) ($_POST['fuente'] ?? ''));
        if (!AppSettings::isValidFont($fontKey)) {
            json_response([
                'ok' => false,
                'mensaje' => 'Seleccione una tipografía válida.',
            ], 422);
        }

        $spec = AppSettings::setFont($fontKey);

        json_response([
            'ok' => true,
            'fuente' => $spec['key'],
            'label' => $spec['label'],
            'css_stack' => $spec['css_stack'],
            'mono_stack' => $spec['mono_stack'],
            'base_size' => $spec['base_size'],
            'line_height' => $spec['line_height'],
            'heading_scale' => $spec['heading_scale'],
            'google_href' => AppSettings::googleFontsHref($spec['key'], true),
            'mensaje' => 'Tipografía Linux "' . $spec['label'] . '" aplicada a todo el sistema (incluyendo Login, Registro y Recuperar).',
        ]);
    }

    json_response([
        'ok' => false,
        'mensaje' => 'Acción de preferencia no reconocida.',
    ], 422);
} catch (InvalidArgumentException $validationError) {
    json_response([
        'ok' => false,
        'mensaje' => $validationError->getMessage(),
    ], 422);
} catch (Throwable $exception) {
    registrar_error($exception, 'api/preferencias');

    json_response([
        'ok' => false,
        'mensaje' => 'No fue posible guardar la preferencia.',
    ], 500);
}
