<?php
declare(strict_types=1);

/**
 * SmsService - Envío real de códigos OTP de recuperación mediante Twilio
 * (WhatsApp Sandbox o SMS en la nube), sin dependencias externas.
 */
final class SmsService
{
    private const SETTING_KEY = 'sms_config_json';
    private const TWILIO_SANDBOX_NUMBER = '+14155238886';

    /** @var (callable(array, string, string, string):void)|null */
    private static $transport = null;
    private static ?array $configOverride = null;

    public static function setTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    public static function setConfigOverride(?array $config): void
    {
        self::$configOverride = $config;
    }

    public static function isEnvManaged(): bool
    {
        if (self::$configOverride !== null) {
            return false;
        }

        return app_env(['TWILIO_ACCOUNT_SID']) !== '';
    }

    public static function getConfig(): array
    {
        $defaults = [
            'provider' => 'twilio',
            'twilio_sid' => '',
            'twilio_token' => '',
            'twilio_from' => '',
            'country_code' => '+58',
            'timeout' => 15,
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

        $country = trim((string) $merged['country_code']);
        if (preg_match('/^\+[0-9]{1,4}$/', $country) !== 1) {
            $country = '+58';
        }

        $twilioFrom = self::normalizeTwilioFrom(trim((string) $merged['twilio_from']));

        return [
            'provider' => 'twilio',
            'twilio_sid' => trim((string) $merged['twilio_sid']),
            'twilio_token' => trim((string) $merged['twilio_token']),
            'twilio_from' => $twilioFrom,
            'country_code' => $country,
            'timeout' => max(5, min(30, (int) ($merged['timeout'] ?: 15))),
        ];
    }

    public static function isConfigured(?int $userId = null): bool
    {
        $cfg = self::getConfig();

        return $cfg['twilio_sid'] !== ''
            && $cfg['twilio_token'] !== ''
            && $cfg['twilio_from'] !== '';
    }

    public static function effectiveProvider(?int $userId = null): string
    {
        return 'twilio';
    }

    public static function isWhatsappProvider(?string $provider = null): bool
    {
        $cfg = self::getConfig();

        return str_starts_with(strtolower($cfg['twilio_from']), 'whatsapp:');
    }

    public static function providerLabel(?string $provider = null): string
    {
        $cfg = self::getConfig();
        if ($cfg['twilio_from'] === '') {
            return 'Twilio (WhatsApp / SMS)';
        }

        return self::isWhatsappProvider() ? 'Twilio WhatsApp' : 'Twilio SMS';
    }

    public static function saveConfig(array $input): array
    {
        if (self::isEnvManaged()) {
            throw new RuntimeException(
                'Twilio está administrado desde Vercel → Settings → Environment Variables (TWILIO_*).'
            );
        }

        $current = self::getConfig();

        $country = trim((string) ($input['sms_country_code'] ?? $current['country_code'] ?? '+58'));
        if (preg_match('/^\+[0-9]{1,4}$/', $country) !== 1) {
            throw new InvalidArgumentException('El código de país debe tener formato internacional (ej. +58).');
        }

        $twilioSid = trim((string) ($input['twilio_sid'] ?? ''));
        $twilioTokenInput = trim((string) ($input['twilio_token'] ?? ''));
        $twilioToken = $twilioTokenInput !== '' ? $twilioTokenInput : (string) $current['twilio_token'];
        $twilioFrom = self::normalizeTwilioFrom(trim((string) ($input['twilio_from'] ?? '')));

        if ($twilioSid === '' || preg_match('/^AC[a-fA-F0-9]{32}$/', $twilioSid) !== 1) {
            throw new InvalidArgumentException('Ingrese un Twilio Account SID válido (inicia con AC y tiene 34 caracteres).');
        }
        if ($twilioToken === '') {
            throw new InvalidArgumentException('Ingrese el Twilio Auth Token.');
        }
        if ($twilioFrom === '' || preg_match('/^(whatsapp:)?\+[0-9]{7,15}$/i', $twilioFrom) !== 1) {
            throw new InvalidArgumentException('Ingrese el remitente Twilio en formato whatsapp:+14155238886 (WhatsApp Sandbox) o +15017122661 (SMS).');
        }

        $payload = [
            'provider' => 'twilio',
            'twilio_sid' => $twilioSid,
            'twilio_token' => $twilioToken,
            'twilio_from' => $twilioFrom,
            'country_code' => $country,
            'timeout' => 15,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('No se pudo serializar la configuración de Twilio.');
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

        throw new InvalidArgumentException('El número telefónico no tiene un formato válido.');
    }

    /**
     * Envía el código OTP de 6 dígitos al número telefónico del usuario vía Twilio (WhatsApp o SMS).
     */
    public static function sendRecoveryCode(
        string $phone,
        string $recipientName,
        string $code,
        int $ttlSeconds = RECOVERY_CODE_TTL,
        ?int $userId = null
    ): array {
        $localPhone = trim($phone);
        if (!telefono_valido($localPhone)) {
            throw new InvalidArgumentException('La cuenta no tiene un número telefónico móvil válido registrado.');
        }

        $cfg = self::getConfig();
        if (!self::isConfigured($userId)) {
            throw new RuntimeException(
                'Twilio aún no está configurado. Complete las credenciales en Configuración → Sesión y sistema.'
            );
        }

        $e164 = self::toE164($localPhone, $cfg['country_code']);
        $ttlMinutes = max(1, (int) ceil($ttlSeconds / 60));
        $isWhatsApp = self::isWhatsappProvider();

        $message = sprintf(
            '*%s* · Recuperación de acceso' . "\n" . 'Hola %s, tu código de verificación es: *%s*' . "\n" . 'Válido por %d minutos.',
            APP_NAME,
            $recipientName !== '' ? $recipientName : 'usuario',
            $code,
            $ttlMinutes
        );

        $body = $isWhatsApp ? $message : str_replace('*', '', $message);

        if (self::$transport !== null) {
            (self::$transport)($cfg, $e164, $code, $body);
        } else {
            self::sendViaTwilio($cfg, $e164, $body);
        }

        return [
            'provider' => 'twilio',
            'provider_label' => self::providerLabel(),
            'e164' => $e164,
            'masked_phone' => mask_phone($localPhone),
        ];
    }

    /**
     * Envía un mensaje real de prueba desde Configuración → Sesión y sistema.
     */
    public static function sendTestSms(string $phone, string $recipientName, ?int $userId = null): array
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        return self::sendRecoveryCode($phone, $recipientName, $code, RECOVERY_CODE_TTL, $userId);
    }

    private static function normalizeTwilioFrom(string $from): string
    {
        if ($from === '') {
            return '';
        }

        if (stripos($from, 'whatsapp:') === 0) {
            return 'whatsapp:' . substr($from, 9);
        }

        // El número oficial del Sandbox de WhatsApp de Twilio siempre requiere el prefijo whatsapp:
        if ($from === self::TWILIO_SANDBOX_NUMBER) {
            return 'whatsapp:' . $from;
        }

        return $from;
    }

    private static function sendViaTwilio(array $cfg, string $toE164, string $body): void
    {
        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($cfg['twilio_sid']) . '/Messages.json';
        $isWhatsApp = str_starts_with(strtolower($cfg['twilio_from']), 'whatsapp:');
        $to = $isWhatsApp ? ('whatsapp:' . $toE164) : $toE164;

        $formBody = http_build_query([
            'To' => $to,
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
            throw new RuntimeException('Twilio rechazó el envío: ' . $detail);
        }
    }

    /**
     * @return array{0:int, 1:string}
     */
    private static function httpPost(string $url, string $body, array $headers, int $timeout): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('No se pudo inicializar el cliente HTTP.');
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
                throw new RuntimeException('Error de conexión con Twilio: ' . $errstr);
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
            throw new RuntimeException('No fue posible conectar con Twilio.');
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
