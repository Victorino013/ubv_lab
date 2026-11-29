<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (usuario_autenticado()) {
    redirect('index.php');
}

$authTitle = 'Recuperar acceso';
$authIcon = 'bi-key-fill';
$authCardClass = 'auth-card-recovery';

$error = '';
$identifierInput = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_guard('recuperar.php');

    $action = (string) ($_POST['accion'] ?? '');

    try {
        switch ($action) {
            case 'buscar':
                $rawIdentifier = (string) ($_POST['identificador'] ?? $_POST['cedula'] ?? '');
                $identifierInput = normalizar_identificador($rawIdentifier);
                AuthService::iniciarRecuperacion($rawIdentifier);
                redirect('recuperar.php');

            case 'cambiar_metodo':
                AuthService::cambiarMetodoRecuperacion((string) ($_POST['metodo'] ?? 'pregunta'));
                redirect('recuperar.php');

            case 'enviar_codigo':
                $maskedTarget = AuthService::enviarCodigoRecuperacion();
                flash('success', 'Código de 6 dígitos enviado a ' . $maskedTarget . '. Revise su bandeja de entrada o spam.');
                redirect('recuperar.php');

            case 'verificar_codigo':
                AuthService::verificarCodigoRecuperacion((string) ($_POST['codigo'] ?? ''));
                flash('success', 'Código verificado correctamente. Ingrese su nueva contraseña.');
                redirect('recuperar.php');

            case 'verificar_pregunta':
                AuthService::verificarPreguntaRecuperacion((string) ($_POST['respuesta'] ?? ''));
                flash('success', 'Identidad verificada. Ingrese su nueva contraseña.');
                redirect('recuperar.php');

            case 'restablecer':
                AuthService::restablecerClaveRecuperacion(
                    (string) ($_POST['clave'] ?? ''),
                    (string) ($_POST['clave_confirmacion'] ?? '')
                );
                flash('success', 'Contraseña actualizada y cuenta desbloqueada exitosamente.');
                redirect('login.php');

            case 'reiniciar':
                AuthService::reiniciarRecuperacion();
                redirect('recuperar.php');

            default:
                $error = 'Acción no reconocida.';
        }
    } catch (InvalidArgumentException | RuntimeException $domainError) {
        $error = $domainError->getMessage();
    } catch (Throwable $exception) {
        registrar_error($exception, 'recuperación');
        $error = 'No fue posible procesar la recuperación. Intente nuevamente.';
    }
}

try {
    $state = AuthService::estadoRecuperacion();
} catch (Throwable $exception) {
    registrar_error($exception, 'recuperación: cuenta');
    $error = $error !== '' ? $error : 'No fue posible consultar la cuenta.';
    $state = [
        'flow' => null,
        'account' => null,
        'step' => 1,
        'has_question' => false,
        'has_email' => false,
        'active_method' => 'pregunta',
        'code_expires_in' => 0,
        'code_active' => false,
        'resend_wait' => 0,
        'smtp_ready' => false,
        'masked_email' => '',
    ];
}

$flow = $state['flow'];
$account = $state['account'];
$step = (int) $state['step'];
$hasQuestion = (bool) $state['has_question'];
$hasEmail = (bool) $state['has_email'];
$activeMethod = (string) $state['active_method'];
$codeExpiresIn = (int) $state['code_expires_in'];
$codeActive = (bool) $state['code_active'];
$resendWait = (int) $state['resend_wait'];
$smtpReady = (bool) $state['smtp_ready'];
$maskedEmail = (string) $state['masked_email'];

if ($error !== '') {
    flash('danger', $error);
}

require __DIR__ . '/includes/auth_header.php';
?>

<!-- Indicador de 3 Pasos Clave -->
<div class="step-indicator" aria-label="Progreso de recuperación">
    <span class="<?= $step === 1 ? 'active' : 'done' ?>" title="Paso 1: Identificación">1</span>
    <span class="line"></span>
    <span class="<?= $step === 2 ? 'active' : ($step > 2 ? 'done' : '') ?>" title="Paso 2: Verificación de identidad">2</span>
    <span class="line"></span>
    <span class="<?= $step === 3 ? 'active' : '' ?>" title="Paso 3: Nueva contraseña">3</span>
</div>

<?php if (!$flow): ?>
    <!-- PASO 1: Identificar la cuenta -->
    <form method="post" action="recuperar.php" class="auth-form">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="buscar">

        <div class="mb-3">
            <label class="form-label" for="identificador">Cédula o correo registrado</label>
            <div class="input-with-icon">
                <i class="bi bi-person-vcard" aria-hidden="true"></i>
                <input class="form-control" type="text" id="identificador" name="identificador" required
                       value="<?= e($identifierInput) ?>" minlength="6" maxlength="100"
                       placeholder="Ej. 12345678 o correo@ubv.edu.ve" autofocus>
            </div>
            <div class="form-text">Podrá verificar su identidad mediante pregunta de seguridad o código enviado a su correo.</div>
        </div>

        <button class="btn btn-primary w-100" type="submit">
            <i class="bi bi-search me-1" aria-hidden="true"></i>
            Buscar cuenta
        </button>
    </form>

    <div class="auth-links centered">
        <a href="login.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver al inicio de sesión</a>
    </div>

<?php else: ?>

    <!-- Resumen de cuenta identificada -->
    <div class="recovery-account">
        <div class="d-flex align-items-center gap-2">
            <span class="account-icon"><i class="bi bi-person-check" aria-hidden="true"></i></span>
            <div>
                <strong><?= e($account['nombre'] . ' ' . $account['apellido']) ?></strong>
                <small><?= e($account['cedula']) ?><?= $maskedEmail !== '' ? ' · ' . e($maskedEmail) : '' ?></small>
            </div>
        </div>
        <form method="post" action="recuperar.php">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="reiniciar">
            <button class="btn btn-sm btn-light" type="submit" title="Cambiar de cuenta" aria-label="Cambiar de cuenta">
                <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
            </button>
        </form>
    </div>

    <?php if (!empty($flow['verificado'])): ?>
        <!-- PASO 3: Restablecer contraseña -->
        <form method="post" action="recuperar.php" class="auth-form">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="restablecer">

            <div class="mb-3">
                <label class="form-label" for="clave">Nueva contraseña</label>
                <div class="password-wrap">
                    <input class="form-control" type="password" id="clave" name="clave" required minlength="6" maxlength="64"
                           autocomplete="new-password" placeholder="Mínimo 6 caracteres (letras y números)" autofocus>
                    <button class="password-toggle" type="button" data-toggle-password="clave" aria-label="Mostrar contraseña">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="clave_confirmacion">Confirmar nueva contraseña</label>
                <div class="password-wrap">
                    <input class="form-control" type="password" id="clave_confirmacion" name="clave_confirmacion" required
                           minlength="6" maxlength="64" autocomplete="new-password" placeholder="Repita la nueva contraseña">
                    <button class="password-toggle" type="button" data-toggle-password="clave_confirmacion" aria-label="Mostrar contraseña">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <button class="btn btn-primary w-100" type="submit">
                <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>
                Guardar clave y desbloquear
            </button>
        </form>

    <?php else: ?>
        <!-- PASO 2: Selector de método de verificación -->
        <?php if ($hasQuestion && $hasEmail): ?>
            <div class="recovery-methods" role="tablist" aria-label="Método de verificación">
                <form method="post" action="recuperar.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="cambiar_metodo">
                    <input type="hidden" name="metodo" value="pregunta">
                    <button type="submit" class="recovery-method-btn<?= $activeMethod === 'pregunta' ? ' active' : '' ?>">
                        <i class="bi bi-patch-question-fill" aria-hidden="true"></i>
                        <span>Pregunta secreta</span>
                    </button>
                </form>
                <form method="post" action="recuperar.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="cambiar_metodo">
                    <input type="hidden" name="metodo" value="codigo">
                    <button type="submit" class="recovery-method-btn<?= $activeMethod === 'codigo' ? ' active' : '' ?>">
                        <i class="bi bi-envelope-check-fill" aria-hidden="true"></i>
                        <span>Código al correo</span>
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($activeMethod === 'codigo'): ?>
            <!-- MÉTODO B: Código de 6 dígitos al correo electrónico -->
            <div class="security-question">
                <i class="bi bi-envelope-at-fill" aria-hidden="true"></i>
                <div>
                    <div>Código de verificación a <strong><?= e($maskedEmail) ?></strong></div>
                    <small class="text-muted d-block">
                        <?php if ($codeActive): ?>
                            Vigente durante <strong id="otpExpireClock" data-seconds="<?= $codeExpiresIn ?>"><?= sprintf('%02d:%02d', intdiv($codeExpiresIn, 60), $codeExpiresIn % 60) ?></strong>
                        <?php else: ?>
                            Enviaremos un código numérico de 6 dígitos válido por <?= (int) ceil(RECOVERY_CODE_TTL / 60) ?> minutos.
                        <?php endif; ?>
                    </small>
                </div>
            </div>

            <?php if (!$smtpReady): ?>
                <div class="app-alert alert-warning mb-3" role="alert">
                    <div class="app-alert-content">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <span>El servidor de correo SMTP aún no está configurado por el administrador. Configure SMTP en <strong>Configuración → Sesión y sistema</strong> o utilice la pregunta secreta.</span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$codeActive): ?>
                <form method="post" action="recuperar.php" class="auth-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="enviar_codigo">

                    <button class="btn btn-primary w-100" type="submit"<?= !$smtpReady ? ' disabled' : '' ?>>
                        <i class="bi bi-send-fill me-1" aria-hidden="true"></i>
                        Enviar código al correo
                    </button>
                </form>
            <?php else: ?>
                <form method="post" action="recuperar.php" class="auth-form mb-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="verificar_codigo">

                    <div class="mb-3">
                        <label class="form-label" for="codigo">Código de 6 dígitos</label>
                        <input class="form-control otp-input" type="text" id="codigo" name="codigo" required
                               minlength="6" maxlength="6" pattern="[0-9]{6}" inputmode="numeric"
                               autocomplete="one-time-code" placeholder="000000" autofocus>
                        <div class="form-text">Revise su bandeja de entrada o correo no deseado.</div>
                    </div>

                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                        Verificar código
                    </button>
                </form>

                <form method="post" action="recuperar.php" class="text-center">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="enviar_codigo">
                    <button class="btn btn-light btn-sm w-100" type="submit" id="btnResendCode"
                            data-cooldown="<?= $resendWait ?>"<?= $resendWait > 0 ? ' disabled' : '' ?>>
                        <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
                        <span id="resendCodeLabel">
                            <?= $resendWait > 0 ? "Reenviar código ({$resendWait}s)" : 'Reenviar código al correo' ?>
                        </span>
                    </button>
                </form>
            <?php endif; ?>

        <?php else: ?>
            <!-- MÉTODO A: Pregunta de seguridad -->
            <div class="security-question">
                <i class="bi bi-patch-question-fill" aria-hidden="true"></i>
                <span><?= e($account['pregunta'] ?? '') ?></span>
            </div>

            <form method="post" action="recuperar.php" class="auth-form">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="verificar_pregunta">

                <div class="mb-3">
                    <label class="form-label" for="respuesta">Respuesta de seguridad</label>
                    <input class="form-control" type="text" id="respuesta" name="respuesta" required
                           minlength="3" maxlength="60" pattern="[A-Za-z0-9áéíóúÁÉÍÓÚñÑüÜ\s]{3,60}"
                           autocomplete="off" placeholder="Escriba su respuesta" autofocus>
                    <div class="form-text">La respuesta no distingue mayúsculas ni minúsculas.</div>
                </div>

                <button class="btn btn-primary w-100" type="submit">
                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                    Verificar respuesta
                </button>
            </form>
        <?php endif; ?>

        <div class="auth-links centered">
            <form method="post" action="recuperar.php">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="reiniciar">
                <button class="btn btn-link btn-sm text-muted p-0" type="submit">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Elegir otra cuenta
                </button>
            </form>
        </div>

    <?php endif; ?>

<?php endif; ?>

<?php if ($step === 2 && $activeMethod === 'codigo' && $codeActive): ?>
<script>
(() => {
    'use strict';

    const expEl = document.getElementById('otpExpireClock');
    if (expEl) {
        let expSec = Number.parseInt(expEl.dataset.seconds || '0', 10);
        const timer = window.setInterval(() => {
            expSec = Math.max(0, expSec - 1);
            const m = Math.floor(expSec / 60);
            const s = expSec % 60;
            expEl.textContent = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            if (expSec <= 0) {
                window.clearInterval(timer);
            }
        }, 1000);
    }

    const resendBtn = document.getElementById('btnResendCode');
    const resendLabel = document.getElementById('resendCodeLabel');
    if (resendBtn && resendLabel) {
        let wait = Number.parseInt(resendBtn.dataset.cooldown || '0', 10);
        if (wait > 0) {
            const cdTimer = window.setInterval(() => {
                wait = Math.max(0, wait - 1);
                if (wait <= 0) {
                    resendBtn.disabled = false;
                    resendLabel.textContent = 'Reenviar código al correo';
                    window.clearInterval(cdTimer);
                } else {
                    resendLabel.textContent = `Reenviar código (${wait}s)`;
                }
            }, 1000);
        }
    }
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/auth_footer.php'; ?>
