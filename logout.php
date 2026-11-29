<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$reason = (string) ($_GET['motivo'] ?? 'manual');

AuthService::destroySession(true);

if ($reason === 'inactividad') {
    flash('warning', 'Su sesión ha expirado por inactividad.');
}

redirect('login.php');
