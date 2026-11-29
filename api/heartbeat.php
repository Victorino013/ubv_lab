<?php
declare(strict_types=1);

define('UBV_AJAX', true);

require_once dirname(__DIR__) . '/includes/session.php';

json_response([
    'ok' => true,
    'restante' => inactivity_timeout(),
    'actividad' => (int) ($_SESSION['last_activity'] ?? time()),
]);
