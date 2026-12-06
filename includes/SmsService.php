<?php
declare(strict_types=1);

/**
 * SmsService - Envío de códigos OTP de recuperación a números telefónicos.
 *
 * Arquitectura híbrida sin dependencias externas:
 *  - twilio  : Envío real de SMS vía Twilio REST API (HTTPS + Basic Auth).
 *  - webhook : Pasarela HTTP JSON genérica (TextBelt, CallMeBot, Infobip, n8n, gateway propio).
 *  - demo    : Modo demostración académico integrado (genera OTP real en backend y retorna
 *              el mensaje simulado para pruebas sin cuenta de pago).
 */
final class SmsService
{
    private const SETTING_KEY = 'sms_config_json';
    private const VALID_PROVIDERS = ['demo', 'twilio', 'webhook'];

    /** @var (callable(array, string, string, string):void)|null */
    private static $transport = null;
    private static ?array $configOverride = null;

    /**
     * Seam de transporte para pruebas automatizadas (inyectar callable; null restaura envío real).
     */
    public static function setTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /**
     * Seam de configuración en memoria para pruebas aisladas sin escribir en BD.
     */
    public static function setConfigOverride(?array $config): void
    {
        self::$configOverride = $config;
    }

    /**
     * Indica si las credenciales SMS provienen explícitamente de variables de entorno (Vercel).
     */
    public static function isEnvManaged(): bool
    {
        if (self::$configOverride !== null) {
            return false;
        }

        return app_env(['SMS_PROVIDER', 'TWILIO_ACCOUNT_SID', 'SMS_WEBHOOK_URL']) !== '';
    }

    /**
     * Retorna la configuración SMS efectiva (config/config.php + _app_settings, con prioridad ENV en Vercel).
     */
    public static function getConfig(): array
    {
        $defaults = [
            'provider' => 'demo',
            'twilio_sid' => '',
            'twilio_token' => '',
            'twilio_from' => '',
            'webhook_url' => '',
            'webhook_token' => '',
            'country_code' => '+58',
            'timeout' => 12,
        ];

        $base = defined('SMS_CONFIG') && is_array(SMS_CONFIG) ? SMS_CONFIG : [];
        $merged = array_merge($defaults, $base);

        if (self::$configOverride !== null) {
            $merged = array_merge($merged, self::$configOverride);
        } elseif (!self::isEnvManaged()) {
            $raw = AppSettings::get(self::SETTING_KEY);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach (array_keys($defaults) as $key) {
                        if (array_key_exists($key, $decoded) && $decoded[$key] !== null) {
                            $merged[$key] = $decoded[$key];
                        }
                    }
                }
            }
        }

        $provider = strtolower(trim((string) $merged['provider']));
        if (!in_array($provider, self::VALID_PROVIDERS, true)) {
            $provider = 'demo';
        }

        $country = trim((string) $merged['country_code']);
        if (preg_match('/^\+[0-9]{1,4}$/', $country) !== 1) {
            $country = '+58';
        }

        return [
            'provider' => $provider,
            'twilio_sid' => trim((string) $merged['twilio_sid']),
            'twilio_token' => trim((string) $merged['twilio_token']),
            'twilio_from' => trim((string) $merged['twilio_from']),
            'webhook_url' => trim((string) $merged['webhook_url']),
            'webhook_token' => trim((string) $merged['webhook_token']),
            'country_code' => $country,
            'timeout' => max(4, min(30, (int) ($merged['timeout'] ?: 12))),
        ];
    }

    /**
     * Retorna el proveedor activo efectivo ('twilio', 'webhook' o 'demo').
     * Si el proveedor configurado no tiene credenciales completas, cae de forma segura a 'demo'.
     */
    public static function activeMode(): string
    {
        $cfg = self::getConfig();

        if ($cfg['provider'] === 'twilio' && self::isTwilioReady($cfg)) {
            return 'twilio';
        }

        if ($cfg['provider'] === 'webhook' && self::isWebhookReady($cfg)) {
            return 'webhook';
        }

        return 'demo';
    }

    public static function isLiveGateway(): bool
    {
        return self::activeMode() !== 'demo';
    }

    public static function providerLabel(?string $mode = null): string
    {
        return match ($mode ?? self::activeMode()) {
            'twilio' => 'Twilio SMS (Real)',
            'webhook' => 'Pasarela Webhook (Real)',
            default => 'Modo Demostración',
        };
    }

    /**
     * Guarda la configuración SMS en `_app_settings` (funciona tanto en XAMPP como en Vercel).
     */
    public static function saveConfig(array $input): array
    {
        if (self::isEnvManaged()) {
            throw new RuntimeException(
                'La pasarela SMS está administrada mediante variables de entorno (SMS_PROVIDER, TWILIO_*, SMS_WEBHOOK_*). Edítalas en Vercel → Settings → Environment Variables.'
            );
        }

        $current = self::getConfig();

        $provider = strtolower(trim((string) ($input['sms_provider'] ?? 'demo')));
        if (!in_array($provider, self::VALID_PROVIDERS, true)) {
            throw new InvalidArgumentException('Seleccione un proveedor SMS válido (Demostración, Twilio o Webhook).');
        }

        $country = trim((string) ($input['sms_country_code'] ?? $current['country_code'] ?? '+58'));
        if (preg_match('/^\+[0-9]{1,4}$/', $country) !== 1) {
            throw new InvalidArgumentException('El código de país debe tener formato internacional (ej. +58).');
        }

        $twilioSid = trim((string) ($input['twilio_sid'] ?? ''));
        $twilioTokenInput = trim((string) ($input['twilio_token'] ?? ''));
        $twilioToken = $twilioTokenInput !== '' ? $twilioTokenInput : (string) $current['twilio_token'];
        $twilioFrom = trim((string) ($input['twilio_from'] ?? ''));

        $webhookUrl = trim((string) ($input['sms_webhook_url'] ?? ''));
        $webhookTokenInput = trim((string) ($input['sms_webhook_token'] ?? ''));
        $webhookToken = $webhookTokenInput !== '' ? $webhookTokenInput : (string) $current['webhook_token'];

        if ($provider === 'twilio') {
            if ($twilioSid === '' || !preg_match('/^AC[a-fA-F0-9]{32}$/', $twilioSid)) {
                throw new InvalidArgumentException('Ingrese un Twilio Account SID válido (inicia con AC y tiene 34 caracteres).');
            }
            if ($twilioToken === '') {
                throw new InvalidArgumentException('Ingrese el Twilio Auth Token.');
            }
            if ($twilioFrom === '' || preg_match('/^\+[0-9]{7,15}$/', $twilioFrom) !== 1) {
                throw new InvalidArgumentException('Ingrese el número remitente Twilio en formato E.164 (ej. +15017122661).');
            }
        }

        if ($provider === 'webhook') {
            if ($webhookUrl === '' || filter_var($webhookUrl, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('Ingrese una URL válida para la pasarela SMS Webhook.');
            }
            $scheme = strtolower((string) parse_url($webhookUrl, PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true)) {
                throw new InvalidArgumentException('La URL del Webhook debe comenzar con https:// o http://.');
            }
        }

        $payload = [
            'provider' => $provider,
            'twilio_sid' => $twilioSid,
            'twilio_token' => $twilioToken,
            'twilio_from' => $twilioFrom,
            'webhook_url' => $webhookUrl,
            'webhook_token' => $webhookToken,
            'country_code' => $country,
            'timeout' => 12,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('No se pudo serializar la configuración SMS.');
        }

        if (self::$configOverride !== null) {
            self::$configOverride = $payload;
        } else {
            AppSettings::set(self::SETTING_KEY, $json);
        }

        return self::getConfig();
    }

    /**
     * Convierte un teléfono venezolano local (04141234567) a formato internacional E.164 (+584141234567).
     */
    public static function toE164(string $phone, ?string $countryCode = null): string
    {
        $clean = preg_replace('/[\s\-().]+/', '', trim($phone)) ?? trim($phone);
        if (str_starts_with($clean, '+') && preg_match('/^\+[0-9]{10,15}$/', $clean) === 1) {
            return $clean;
        }

        $digits = preg_replace('/[^0-9]/', '', $clean) ?? '';
        $prefix = $countryCode ?? self::getConfig()['country_code'];
        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            return $prefix . substr($digits, 1);
        }

        if (strlen($digits) >= 10 && strlen($digits) <= 15) {
            return '+' . $digits;
        }

        throw new InvalidArgumentException('El número telefónico no tiene un formato válido para envío SMS.');
    }

    /**
     * Envía un código OTP de 6 dígitos al número telefónico del usuario.
     * Retorna metadata del despacho (incluyendo `demo_code` únicamente en modo demostración).
     */
    public static function sendRecoveryCode(
        string $phone,
        string $recipientName,
        string $code,
        int $ttlSeconds = RECOVERY_CODE_TTL
    ): array {
        $localPhone = trim($phone);
        if (!telefono_valido($localPhone)) {
            throw new InvalidArgumentException('La cuenta no tiene un número telefónico móvil válido registrado.');
        }

        $cfg = self::getConfig();
        $mode = self::activeMode();
        $e164 = self::toE164($localPhone, $cfg['country_code']);
        $ttlMinutes = max(1, (int) ceil($ttlSeconds / 60));

        $message = sprintf(
            '%s: Hola %s, tu código de recuperación es %s. Vence en %d min. No lo compartas.',
            APP_NAME,
            $recipientName !== '' ? $recipientName : 'usuario',
            $code,
            $ttlMinutes
        );

        if (self::$transport !== null) {
            (self::$transport)($cfg, $e164, $code, $message);
            return [
                'mode' => $mode,
                'provider_label' => self::providerLabel($mode),
                'e164' => $e164,
                'masked_phone' => mask_phone($localPhone),
                'demo_code' => $mode === 'demo' ? $code : null,
                'message' => $message,
            ];
        }

        if ($mode === 'twilio') {
            self::sendViaTwilio($cfg, $e164, $message);
        } elseif ($mode === 'webhook') {
            self::sendViaWebhook($cfg, $e164, $localPhone, $code, $message);
        }

        return [
            'mode' => $mode,
            'provider_label' => self::providerLabel($mode),
            'e164' => $e164,
            'masked_phone' => mask_phone($localPhone),
            'demo_code' => $mode === 'demo' ? $code : null,
            'message' => $message,
        ];
    }

    /**
     * Envía un SMS de prueba desde el panel de Administración para verificar la pasarela configurada.
     */
    public static function sendTestSms(string $phone, string $recipientName): array
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        return self::sendRecoveryCode($phone, $recipientName, $code, RECOVERY_CODE_TTL);
    }

    private static function isTwilioReady(array $cfg): bool
    {
        return $cfg['twilio_sid'] !== ''
            && $cfg['twilio_token'] !== ''
            && $cfg['twilio_from'] !== '';
    }

    private static function isWebhookReady(array $cfg): bool
    {
        return $cfg['webhook_url'] !== '' && filter_var($cfg['webhook_url'], FILTER_VALIDATE_URL) !== false;
    }

    private static function sendViaTwilio(array $cfg, string $toE164, string $body): void
    {
        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($cfg['twilio_sid']) . '/Messages.json';
        $formBody = http_build_query([
            'To' => $toE164,
            'From' => $cfg['twilio_from'],
            'Body' => $body,
        ]);

        $auth = base64_encode($cfg['twilio_sid'] . ':' . $cfg['twilio_token']);
        [$status, $response] = self::httpPost(
            $url,
            $formBody,
            [
                'Authorization: Basic ' . $auth,
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],
            $cfg['timeout']
        );

        if ($status < 200 || $status >= 300) {
            $decoded = json_decode($response, true);
            $detail = is_array($decoded) && !empty($decoded['message'])
                ? (string) $decoded['message']
                : ('HTTP ' . $status);
            throw new RuntimeException('Twilio rechazó el envío del SMS: ' . $detail);
        }
    }

    private static function sendViaWebhook(array $cfg, string $toE164, string $localPhone, string $code, string $message): void
    {
        $payload = json_encode([
            'app' => APP_NAME,
            'to' => $toE164,
            'local_phone' => $localPhone,
            'code' => $code,
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($payload)) {
            throw new RuntimeException('No se pudo preparar la carga del SMS.');
        }

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
        ];
        if ($cfg['webhook_token'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cfg['webhook_token'];
        }

        [$status, $response] = self::httpPost($cfg['webhook_url'], $payload, $headers, $cfg['timeout']);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('La pasarela SMS Webhook devolvió un error (HTTP ' . $status . ').');
        }
    }

    /**
     * Cliente HTTP POST sin dependencias externas (usa cURL si existe o stream HTTPS nativo).
     *
     * @return array{0:int, 1:string}
     */
    private static function httpPost(string $url, string $body, array $headers, int $timeout): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('No se pudo inicializar el cliente HTTP para SMS.');
            }

            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            $response = curl_exec($ch);
            $errno = curl_errno($ch);
            $errstr = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno !== 0 || $response === false) {
                throw new RuntimeException('Error de conexión con la pasarela SMS: ' . $errstr);
            }

            return [$status, (string) $response];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new RuntimeException('No fue posible conectar con el servicio externo de SMS.');
        }

        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $headerLine) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $headerLine, $m) === 1) {
                    $status = (int) $m[1];
                }
            }
        }

        return [$status, $response];
    }
}
