<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (usuario_autenticado()) {
    redirect('index.php');
}

$authTitle = 'Crear cuenta';
$authIcon = 'bi-person-plus-fill';
$authWide = true;

$values = [
    'cedula' => '',
    'nombre' => '',
    'apellido' => '',
    'correo' => '',
    'telefono' => '',
    'pregunta' => PREGUNTAS_SEGURIDAD[0],
];
$error = '';
$studentRoleReady = false;
$dbError = '';

try {
    $studentRole = Database::fetchOne(
        "SELECT id_rol, nombre_rol FROM roles WHERE LOWER(nombre_rol) = 'estudiante' LIMIT 1"
    );
    $studentRoleReady = $studentRole !== null;
} catch (Throwable $exception) {
    registrar_error($exception, 'registro: catálogos');
    $dbError = 'No hay conexión con la base de datos. Ejecute el instalador.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard('registro.php');

    $values['cedula'] = limpiar_texto($_POST['cedula'] ?? '', 20);
    $values['nombre'] = limpiar_texto($_POST['nombre'] ?? '', 80);
    $values['apellido'] = limpiar_texto($_POST['apellido'] ?? '', 80);
    $values['correo'] = mb_strtolower(limpiar_texto($_POST['correo'] ?? '', 150));
    $values['telefono'] = limpiar_texto($_POST['telefono'] ?? '', 25);
    $values['pregunta'] = limpiar_texto($_POST['pregunta'] ?? '', 255);

    if ($dbError !== '') {
        $error = $dbError;
    } else {
        try {
            $userService = new UserService();
            $userService->registrarPublico($_POST);

            flash('success', 'Cuenta de Estudiante registrada exitosamente. Ya puede iniciar sesión.');
            redirect('login.php');
        } catch (InvalidArgumentException $validationError) {
            $error = $validationError->getMessage();
        } catch (Throwable $exception) {
            registrar_error($exception, 'registro');
            $error = 'No fue posible crear la cuenta. Intente nuevamente.';
        }
    }
}

if ($error !== '') {
    flash('danger', $error);
}

require __DIR__ . '/includes/auth_header.php';
?>

<form method="post" action="registro.php" class="auth-form js-submit-once" autocomplete="on">
    <?= csrf_field() ?>

    <div class="form-grid-auth">
        <div class="form-section-label">Datos personales</div>

        <div>
            <label class="form-label" for="cedula">Cédula <span class="required-mark">*</span></label>
            <input class="form-control" type="text" id="cedula" name="cedula" value="<?= e($values['cedula']) ?>"
                   placeholder="12345678" required pattern="[0-9]{6,9}" minlength="6" maxlength="9" inputmode="numeric">
        </div>

        <div>
            <label class="form-label" for="telefono">Teléfono <span class="required-mark">*</span></label>
            <input class="form-control" type="tel" id="telefono" name="telefono" value="<?= e($values['telefono']) ?>"
                   placeholder="04141234567" required pattern="^(0412|0414|0424|0416|0426)[0-9]{7}$" minlength="11" maxlength="11" inputmode="numeric">
        </div>

        <div>
            <label class="form-label" for="nombre">Nombre <span class="required-mark">*</span></label>
            <input class="form-control" type="text" id="nombre" name="nombre" value="<?= e($values['nombre']) ?>"
                   required minlength="2" maxlength="50" pattern="[A-Za-záéíóúÁÉÍÓÚñÑüÜ\s]{2,50}" autocomplete="given-name">
        </div>

        <div>
            <label class="form-label" for="apellido">Apellido <span class="required-mark">*</span></label>
            <input class="form-control" type="text" id="apellido" name="apellido" value="<?= e($values['apellido']) ?>"
                   required minlength="2" maxlength="50" pattern="[A-Za-záéíóúÁÉÍÓÚñÑüÜ\s]{2,50}" autocomplete="family-name">
        </div>

        <div>
            <label class="form-label" for="correo">Correo <span class="required-mark">*</span></label>
            <input class="form-control" type="email" id="correo" name="correo" value="<?= e($values['correo']) ?>"
                   required minlength="6" maxlength="100" autocomplete="email" placeholder="nombre@ubv.edu.ve">
        </div>

        <div>
            <label class="form-label" for="tipo_cuenta_readonly">Tipo de cuenta</label>
            <div class="input-with-icon">
                <i class="bi bi-mortarboard" aria-hidden="true"></i>
                <input class="form-control" type="text" id="tipo_cuenta_readonly" value="Estudiante" readonly>
            </div>
            <div class="form-text">El registro público crea cuentas de Estudiante. Las cuentas de Docente y Administrador las gestiona un Administrador.</div>
        </div>

        <div class="form-section-label">Credenciales</div>

        <div>
            <label class="form-label" for="clave">Contraseña <span class="required-mark">*</span></label>
            <div class="password-wrap">
                <input class="form-control" type="password" id="clave" name="clave" required minlength="6" maxlength="64"
                       autocomplete="new-password" placeholder="Mínimo 6 caracteres (letras y números)">
                <button class="password-toggle" type="button" data-toggle-password="clave" aria-label="Mostrar contraseña">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div>
            <label class="form-label" for="clave_confirmacion">Confirmar contraseña <span class="required-mark">*</span></label>
            <div class="password-wrap">
                <input class="form-control" type="password" id="clave_confirmacion" name="clave_confirmacion" required
                       minlength="6" maxlength="64" autocomplete="new-password">
                <button class="password-toggle" type="button" data-toggle-password="clave_confirmacion" aria-label="Mostrar contraseña">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="form-section-label">Seguridad de la cuenta</div>

        <div>
            <label class="form-label" for="pregunta">Pregunta de seguridad <span class="required-mark">*</span></label>
            <select class="form-select" id="pregunta" name="pregunta" required>
                <?php foreach (PREGUNTAS_SEGURIDAD as $question): ?>
                    <option value="<?= e($question) ?>"<?= selected_attr($values['pregunta'], $question) ?>>
                        <?= e($question) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="form-label" for="respuesta">Respuesta de seguridad <span class="required-mark">*</span></label>
            <input class="form-control" type="text" id="respuesta" name="respuesta" required minlength="3" maxlength="60"
                   pattern="[A-Za-z0-9áéíóúÁÉÍÓÚñÑüÜ\s]{3,60}" autocomplete="off" placeholder="Respuesta">
        </div>

        <div class="col-span-2 pt-1">
            <button class="btn btn-primary w-100" type="submit" data-loading-text="Creando cuenta…"<?= !$studentRoleReady ? ' disabled' : '' ?>>
                <i class="bi bi-person-check me-1" aria-hidden="true"></i>
                Registrar cuenta de estudiante
            </button>
        </div>
    </div>
</form>

<div class="auth-links centered">
    <a href="login.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver al inicio de sesión</a>
</div>

<?php require __DIR__ . '/includes/auth_footer.php'; ?>
