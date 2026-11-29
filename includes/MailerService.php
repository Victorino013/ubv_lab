<?php
declare(strict_types=1);

/**
 * MailerService - Envío real de correos electrónicos vía SMTP nativo
 * (STARTTLS / SSL / AUTH LOGIN) sin dependencias externas.
 */
final class MailerService
{
    private const DEFAULT_CONFIG_FILE = APP_ROOT . '/storage/smtp_config.json';

    /** @var (callable(array, string, string, string, string, string):void)|null */
    private static $transport = null;
    private static ?string $configFileOverride = null;

    /**
     * Seam de transporte: permite inyectar un adaptador alternativo (p. ej. en memoria para pruebas).
     * Pasar null restaura el adaptador SMTP nativo de producción.
     */
    public static function setTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /**
     * Seam de ruta de configuración: permite aislar pruebas sin tocar storage/smtp_config.json.
     */
    public static function setConfigPath(?string $path): void
    {
        self::$configFileOverride = $path;
    }

    /**
     * Indica si el entorno ejecuta con sistema de archivos inmutable (p. ej. Vercel),
     * donde SMTP se administra mediante variables de entorno (SMTP_*).
     */
    public static function isEnvManaged(): bool
    {
        return defined('APP_IS_SERVERLESS') && APP_IS_SERVERLESS && self::$configFileOverride === null;
    }

    private static function configFile(): string
    {
        return self::$configFileOverride ?? self::DEFAULT_CONFIG_FILE;
    }

    /**
     * Retorna la configuración SMTP efectiva (config/config.php + override de storage/smtp_config.json).
     */
    public static function getConfig(): array
    {
        $base = defined('MAIL_CONFIG') && is_array(MAIL_CONFIG) ? MAIL_CONFIG : [];
        $defaults = [
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => '',
            'password' => '',
            'from_email' => '',
            'from_name' => APP_NAME . ' · ' . APP_SUBTITLE,
            'timeout' => 12,
        ];

        $merged = array_merge($defaults, $base);
        $configFile = self::configFile();

        if (is_file($configFile)) {
            $raw = @file_get_contents($configFile);
            $stored = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($stored)) {
                foreach (['host', 'port', 'encryption', 'username', 'password', 'from_email', 'from_name', 'timeout'] as $key) {
                    if (array_key_exists($key, $stored) && $stored[$key] !== null) {
                        $merged[$key] = $stored[$key];
                    }
                }
            }
        }

        $merged['host'] = trim((string) $merged['host']);
        $merged['port'] = (int) $merged['port'];
        $merged['encryption'] = strtolower(trim((string) $merged['encryption']));
        if (!in_array($merged['encryption'], ['tls', 'ssl', 'none'], true)) {
            $merged['encryption'] = 'tls';
        }
        $merged['username'] = trim((string) $merged['username']);
        $merged['password'] = (string) $merged['password'];
        $merged['from_email'] = trim((string) $merged['from_email']);
        if ($merged['from_email'] === '' && email_valido($merged['username'])) {
            $merged['from_email'] = $merged['username'];
        }
        $merged['from_name'] = trim((string) $merged['from_name']) ?: (APP_NAME . ' · ' . APP_SUBTITLE);
        $merged['timeout'] = max(4, min(30, (int) ($merged['timeout'] ?: 12)));

        return $merged;
    }

    /**
     * Verifica si el servidor SMTP tiene los datos mínimos para enviar correos reales.
     */
    public static function isConfigured(): bool
    {
        $cfg = self::getConfig();

        if ($cfg['host'] === '' || $cfg['port'] <= 0 || !email_valido($cfg['from_email'])) {
            return false;
        }

        // Servidores reales (Gmail, Outlook, etc.) requieren credenciales; servidores locales sin cifrado pueden operar sin clave
        if ($cfg['encryption'] !== 'none' || !in_array(strtolower($cfg['host']), ['localhost', '127.0.0.1'], true)) {
            return $cfg['username'] !== '' && $cfg['password'] !== '';
        }

        return true;
    }

    /**
     * Guarda la configuración SMTP en storage/smtp_config.json (protegido por .htaccess).
     */
    public static function saveConfig(array $input): array
    {
        if (self::isEnvManaged()) {
            throw new RuntimeException(
                'En entorno Vercel el correo SMTP se administra desde Settings → Environment Variables (SMTP_HOST, SMTP_PORT, SMTP_ENCRYPTION, SMTP_USERNAME, SMTP_PASSWORD).'
            );
        }

        $current = self::getConfig();

        $host = trim((string) ($input['smtp_host'] ?? ''));
        $port = (int) ($input['smtp_port'] ?? 587);
        $encryption = strtolower(trim((string) ($input['smtp_encryption'] ?? 'tls')));
        $username = trim((string) ($input['smtp_username'] ?? ''));
        $passwordInput = (string) ($input['smtp_password'] ?? '');
        $fromEmail = trim((string) ($input['smtp_from_email'] ?? ''));
        $fromName = limpiar_texto($input['smtp_from_name'] ?? (APP_NAME . ' · ' . APP_SUBTITLE), 120);

        if ($host === '' || preg_match('/^[a-zA-Z0-9.\-]+$/', $host) !== 1) {
            throw new InvalidArgumentException('Indique un servidor SMTP válido (ej. smtp.gmail.com).');
        }

        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Indique un puerto SMTP válido (ej. 587 o 465).');
        }

        if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            throw new InvalidArgumentException('Seleccione un método de cifrado válido (TLS, SSL o Ninguno).');
        }

        $password = $passwordInput !== '' ? $passwordInput : (string) $current['password'];

        // Gmail entrega contraseñas de aplicación en grupos separados por espacios (ej. "abcd efgh ijkl mnop")
        if (str_contains(strtolower($host), 'gmail.com')) {
            $password = preg_replace('/\s+/', '', $password) ?? $password;
        }

        if ($fromEmail === '' && email_valido($username)) {
            $fromEmail = $username;
        }

        if ($fromEmail === '' || !email_valido($fromEmail)) {
            throw new InvalidArgumentException('Indique un correo remitente válido.');
        }

        if ($encryption !== 'none' && !in_array(strtolower($host), ['localhost', '127.0.0.1'], true)) {
            if ($username === '' || $password === '') {
                throw new InvalidArgumentException('Complete el usuario/correo SMTP y su contraseña o clave de aplicación.');
            }
        }

        $payload = [
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption,
            'username' => $username,
            'password' => $password,
            'from_email' => $fromEmail,
            'from_name' => $fromName !== '' ? $fromName : (APP_NAME . ' · ' . APP_SUBTITLE),
            'timeout' => 12,
        ];

        $configFile = self::configFile();
        $storageDir = dirname($configFile);
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }

        $written = @file_put_contents(
            $configFile,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );

        if ($written === false) {
            throw new RuntimeException('No se pudo guardar la configuración SMTP en el directorio storage.');
        }

        return self::getConfig();
    }

    /**
     * Envía un código real de recuperación de 6 dígitos al correo electrónico del usuario.
     */
    public static function sendRecoveryCode(
        string $toEmail,
        string $recipientName,
        string $code,
        int $ttlSeconds = RECOVERY_CODE_TTL
    ): void {
        $toEmail = trim($toEmail);
        if (!email_valido($toEmail)) {
            throw new InvalidArgumentException('La cuenta no tiene un correo electrónico válido configurado.');
        }

        $config = self::getConfig();
        if (!self::isConfigured()) {
            throw new RuntimeException(
                'El servidor de correo SMTP no está configurado todavía. Configure las credenciales SMTP en Configuración → Sesión y Sistema (como Administrador) o en config/config.php.'
            );
        }

        $ttlMinutes = max(1, (int) ceil($ttlSeconds / 60));
        $subject = APP_NAME . ' · Código de recuperación de acceso';
        $htmlBody = self::buildRecoveryHtml($recipientName, $code, $ttlMinutes);
        $textBody = self::buildRecoveryText($recipientName, $code, $ttlMinutes);

        self::dispatch($config, $toEmail, $recipientName, $subject, $htmlBody, $textBody);
    }

    /**
     * Envía un correo de prueba para verificar la conexión SMTP real desde el panel de Administración.
     */
    public static function sendTestEmail(string $toEmail, string $recipientName): void
    {
        $toEmail = trim($toEmail);
        if (!email_valido($toEmail)) {
            throw new InvalidArgumentException('Indique un correo destino válido para la prueba.');
        }

        $config = self::getConfig();
        if (!self::isConfigured()) {
            throw new RuntimeException('Primero guarde los datos del servidor SMTP (host, correo y contraseña de aplicación).');
        }

        $subject = APP_NAME . ' · Prueba de correo SMTP exitosa';
        $now = date('d/m/Y ') . hora_corta(date('H:i:s'));
        $safeName = htmlspecialchars($recipientName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeHost = htmlspecialchars($config['host'] . ':' . $config['port'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $htmlBody = <<<HTML
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"></head>
<body style="margin:0;padding:24px;background:#0b0b0f;font-family:Segoe UI,Arial,sans-serif;color:#e4e4e7;">
  <div style="max-width:520px;margin:0 auto;background:#121218;border:1px solid #27272a;border-radius:6px;overflow:hidden;">
    <div style="height:4px;background:#10b981;"></div>
    <div style="padding:24px 28px;">
      <h1 style="margin:0 0 12px;font-size:19px;color:#ffffff;">Conexión SMTP verificada</h1>
      <p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#d4d4d8;">
        Hola <strong>{$safeName}</strong>, el servidor SMTP (<code>{$safeHost}</code>) está operativo para enviar códigos de recuperación de contraseña.
      </p>
      <p style="margin:0;font-size:12px;color:#71717a;">Fecha de prueba: {$now} · UBV Lab</p>
    </div>
  </div>
</body>
</html>
HTML;

        $textBody = "Hola {$recipientName},\r\n\r\n"
            . "La conexión con el servidor SMTP ({$config['host']}:{$config['port']}) funciona correctamente.\r\n"
            . "El sistema ya puede enviar códigos de recuperación de contraseña por correo.\r\n\r\n"
            . "Fecha: {$now} · " . APP_NAME;

        self::dispatch($config, $toEmail, $recipientName, $subject, $htmlBody, $textBody);
    }

    private static function buildRecoveryHtml(string $recipientName, string $code, int $ttlMinutes): string
    {
        $safeName = htmlspecialchars($recipientName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeApp = htmlspecialchars(APP_NAME . ' · ' . APP_SUBTITLE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeInst = htmlspecialchars(APP_INSTITUTION, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"></head>
<body style="margin:0;padding:24px;background:#0b0b0f;font-family:Segoe UI,Arial,sans-serif;color:#e4e4e7;">
  <div style="max-width:520px;margin:0 auto;background:#121218;border:1px solid #27272a;border-radius:6px;overflow:hidden;">
    <div style="height:4px;background:#0d6efd;"></div>
    <div style="padding:24px 28px;">
      <p style="margin:0 0 4px;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#a1a1aa;">{$safeInst}</p>
      <h1 style="margin:0 0 16px;font-size:20px;color:#ffffff;">{$safeApp}</h1>
      <p style="margin:0 0 14px;font-size:14px;line-height:1.5;color:#d4d4d8;">
        Hola <strong>{$safeName}</strong>, recibimos una solicitud para restablecer la contraseña de tu cuenta.
      </p>
      <p style="margin:0 0 10px;font-size:13px;color:#a1a1aa;">Ingresa el siguiente código de verificación de 6 dígitos en la pantalla de recuperación:</p>
      <div style="margin:14px 0 18px;padding:16px;text-align:center;background:#09090d;border:1px solid #0d6efd;border-radius:6px;">
        <span style="font-family:Consolas,monospace;font-size:30px;font-weight:700;letter-spacing:8px;color:#ffffff;">{$safeCode}</span>
      </div>
      <p style="margin:0 0 10px;font-size:13px;color:#a1a1aa;">
        Este código expirará en <strong>{$ttlMinutes} minutos</strong> y es de un solo uso.
      </p>
      <p style="margin:18px 0 0;padding-top:14px;border-top:1px solid #27272a;font-size:12px;color:#71717a;">
        Si no solicitaste este cambio, puedes ignorar este correo de forma segura.
      </p>
    </div>
  </div>
</body>
</html>
HTML;
    }

    private static function buildRecoveryText(string $recipientName, string $code, int $ttlMinutes): string
    {
        return implode("\r\n", [
            APP_NAME . ' · ' . APP_SUBTITLE,
            APP_INSTITUTION,
            str_repeat('-', 44),
            "Hola {$recipientName},",
            '',
            'Recibimos una solicitud para restablecer la contraseña de tu cuenta.',
            "Tu código de verificación de 6 dígitos es: {$code}",
            '',
            "Este código vence en {$ttlMinutes} minutos.",
            'Si no realizaste esta solicitud, ignora este mensaje.',
        ]);
    }

    private static function dispatch(
        array $config,
        string $toEmail,
        string $recipientName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): void {
        if (self::$transport !== null) {
            (self::$transport)($config, $toEmail, $recipientName, $subject, $htmlBody, $textBody);
            return;
        }

        self::sendViaSmtp($config, $toEmail, $recipientName, $subject, $htmlBody, $textBody);
    }

    /**
     * Cliente SMTP RFC 5321/5322 con soporte STARTTLS (587), SSL (465) y AUTH LOGIN.
     */
    private static function sendViaSmtp(
        array $config,
        string $toEmail,
        string $recipientName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): void {
        $host = trim((string) ($config['host'] ?? ''));
        $port = (int) ($config['port'] ?? 587);
        $encryption = strtolower(trim((string) ($config['encryption'] ?? 'tls')));
        $username = trim((string) ($config['username'] ?? ''));
        $password = (string) ($config['password'] ?? '');
        $fromEmail = trim((string) ($config['from_email'] ?? $username));
        $fromName = trim((string) ($config['from_name'] ?? APP_NAME));
        $timeout = max(4, (int) ($config['timeout'] ?? 12));

        if (str_contains(strtolower($host), 'gmail.com')) {
            $password = preg_replace('/\s+/', '', $password) ?? $password;
        }

        if ($host === '' || $port <= 0 || !email_valido($fromEmail)) {
            throw new RuntimeException('Configuración SMTP incompleta.');
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $sslOptions = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'SNI_enabled' => true,
            'peer_name' => $host,
        ];
        $caFile = ini_get('openssl.cafile');
        if (is_string($caFile) && $caFile !== '' && is_file($caFile)) {
            $sslOptions['cafile'] = $caFile;
        }

        $context = stream_context_create(['ssl' => $sslOptions]);
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);

        if (!is_resource($socket)) {
            throw new RuntimeException("No fue posible conectar con el servidor SMTP ({$host}:{$port}). Verifique su conexión a internet y el puerto.");
        }

        stream_set_timeout($socket, $timeout);

        try {
            self::smtpExpect($socket, [220]);
            $ehloHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            self::smtpCommand($socket, "EHLO {$ehloHost}", [250]);

            if ($encryption === 'tls') {
                self::smtpCommand($socket, 'STARTTLS', [220]);
                $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
                if ($cryptoOk !== true) {
                    throw new RuntimeException('No fue posible establecer cifrado TLS con el servidor SMTP.');
                }
                self::smtpCommand($socket, "EHLO {$ehloHost}", [250]);
            }

            if ($username !== '') {
                self::smtpCommand($socket, 'AUTH LOGIN', [334]);
                self::smtpCommand($socket, base64_encode($username), [334]);
                try {
                    self::smtpCommand($socket, base64_encode($password), [235]);
                } catch (RuntimeException $authErr) {
                    throw new RuntimeException(
                        'Autenticación SMTP rechazada. Si usa Gmail, verifique que está usando una Contraseña de aplicación de 16 caracteres (no su contraseña normal).',
                        0,
                        $authErr
                    );
                }
            }

            self::smtpCommand($socket, "MAIL FROM:<{$fromEmail}>", [250]);
            self::smtpCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251]);
            self::smtpCommand($socket, 'DATA', [354]);

            $boundary = 'ubvlab_' . bin2hex(random_bytes(12));
            $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
            $messageId = '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>';

            $headers = [
                'Date: ' . date('r'),
                'Message-ID: ' . $messageId,
                'From: ' . self::encodeHeader($fromName) . " <{$fromEmail}>",
                'To: ' . self::encodeHeader($recipientName) . " <{$toEmail}>",
                'Subject: ' . self::encodeHeader($subject),
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];

            $payload = implode("\r\n", $headers) . "\r\n\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($textBody)) . "\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($htmlBody)) . "\r\n"
                . "--{$boundary}--\r\n";

            // Dot-stuffing RFC 5321
            $payload = preg_replace('/^\./m', '..', $payload) ?? $payload;

            fwrite($socket, $payload . "\r\n.\r\n");
            self::smtpExpect($socket, [250]);
            self::smtpCommand($socket, 'QUIT', [221, 250]);
        } finally {
            fclose($socket);
        }
    }

    private static function smtpCommand($socket, string $command, array $expectedCodes): string
    {
        fwrite($socket, $command . "\r\n");

        return self::smtpExpect($socket, $expectedCodes);
    }

    private static function smtpExpect($socket, array $expectedCodes): string
    {
        $response = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }

        if ($response === '') {
            throw new RuntimeException('El servidor SMTP cerró la conexión sin responder.');
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException('El servidor SMTP rechazó la operación (código ' . $code . ').');
        }

        return $response;
    }

    private static function encodeHeader(string $value): string
    {
        $clean = str_replace(["\r", "\n"], '', trim($value));

        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    }
}
