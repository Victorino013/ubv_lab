<?php
declare(strict_types=1);

require_once __DIR__ . '/MailerService.php';

/**
 * AuthService - Módulo profundo para autenticación, ciclo de vida de sesión
 * y flujo completo de recuperación de acceso (pregunta secreta y código OTP).
 */
final class AuthService
{
    private const MAX_LOGIN_ATTEMPTS = 3;

    /**
     * Autentica un usuario por cédula o correo, gestiona bloqueo por intentos
     * fallidos en ambos motores e inicia su sesión de forma segura.
     */
    public static function authenticate(string $rawIdentifier, string $password): array
    {
        $identifier = normalizar_identificador($rawIdentifier);

        if ($identifier === '' || $password === '') {
            throw new InvalidArgumentException('Complete la cédula o correo y la contraseña.');
        }
        if (mb_strlen($identifier) < 6 || mb_strlen($identifier) > 100) {
            throw new InvalidArgumentException('El identificador debe contener entre 6 y 100 caracteres.');
        }
        if (mb_strlen($password) < 6 || mb_strlen($password) > 64) {
            throw new InvalidArgumentException('La contraseña debe contener entre 6 y 64 caracteres.');
        }

        $user = Database::fetchOne(
            "SELECT
                u.id_usuario,
                u.cedula,
                u.nombre,
                u.apellido,
                u.correo,
                u.telefono,
                u.clave_hash,
                u.id_rol,
                u.intentos_fallidos,
                u.bloqueado,
                r.nombre_rol,
                COALESCE(c.color_tema, ?) AS color_tema,
                COALESCE(c.densidad_ui, 'comoda') AS densidad_ui,
                COALESCE(c.formato_hora, '12h') AS formato_hora,
                COALESCE(c.inactividad_segundos, ?) AS inactividad_segundos
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             LEFT JOIN configuracion_usuario c ON c.id_usuario = u.id_usuario
             WHERE u.cedula = ? OR LOWER(u.correo) = LOWER(?)
             LIMIT 1",
            [DEFAULT_THEME_COLOR, INACTIVITY_SECONDS, $identifier, $identifier]
        );

        if (!$user) {
            throw new InvalidArgumentException('Credenciales inválidas. Verifique sus datos.');
        }

        if (valor_bool($user['bloqueado'])) {
            throw new InvalidArgumentException('Cuenta bloqueada por seguridad. Recupere su clave para continuar.');
        }

        if (!password_verify($password, (string) $user['clave_hash'])) {
            $attempts = (int) $user['intentos_fallidos'] + 1;
            $blocked = $attempts >= self::MAX_LOGIN_ATTEMPTS;

            Database::executeDual(
                'UPDATE usuarios SET intentos_fallidos = ?, bloqueado = ? WHERE id_usuario = ?',
                [$attempts, $blocked, (int) $user['id_usuario']]
            );

            if ($blocked) {
                throw new InvalidArgumentException('Cuenta bloqueada tras 3 intentos fallidos. Utilice la opción de recuperar clave.');
            }

            $remaining = self::MAX_LOGIN_ATTEMPTS - $attempts;
            throw new InvalidArgumentException('Contraseña incorrecta. Intentos restantes: ' . $remaining . '.');
        }

        if ((int) $user['intentos_fallidos'] !== 0 || valor_bool($user['bloqueado'])) {
            Database::executeDual(
                'UPDATE usuarios SET intentos_fallidos = 0, bloqueado = FALSE WHERE id_usuario = ?',
                [(int) $user['id_usuario']]
            );
        }

        self::regenerateSession();
        $hydrated = self::hydrateSession($user);

        if (!RolePolicy::can('sistema.infraestructura', $hydrated)) {
            Database::seleccionarEngine(LECTURA_PREDETERMINADA);
        } elseif (!isset($_SESSION['motor_lectura'])) {
            Database::seleccionarEngine(LECTURA_PREDETERMINADA);
        }

        return $hydrated;
    }

    /**
     * Revalida contra la base de datos la cuenta activa y sincroniza toda la sesión.
     * Retorna null si la cuenta ya no existe o fue bloqueada.
     */
    public static function refreshSession(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $account = Database::fetchOne(
            "SELECT
                u.id_usuario,
                u.cedula,
                u.nombre,
                u.apellido,
                u.correo,
                u.telefono,
                u.id_rol,
                u.bloqueado,
                r.nombre_rol,
                COALESCE(c.color_tema, ?) AS color_tema,
                COALESCE(c.densidad_ui, 'comoda') AS densidad_ui,
                COALESCE(c.formato_hora, '12h') AS formato_hora,
                COALESCE(c.inactividad_segundos, ?) AS inactividad_segundos
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             LEFT JOIN configuracion_usuario c ON c.id_usuario = u.id_usuario
             WHERE u.id_usuario = ?
             LIMIT 1",
            [DEFAULT_THEME_COLOR, INACTIVITY_SECONDS, $userId]
        );

        if (!$account || valor_bool($account['bloqueado'])) {
            return null;
        }

        $hydrated = self::hydrateSession($account);

        if (!RolePolicy::can('sistema.infraestructura', $hydrated)) {
            Database::seleccionarEngine(LECTURA_PREDETERMINADA);
        }

        return $hydrated;
    }

    /**
     * Regenera el identificador de sesión PHP, rota CSRF y actualiza metadatos de seguridad.
     */
    public static function regenerateSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        rotate_csrf();
        $_SESSION['ua_hash'] = self::userAgentHash();
        $_SESSION['last_activity'] = time();
    }

    /**
     * Destruye por completo la sesión actual y caduca la cookie de sesión.
     */
    public static function destroySession(bool $restart = false): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => es_peticion_https(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        if ($restart && session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function userAgentHash(): string
    {
        return hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? 'desconocido');
    }

    /* ============================================================
       RECUPERACIÓN DE ACCESO (PREGUNTA SECRETA + CÓDIGO OTP SMTP)
       ============================================================ */

    public static function iniciarRecuperacion(string $rawIdentifier): array
    {
        $identifier = normalizar_identificador($rawIdentifier);

        if (mb_strlen($identifier) < 6 || mb_strlen($identifier) > 100) {
            throw new InvalidArgumentException('Ingrese una cédula o correo válido (entre 6 y 100 caracteres).');
        }

        $account = self::findRecoveryAccount($identifier);
        if (!$account) {
            throw new InvalidArgumentException('No se encontró una cuenta con esa cédula o correo.');
        }

        $hasQuestion = !empty($account['pregunta']);
        $hasEmail = email_valido((string) ($account['correo'] ?? ''));

        if (!$hasQuestion && !$hasEmail) {
            throw new InvalidArgumentException('Esta cuenta no tiene pregunta de seguridad ni correo válido configurado. Contacte al administrador.');
        }

        $flow = [
            'id_usuario' => (int) $account['id_usuario'],
            'cedula' => (string) $account['cedula'],
            'metodo' => $hasQuestion ? 'pregunta' : 'codigo',
            'verificado' => false,
            'intentos' => 0,
            'codigo_hash' => null,
            'codigo_expira' => 0,
            'codigo_enviado_en' => 0,
        ];

        $_SESSION['recuperacion'] = $flow;

        return $flow;
    }

    public static function cambiarMetodoRecuperacion(string $targetMethod): void
    {
        $flow = self::currentRecoveryFlow();
        if (!$flow || !empty($flow['verificado'])) {
            return;
        }

        if (!in_array($targetMethod, ['pregunta', 'codigo'], true)) {
            $targetMethod = 'pregunta';
        }

        $account = self::findRecoveryAccount((string) $flow['cedula']);
        if (!$account) {
            self::reiniciarRecuperacion();
            return;
        }

        if ($targetMethod === 'pregunta' && empty($account['pregunta'])) {
            throw new InvalidArgumentException('Esta cuenta no tiene pregunta de seguridad configurada. Utilice el código por correo.');
        }

        if ($targetMethod === 'codigo' && !email_valido((string) ($account['correo'] ?? ''))) {
            throw new InvalidArgumentException('Esta cuenta no tiene un correo electrónico válido para enviar códigos.');
        }

        $_SESSION['recuperacion']['metodo'] = $targetMethod;
    }

    /**
     * Genera y envía un código OTP de 6 dígitos al correo de la cuenta en recuperación.
     * Retorna el correo enmascarado del destinatario.
     */
    public static function enviarCodigoRecuperacion(): string
    {
        $flow = self::currentRecoveryFlow();
        if (!$flow || !empty($flow['verificado'])) {
            throw new InvalidArgumentException('Inicie nuevamente la recuperación de acceso.');
        }

        $account = self::findRecoveryAccount((string) $flow['cedula']);
        if (!$account || !email_valido((string) ($account['correo'] ?? ''))) {
            throw new InvalidArgumentException('La cuenta no tiene un correo electrónico válido registrado.');
        }

        $now = time();
        $lastSent = (int) ($flow['codigo_enviado_en'] ?? 0);
        $elapsed = $now - $lastSent;
        if ($lastSent > 0 && $elapsed < RECOVERY_RESEND_COOLDOWN) {
            $wait = RECOVERY_RESEND_COOLDOWN - $elapsed;
            throw new InvalidArgumentException("Espere {$wait} segundos antes de solicitar un nuevo código.");
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $fullName = trim((string) $account['nombre'] . ' ' . (string) $account['apellido']);

        MailerService::sendRecoveryCode(
            (string) $account['correo'],
            $fullName,
            $code,
            RECOVERY_CODE_TTL
        );

        $_SESSION['recuperacion']['metodo'] = 'codigo';
        $_SESSION['recuperacion']['codigo_hash'] = password_hash($code, PASSWORD_BCRYPT);
        $_SESSION['recuperacion']['codigo_expira'] = $now + RECOVERY_CODE_TTL;
        $_SESSION['recuperacion']['codigo_enviado_en'] = $now;

        return mask_email((string) $account['correo']);
    }

    /**
     * Verifica el código OTP de 6 dígitos ingresado por el usuario.
     */
    public static function verificarCodigoRecuperacion(string $submittedCode): void
    {
        $flow = self::currentRecoveryFlow();
        if (!$flow) {
            throw new InvalidArgumentException('Inicie nuevamente la recuperación de acceso.');
        }

        if ((int) ($flow['intentos'] ?? 0) >= RECOVERY_MAX_ATTEMPTS) {
            self::reiniciarRecuperacion();
            throw new RuntimeException('Demasiados intentos fallidos. Inicie el proceso nuevamente.');
        }

        $codeHash = (string) ($flow['codigo_hash'] ?? '');
        $expiresAt = (int) ($flow['codigo_expira'] ?? 0);

        if ($codeHash === '' || $expiresAt <= 0) {
            throw new InvalidArgumentException('Primero solicite el envío del código de verificación a su correo.');
        }

        if (time() > $expiresAt) {
            $_SESSION['recuperacion']['codigo_hash'] = null;
            $_SESSION['recuperacion']['codigo_expira'] = 0;
            throw new InvalidArgumentException('El código de verificación ha expirado. Solicite uno nuevo.');
        }

        $submittedCode = trim($submittedCode);
        if (!codigo_verificacion_valido($submittedCode)) {
            throw new InvalidArgumentException('Ingrese un código válido de exactamente 6 dígitos numéricos.');
        }

        if (password_verify($submittedCode, $codeHash)) {
            $_SESSION['recuperacion']['verificado'] = true;
            $_SESSION['recuperacion']['codigo_hash'] = null;
            return;
        }

        self::registerFailedRecoveryAttempt('Código de verificación incorrecto.');
    }

    /**
     * Verifica la respuesta a la pregunta de seguridad de la cuenta en recuperación.
     */
    public static function verificarPreguntaRecuperacion(string $answer): void
    {
        $flow = self::currentRecoveryFlow();
        if (!$flow) {
            throw new InvalidArgumentException('Inicie nuevamente la recuperación de acceso.');
        }

        if ((int) ($flow['intentos'] ?? 0) >= RECOVERY_MAX_ATTEMPTS) {
            self::reiniciarRecuperacion();
            throw new RuntimeException('Demasiados intentos fallidos. Inicie el proceso nuevamente.');
        }

        $answer = trim($answer);
        if (!respuesta_seguridad_valida($answer)) {
            throw new InvalidArgumentException('La respuesta de seguridad debe tener entre 3 y 60 caracteres (solo letras, números y espacios).');
        }

        $question = Database::fetchOne(
            'SELECT p.respuesta_hash
             FROM preguntas_seguridad p
             INNER JOIN usuarios u ON u.id_usuario = p.id_usuario
             WHERE u.id_usuario = ?
             LIMIT 1',
            [(int) $flow['id_usuario']]
        );

        if (!$question || empty($question['respuesta_hash'])) {
            throw new InvalidArgumentException('La cuenta no tiene pregunta de seguridad configurada.');
        }

        if (password_verify(normalizar_respuesta($answer), (string) $question['respuesta_hash'])) {
            $_SESSION['recuperacion']['verificado'] = true;
            $_SESSION['recuperacion']['codigo_hash'] = null;
            return;
        }

        self::registerFailedRecoveryAttempt('Respuesta de seguridad incorrecta.');
    }

    /**
     * Restablece la contraseña y desbloquea la cuenta tras verificar identidad.
     */
    public static function restablecerClaveRecuperacion(string $password, string $confirmation): void
    {
        $flow = self::currentRecoveryFlow();
        if (!$flow || empty($flow['verificado'])) {
            throw new InvalidArgumentException('La identidad aún no está verificada.');
        }

        $account = self::findRecoveryAccount((string) $flow['cedula']);
        if (!$account) {
            self::reiniciarRecuperacion();
            throw new InvalidArgumentException('La cuenta ya no está disponible.');
        }

        if (!password_valida($password)) {
            throw new InvalidArgumentException('La nueva contraseña debe tener entre 6 y 64 caracteres e incluir al menos una letra y un número.');
        }

        if ($password !== $confirmation) {
            throw new InvalidArgumentException('Las contraseñas no coinciden.');
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        Database::executeDual(
            'UPDATE usuarios SET clave_hash = ?, intentos_fallidos = 0, bloqueado = FALSE WHERE id_usuario = ?',
            [$passwordHash, (int) $account['id_usuario']]
        );

        self::reiniciarRecuperacion();
        rotate_csrf();
    }

    public static function reiniciarRecuperacion(): void
    {
        unset($_SESSION['recuperacion']);
    }

    /**
     * Construye el estado de vista para recuperar.php sin filtrar consultas SQL a la vista.
     */
    public static function estadoRecuperacion(): array
    {
        $flow = self::currentRecoveryFlow();
        $account = null;

        if ($flow) {
            $account = self::findRecoveryAccount((string) $flow['cedula']);
            if (!$account) {
                self::reiniciarRecuperacion();
                $flow = null;
            }
        }

        $step = 1;
        if ($flow) {
            $step = !empty($flow['verificado']) ? 3 : 2;
        }

        $hasQuestion = $account !== null && !empty($account['pregunta']);
        $hasEmail = $account !== null && email_valido((string) ($account['correo'] ?? ''));
        $activeMethod = (string) ($flow['metodo'] ?? ($hasQuestion ? 'pregunta' : 'codigo'));

        if ($activeMethod === 'pregunta' && !$hasQuestion && $hasEmail) {
            $activeMethod = 'codigo';
        } elseif ($activeMethod === 'codigo' && !$hasEmail && $hasQuestion) {
            $activeMethod = 'pregunta';
        }

        $nowTs = time();
        $codeExpiresIn = max(0, (int) ($flow['codigo_expira'] ?? 0) - $nowTs);
        $codeActive = !empty($flow['codigo_hash']) && $codeExpiresIn > 0;
        $sentAt = (int) ($flow['codigo_enviado_en'] ?? 0);
        $resendWait = $sentAt > 0 ? max(0, RECOVERY_RESEND_COOLDOWN - ($nowTs - $sentAt)) : 0;

        return [
            'flow' => $flow,
            'account' => $account,
            'step' => $step,
            'has_question' => $hasQuestion,
            'has_email' => $hasEmail,
            'active_method' => $activeMethod,
            'code_expires_in' => $codeExpiresIn,
            'code_active' => $codeActive,
            'resend_wait' => $resendWait,
            'smtp_ready' => MailerService::isConfigured(),
            'masked_email' => $hasEmail ? mask_email((string) $account['correo']) : '',
        ];
    }

    private static function hydrateSession(array $account): array
    {
        $color = color_valido($account['color_tema'] ?? null)
            ? strtolower((string) $account['color_tema'])
            : DEFAULT_THEME_COLOR;
        $densidad = in_array($account['densidad_ui'] ?? '', ['comoda', 'compacta'], true)
            ? (string) $account['densidad_ui']
            : 'comoda';
        $formatoHora = in_array($account['formato_hora'] ?? '', ['12h', '24h'], true)
            ? (string) $account['formato_hora']
            : '12h';
        $storedInact = (int) ($account['inactividad_segundos'] ?? INACTIVITY_SECONDS);
        $inactividad = array_key_exists($storedInact, OPCIONES_INACTIVIDAD)
            ? $storedInact
            : INACTIVITY_SECONDS;

        $hydrated = [
            'id' => (int) ($account['id_usuario'] ?? $account['id'] ?? 0),
            'cedula' => (string) ($account['cedula'] ?? ''),
            'nombre' => (string) ($account['nombre'] ?? ''),
            'apellido' => (string) ($account['apellido'] ?? ''),
            'correo' => (string) ($account['correo'] ?? ''),
            'telefono' => (string) ($account['telefono'] ?? ''),
            'id_rol' => (int) ($account['id_rol'] ?? 0),
            'nombre_rol' => (string) ($account['nombre_rol'] ?? ''),
            'rol' => (string) ($account['nombre_rol'] ?? ''),
            'color_tema' => $color,
            'densidad_ui' => $densidad,
            'formato_hora' => $formatoHora,
            'inactividad_segundos' => $inactividad,
        ];

        $_SESSION['usuario'] = $hydrated;
        $_SESSION['id_rol'] = $hydrated['id_rol'];
        $_SESSION['nombre_rol'] = $hydrated['nombre_rol'];

        return $hydrated;
    }

    private static function currentRecoveryFlow(): ?array
    {
        $flow = $_SESSION['recuperacion'] ?? null;

        return is_array($flow) ? $flow : null;
    }

    private static function findRecoveryAccount(string $identifier): ?array
    {
        return Database::fetchOne(
            'SELECT
                u.id_usuario,
                u.cedula,
                u.nombre,
                u.apellido,
                u.correo,
                u.telefono,
                p.pregunta
             FROM usuarios u
             LEFT JOIN preguntas_seguridad p ON p.id_usuario = u.id_usuario
             WHERE u.cedula = ? OR LOWER(u.correo) = LOWER(?)
             LIMIT 1',
            [$identifier, $identifier]
        );
    }

    private static function registerFailedRecoveryAttempt(string $baseMessage): never
    {
        $attempts = (int) ($_SESSION['recuperacion']['intentos'] ?? 0) + 1;
        $_SESSION['recuperacion']['intentos'] = $attempts;
        $remaining = RECOVERY_MAX_ATTEMPTS - $attempts;

        if ($remaining <= 0) {
            self::reiniciarRecuperacion();
            throw new RuntimeException('Demasiados intentos fallidos. Inicie la recuperación nuevamente.');
        }

        throw new InvalidArgumentException($baseMessage . ' Intentos restantes: ' . $remaining . '.');
    }
}
