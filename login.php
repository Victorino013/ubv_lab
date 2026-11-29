<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (usuario_autenticado()) {
    redirect('index.php');
}

$authTitle = 'Iniciar sesión';
$authIcon = 'bi-shield-lock-fill';
$identifier = '';
$error = '';

if (isset($_GET['inactivo']) || ($_GET['motivo'] ?? '') === 'inactividad') {
    flash('warning', 'Su sesión ha expirado por inactividad.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard('login.php');

    $identifier = normalizar_identificador((string) ($_POST['identificador'] ?? ''));
    $password = (string) ($_POST['clave'] ?? '');

    try {
        AuthService::authenticate($identifier, $password);
        redirect('index.php');
    } catch (InvalidArgumentException $authError) {
        $error = $authError->getMessage();
    } catch (Throwable $exception) {
        registrar_error($exception, 'login');
        $error = 'No fue posible validar el acceso. Verifique los servidores de base de datos.';
    }
}

if ($error !== '') {
    flash('danger', $error);
}

require __DIR__ . '/includes/auth_header.php';
?>

<form method="post" action="login.php" class="auth-form" autocomplete="on">
    <?= csrf_field() ?>

    <div class="mb-3">
        <label class="form-label" for="identificador">Cédula o correo</label>
        <div class="input-with-icon">
            <i class="bi bi-person" aria-hidden="true"></i>
            <input class="form-control" type="text" id="identificador" name="identificador"
                   value="<?= e($identifier) ?>" placeholder="Ej. 12345678 o correo@ubv.edu.ve" required autofocus
                   autocomplete="username" minlength="6" maxlength="100">
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label" for="clave">Contraseña</label>
        <div class="password-wrap">
            <input class="form-control" type="password" id="clave" name="clave" required
                   autocomplete="current-password" minlength="6" maxlength="64" placeholder="••••••••">
            <button class="password-toggle" type="button" data-toggle-password="clave" aria-label="Mostrar contraseña">
                <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <button class="btn btn-primary w-100" type="submit">
        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>
        Entrar
    </button>
</form>

<div class="auth-links">
    <a href="recuperar.php"><i class="bi bi-key" aria-hidden="true"></i> Recuperar clave</a>
    <a href="registro.php"><i class="bi bi-person-plus" aria-hidden="true"></i> Crear cuenta</a>
</div>

<?php require __DIR__ . '/includes/auth_footer.php'; ?>
