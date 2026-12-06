<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$isAjaxSession = defined('UBV_AJAX') && UBV_AJAX === true;

$expireSession = static function (string $reason) use ($isAjaxSession): never {
    AuthService::destroySession(false);

    if ($isAjaxSession) {
        json_response([
            'ok' => false,
            'expirada' => true,
            'mensaje' => 'La sesión expiró.',
        ], 401);
    }

    $target = $reason === 'inactividad' ? 'login.php?inactivo=1' : 'login.php';
    redirect($target);
};

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

if (!usuario_autenticado()) {
    $expireSession('sin_sesion');
}

$currentUserAgent = AuthService::userAgentHash();
if (!empty($_SESSION['ua_hash']) && !hash_equals((string) $_SESSION['ua_hash'], $currentUserAgent)) {
    $expireSession('sesion_invalida');
}

$now = time();
$lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
$inactivityLimit = inactivity_timeout();
$graceSeconds = defined('INACTIVITY_GRACE_SECONDS') ? INACTIVITY_GRACE_SECONDS : 30;

if ($lastActivity > 0 && ($now - $lastActivity) > ($inactivityLimit + $graceSeconds)) {
    $expireSession('inactividad');
}

$lastRefreshed = (int) ($_SESSION['_session_refreshed_at'] ?? 0);
$mustRevalidate = (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET')
    || $lastRefreshed <= 0
    || ($now - $lastRefreshed) >= 30;

if ($mustRevalidate) {
    try {
        if (AuthService::refreshSession((int) usuario_id()) === null) {
            $expireSession('sesion_invalida');
        }
    } catch (Throwable $exception) {
        registrar_error($exception, 'sesión: revalidación');
    }
}

$_SESSION['last_activity'] = $now;
