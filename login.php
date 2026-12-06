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

$qrLoginUrl = AppSettings::systemUrl();
$qrLoginSvg = QrCodeService::renderSvg($qrLoginUrl, 220);

require __DIR__ . '/includes/auth_header.php';
?>

<form method="post" action="login.php" class="auth-form js-submit-once" autocomplete="on">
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

    <button class="btn btn-primary w-100" type="submit" data-loading-text="Ingresando…">
        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>
        Entrar
    </button>
</form>

<div class="auth-links">
    <a href="recuperar.php"><i class="bi bi-key" aria-hidden="true"></i> Recuperar clave</a>
    <a href="registro.php"><i class="bi bi-person-plus" aria-hidden="true"></i> Crear cuenta</a>
</div>

<div class="auth-qr-bar">
    <button type="button" class="auth-qr-trigger" data-bs-toggle="modal" data-bs-target="#modalQrLogin">
        <i class="bi bi-qr-code-scan" aria-hidden="true"></i>
        <span>Acceso rápido con Código QR</span>
    </button>
</div>

<!-- Modal Código QR de acceso desde Login -->
<div class="modal fade" id="modalQrLogin" tabindex="-1" aria-labelledby="tituloQrLogin" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 390px;">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 mb-0" id="tituloQrLogin">
                    <i class="bi bi-qr-code-scan text-primary me-2" aria-hidden="true"></i>Acceso móvil por Código QR
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center py-4">
                <p class="small text-secondary mb-3">
                    Escanea este código con la cámara de tu teléfono para abrir directamente <strong><?= e(APP_NAME) ?></strong>.
                </p>
                <div class="qr-frame mb-3" id="qrLoginContainer">
                    <?= $qrLoginSvg ?>
                </div>
                <div class="qr-url-box justify-content-center mb-3">
                    <i class="bi bi-link-45deg" aria-hidden="true"></i>
                    <span><?= e($qrLoginUrl) ?></span>
                </div>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <button type="button" class="btn btn-sm btn-light" data-copy-text="<?= e($qrLoginUrl) ?>">
                        <i class="bi bi-clipboard me-1" aria-hidden="true"></i> Copiar enlace
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" data-qr-download-png="#qrLoginContainer">
                        <i class="bi bi-download me-1" aria-hidden="true"></i> Descargar PNG
                    </button>
                    <a class="btn btn-sm btn-light" href="api/qr.php?download=1">
                        <i class="bi bi-filetype-svg me-1" aria-hidden="true"></i> SVG
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/auth_footer.php'; ?>
