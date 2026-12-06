<?php
declare(strict_types=1);

/**
 * SmsService - Envío de códigos OTP de recuperación al número telefónico (WhatsApp y SMS).
 *
 * Modos soportados (sin instalar ninguna app externa y sin dependencias Composer):
 *  - whatsapp_direct : Predeterminado · CERO configuración. Genera el OTP real en servidor y
 *                      abre WhatsApp directamente hacia el teléfono registrado (wa.me).
 *  - callmebot       : WhatsApp 100% automático desde el servidor (CallMeBot, gratis con 1 clave).
 *  - vonage          : Vonage SMS REST API en la nube.
 *  - infobip         : Infobip SMS REST API en la nube.
 *  - twilio          : Twilio SMS REST API en la nube.
 *  - webhook         : Pasarela HTTP JSON personalizada.
 */
final class SmsService
{
    private const SETTING_KEY = 'sms_config_json';
    private const USER_KEY_PREFIX = 'wa_callmebot_u_';
    private const VALID_PROVIDERS = ['greenapi', 'whatsapp_direct', 'callmebot', 'vonage', 'infobip', 'twilio', 'webhook'];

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

        return app_env(['GREENAPI_INSTANCE_ID', 'CALLMEBOT_APIKEY', 'VONAGE_API_KEY', 'INFOBIP_API_KEY', 'TWILIO_ACCOUNT_SID', 'SMS_WEBHOOK_URL']) !== '';
    }

    public static function getConfig(): array
    {
        $defaults = [
            'provider' => 'whatsapp_direct',
            'greenapi_url' => 'https://api.green-api.com',
            'greenapi_instance_id' => '',
            'greenapi_token' => '',
            'callmebot_apikey' => '',
            'vonage_api_key' => '',
            'vonage_api_secret' => '',
            'vonage_from' => 'UBVLab',
            'infobip_base_url' => '',
            'infobip_api_key' => '',
            'infobip_from' => 'InfoSMS',
            'twilio_sid' => '',
            'twilio_token' => '',
            'twilio_from' => '',
            'webhook_url' => '',
            'webhook_token' => '',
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

        $provider = strtolower(trim((string) $merged['provider']));
        if (!in_array($provider, self::VALID_PROVIDERS, true)) {
            $provider = 'whatsapp_direct';
        }

        $country = trim((string) $merged['country_code']);
        if (preg_match('/^\+[0-9]{1,4}$/', $country) !== 1) {
            $country = '+58';
        }

        return [
            'provider' => $provider,
            'greenapi_url' => rtrim(trim((string) $merged['greenapi_url']), '/') ?: 'https://api.green-api.com',
            'greenapi_instance_id' => trim((string) $merged['greenapi_instance_id']),
            'greenapi_token' => trim((string) $merged['greenapi_token']),
            'callmebot_apikey' => trim((string) $merged['callmebot_apikey']),
            'vonage_api_key' => trim((string) $merged['vonage_api_key']),
            'vonage_api_secret' => trim((string) $merged['vonage_api_secret']),
            'vonage_from' => trim((string) $merged['vonage_from']) ?: 'UBVLab',
            'infobip_base_url' => rtrim(trim((string) $merged['infobip_base_url']), '/'),
            'infobip_api_key' => trim((string) $merged['infobip_api_key']),
            'infobip_from' => trim((string) $merged['infobip_from']) ?: 'InfoSMS',
            'twilio_sid' => trim((string) $merged['twilio_sid']),
            'twilio_token' => trim((string) $merged['twilio_token']),
            'twilio_from' => trim((string) $merged['twilio_from']),
            'webhook_url' => trim((string) $merged['webhook_url']),
            'webhook_token' => trim((string) $merged['webhook_token']),
            'country_code' => $country,
            'timeout' => max(5, min(30, (int) ($merged['timeout'] ?: 15))),
        ];
    }

    /**
     * Obtiene la clave personal opcional de CallMeBot WhatsApp para un usuario.
     */
    public static function userCallMeBotKey(int $userId): string
    {
        if ($userId <= 0 || self::$configOverride !== null) {
            return '';
        }

        return trim((string) (AppSettings::get(self::USER_KEY_PREFIX . $userId, '') ?? ''));
    }

    /**
     * Guarda o elimina la clave personal de CallMeBot WhatsApp de un usuario.
     */
    public static function saveUserCallMeBotKey(int $userId, string $apiKey): string
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Usuario no válido.');
        }

        $clean = trim($apiKey);
        if ($clean === '') {
            AppSettings::delete(self::USER_KEY_PREFIX . $userId);
            return '';
        }

        if (preg_match('/^[a-zA-Z0-9_\-]{5,32}$/', $clean) !== 1) {
            throw new InvalidArgumentException('La clave de CallMeBot debe tener entre 5 y 32 caracteres alfanuméricos.');
        }

        AppSettings::set(self::USER_KEY_PREFIX . $userId, $clean);

        return $clean;
    }

    public static function isConfigured(?int $userId = null): bool
    {
        if ($userId !== null && $userId > 0 && self::userCallMeBotKey($userId) !== '') {
            return true;
        }

        $cfg = self::getConfig();

        return match ($cfg['provider']) {
            'greenapi' => $cfg['greenapi_instance_id'] !== '' && $cfg['greenapi_token'] !== '',
            'whatsapp_direct' => true,
            'callmebot' => $cfg['callmebot_apikey'] !== '',
            'vonage' => $cfg['vonage_api_key'] !== '' && $cfg['vonage_api_secret'] !== '',
            'infobip' => $cfg['infobip_base_url'] !== '' && $cfg['infobip_api_key'] !== '',
            'twilio' => $cfg['twilio_sid'] !== '' && $cfg['twilio_token'] !== '' && $cfg['twilio_from'] !== '',
            'webhook' => $cfg['webhook_url'] !== '' && filter_var($cfg['webhook_url'], FILTER_VALIDATE_URL) !== false,
            default => false,
        };
    }

    public static function effectiveProvider(?int $userId = null): string
    {
        $cfg = self::getConfig();
        // Si el administrador activó GREEN-API, envía automáticamente a TODOS los usuarios sin configuración individual
        if ($cfg['provider'] === 'greenapi' && $cfg['greenapi_instance_id'] !== '' && $cfg['greenapi_token'] !== '') {
            return 'greenapi';
        }

        if ($userId !== null && $userId > 0 && self::userCallMeBotKey($userId) !== '') {
            return 'callmebot';
        }

        return $cfg['provider'];
    }

    public static function isWhatsappProvider(?string $provider = null): bool
    {
        $cfg = self::getConfig();
        $prov = $provider ?? $cfg['provider'];

        if (in_array($prov, ['greenapi', 'whatsapp_direct', 'callmebot'], true)) {
            return true;
        }

        return $prov === 'twilio' && str_starts_with(strtolower($cfg['twilio_from']), 'whatsapp:');
    }

    public static function providerLabel(?string $provider = null): string
    {
        $cfg = self::getConfig();
        $prov = $provider ?? $cfg['provider'];

        return match ($prov) {
            'greenapi' => 'WhatsApp automático (GREEN-API)',
            'whatsapp_direct' => 'WhatsApp directo',
            'callmebot' => 'WhatsApp automático (CallMeBot)',
            'vonage' => 'Vonage SMS',
            'infobip' => 'Infobip SMS',
            'twilio' => str_starts_with(strtolower($cfg['twilio_from']), 'whatsapp:') ? 'Twilio WhatsApp' : 'Twilio SMS',
            'webhook' => 'Pasarela Webhook',
            default => 'WhatsApp / Teléfono',
        };
    }

    public static function saveConfig(array $input): array
    {
        if (self::isEnvManaged()) {
            throw new RuntimeException(
                'La pasarela telefónica está administrada desde Vercel → Settings → Environment Variables.'
            );
        }

        $current = self::getConfig();

        $provider = strtolower(trim((string) ($input['sms_provider'] ?? 'whatsapp_direct')));
        if (!in_array($provider, self::VALID_PROVIDERS, true)) {
            throw new InvalidArgumentException('Seleccione un método de envío telefónico válido.');
        }

        $country = trim((string) ($input['sms_country_code'] ?? $current['country_code'] ?? '+58'));
        if (preg_match('/^\+[0-9]{1,4}$/', $country) !== 1) {
            throw new InvalidArgumentException('El código de país debe tener formato internacional (ej. +58).');
        }

        $greenUrlRaw = trim((string) ($input['greenapi_url'] ?? 'https://api.green-api.com'));
        if ($greenUrlRaw === '') {
            $greenUrlRaw = 'https://api.green-api.com';
        } elseif (!preg_match('#^https?://#i', $greenUrlRaw)) {
            $greenUrlRaw = 'https://' . $greenUrlRaw;
        }
        $greenUrl = rtrim($greenUrlRaw, '/');
        $greenInstance = trim((string) ($input['greenapi_instance_id'] ?? ''));
        $greenTokenInput = trim((string) ($input['greenapi_token'] ?? ''));
        $greenToken = $greenTokenInput !== '' ? $greenTokenInput : (string) $current['greenapi_token'];

        $callmebotInput = trim((string) ($input['callmebot_apikey'] ?? ''));
        $callmebotKey = $callmebotInput !== '' ? $callmebotInput : (string) $current['callmebot_apikey'];

        $vonageKey = trim((string) ($input['vonage_api_key'] ?? ''));
        $vonageSecretInput = trim((string) ($input['vonage_api_secret'] ?? ''));
        $vonageSecret = $vonageSecretInput !== '' ? $vonageSecretInput : (string) $current['vonage_api_secret'];
        $vonageFrom = limpiar_texto($input['vonage_from'] ?? 'UBVLab', 15) ?: 'UBVLab';

        $infobipBaseRaw = trim((string) ($input['infobip_base_url'] ?? ''));
        if ($infobipBaseRaw !== '' && !preg_match('#^https?://#i', $infobipBaseRaw)) {
            $infobipBaseRaw = 'https://' . $infobipBaseRaw;
        }
        $infobipBase = rtrim($infobipBaseRaw, '/');
        $infobipKeyInput = trim((string) ($input['infobip_api_key'] ?? ''));
        $infobipKey = $infobipKeyInput !== '' ? $infobipKeyInput : (string) $current['infobip_api_key'];
        $infobipFrom = limpiar_texto($input['infobip_from'] ?? 'InfoSMS', 15) ?: 'InfoSMS';

        $twilioSid = trim((string) ($input['twilio_sid'] ?? ''));
        $twilioTokenInput = trim((string) ($input['twilio_token'] ?? ''));
        $twilioToken = $twilioTokenInput !== '' ? $twilioTokenInput : (string) $current['twilio_token'];
        $twilioFrom = trim((string) ($input['twilio_from'] ?? ''));

        $webhookUrl = trim((string) ($input['sms_webhook_url'] ?? ''));
        $webhookTokenInput = trim((string) ($input['sms_webhook_token'] ?? ''));
        $webhookToken = $webhookTokenInput !== '' ? $webhookTokenInput : (string) $current['webhook_token'];

        if ($provider === 'greenapi') {
            if (filter_var($greenUrl, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('Ingrese una API URL válida de GREEN-API (ej. https://7105.api.greenapi.com).');
            }
            if ($greenInstance === '' || preg_match('/^[0-9]{6,20}$/', $greenInstance) !== 1) {
                throw new InvalidArgumentException('Ingrese su idInstance numérico de GREEN-API (ej. 7105123456).');
            }
            if ($greenToken === '' || strlen($greenToken) < 16) {
                throw new InvalidArgumentException('Ingrese su apiTokenInstance de GREEN-API.');
            }
        }

        if ($provider === 'callmebot') {
            if ($callmebotKey === '' || preg_match('/^[a-zA-Z0-9_\-]{5,32}$/', $callmebotKey) !== 1) {
                throw new InvalidArgumentException('Ingrese la clave numérica/alfanumérica que le envió CallMeBot por WhatsApp.');
            }
        }

        if ($provider === 'vonage') {
            if ($vonageKey === '' || strlen($vonageKey) < 6) {
                throw new InvalidArgumentException('Ingrese su API Key de Vonage.');
            }
            if ($vonageSecret === '' || strlen($vonageSecret) < 8) {
                throw new InvalidArgumentException('Ingrese su API Secret de Vonage.');
            }
        }

        if ($provider === 'infobip') {
            if ($infobipBase === '' || filter_var($infobipBase, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('Ingrese su Base URL de Infobip (ej. https://xxxxx.api.infobip.com).');
            }
            if ($infobipKey === '' || strlen($infobipKey) < 12) {
                throw new InvalidArgumentException('Ingrese su API Key de Infobip.');
            }
        }

        if ($provider === 'twilio') {
            if ($twilioSid === '' || preg_match('/^AC[a-fA-F0-9]{32}$/', $twilioSid) !== 1) {
                throw new InvalidArgumentException('Ingrese un Twilio Account SID válido (inicia con AC y tiene 34 caracteres).');
            }
            if ($twilioToken === '') {
                throw new InvalidArgumentException('Ingrese el Twilio Auth Token.');
            }
            if ($twilioFrom === '' || preg_match('/^(whatsapp:)?\+[0-9]{7,15}$/i', $twilioFrom) !== 1) {
                throw new InvalidArgumentException('Ingrese el remitente Twilio en formato +15017122661 (SMS) o whatsapp:+14155238886 (WhatsApp).');
            }
            if (stripos($twilioFrom, 'whatsapp:') === 0) {
                $twilioFrom = 'whatsapp:' . substr($twilioFrom, 9);
            }
        }

        if ($provider === 'webhook') {
            if ($webhookUrl === '' || filter_var($webhookUrl, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('Ingrese una URL válida para la pasarela Webhook.');
            }
            $scheme = strtolower((string) parse_url($webhookUrl, PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true)) {
                throw new InvalidArgumentException('La URL del Webhook debe comenzar con https:// o http://.');
            }
        }

        $payload = [
            'provider' => $provider,
            'greenapi_url' => $greenUrl,
            'greenapi_instance_id' => $greenInstance,
            'greenapi_token' => $greenToken,
            'callmebot_apikey' => $callmebotKey,
            'vonage_api_key' => $vonageKey,
            'vonage_api_secret' => $vonageSecret,
            'vonage_from' => $vonageFrom,
            'infobip_base_url' => $infobipBase,
            'infobip_api_key' => $infobipKey,
            'infobip_from' => $infobipFrom,
            'twilio_sid' => $twilioSid,
            'twilio_token' => $twilioToken,
            'twilio_from' => $twilioFrom,
            'webhook_url' => $webhookUrl,
            'webhook_token' => $webhookToken,
            'country_code' => $country,
            'timeout' => 15,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('No se pudo serializar la configuración telefónica.');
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
     * Construye el enlace oficial de WhatsApp (wa.me) hacia el número telefónico del usuario.
     */
    public static function buildWhatsappUrl(string $e164, string $message): string
    {
        $digits = ltrim($e164, '+');

        return 'https://wa.me/' . rawurlencode($digits) . '?text=' . rawurlencode($message);
    }

    /**
     * Envía (o prepara en WhatsApp directo) el código OTP de 6 dígitos al teléfono del usuario.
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
        $userCallMeBot = ($userId !== null && $userId > 0) ? self::userCallMeBotKey($userId) : '';
        $provider = self::effectiveProvider($userId);

        if (!self::isConfigured($userId)) {
            throw new RuntimeException(
                'El envío telefónico seleccionado requiere credenciales en Configuración → Sesión y sistema.'
            );
        }

        $e164 = self::toE164($localPhone, $cfg['country_code']);
        $ttlMinutes = max(1, (int) ceil($ttlSeconds / 60));

        $message = sprintf(
            '*%s* · Recuperación de acceso' . "\n" . 'Hola %s, tu código de verificación es: *%s*' . "\n" . 'Válido por %d minutos.',
            APP_NAME,
            $recipientName !== '' ? $recipientName : 'usuario',
            $code,
            $ttlMinutes
        );

        $whatsappUrl = null;

        if (self::$transport !== null) {
            (self::$transport)($cfg, $e164, $code, $message);
            if ($provider === 'whatsapp_direct') {
                $whatsappUrl = self::buildWhatsappUrl($e164, $message);
            }
        } elseif ($provider === 'greenapi') {
            self::sendViaGreenApi($cfg, $e164, $message);
        } elseif ($provider === 'whatsapp_direct') {
            $whatsappUrl = self::buildWhatsappUrl($e164, $message);
        } elseif ($provider === 'callmebot') {
            $apiKey = $userCallMeBot !== '' ? $userCallMeBot : $cfg['callmebot_apikey'];
            self::sendViaCallMeBot($e164, $apiKey, $message, $cfg['timeout']);
        } elseif ($provider === 'vonage') {
            self::sendViaVonage($cfg, $e164, str_replace('*', '', $message));
        } elseif ($provider === 'infobip') {
            self::sendViaInfobip($cfg, $e164, str_replace('*', '', $message));
        } elseif ($provider === 'twilio') {
            $isWaTwilio = str_starts_with(strtolower($cfg['twilio_from']), 'whatsapp:');
            self::sendViaTwilio($cfg, $e164, $isWaTwilio ? $message : str_replace('*', '', $message));
        } else {
            self::sendViaWebhook($cfg, $e164, $localPhone, $code, str_replace('*', '', $message));
        }

        return [
            'provider' => $provider,
            'provider_label' => self::providerLabel($provider),
            'e164' => $e164,
            'masked_phone' => mask_phone($localPhone),
            'whatsapp_url' => $whatsappUrl,
        ];
    }

    /**
     * Envía un mensaje de prueba desde Configuración → Sesión y sistema.
     */
    public static function sendTestSms(string $phone, string $recipientName, ?int $userId = null): array
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        return self::sendRecoveryCode($phone, $recipientName, $code, RECOVERY_CODE_TTL, $userId);
    }

    /**
     * Envío automático real a cualquier usuario por WhatsApp mediante GREEN-API
     * (sin instalar apps en el teléfono; se vincula escaneando QR en WhatsApp → Dispositivos vinculados).
     */
    private static function sendViaGreenApi(array $cfg, string $toE164, string $body): void
    {
        $baseUrl = rtrim($cfg['greenapi_url'], '/');
        $url = $baseUrl . '/waInstance' . rawurlencode($cfg['greenapi_instance_id'])
            . '/sendMessage/' . rawurlencode($cfg['greenapi_token']);

        $chatId = ltrim($toE164, '+') . '@c.us';
        $payload = json_encode([
            'chatId' => $chatId,
            'message' => $body,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($payload)) {
            throw new RuntimeException('No se pudo preparar el mensaje de WhatsApp.');
        }

        [$status, $response] = self::httpPost(
            $url,
            $payload,
            [
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
            ],
            $cfg['timeout']
        );

        $decoded = json_decode($response, true);

        if ($status < 200 || $status >= 300 || !is_array($decoded) || empty($decoded['idMessage'])) {
            $detail = is_array($decoded)
                ? (string) ($decoded['message'] ?? $decoded['error'] ?? ('HTTP ' . $status))
                : ('HTTP ' . $status);
            throw new RuntimeException('GREEN-API no pudo enviar el WhatsApp (' . $detail . '). Verifica que la instancia esté autorizada en green-api.com.');
        }
    }

    /**
     * Envío automático a WhatsApp mediante CallMeBot (https://api.callmebot.com/whatsapp.php).
     */
    private static function sendViaCallMeBot(string $toE164, string $apiKey, string $body, int $timeout): void
    {
        $url = 'https://api.callmebot.com/whatsapp.php?phone=' . rawurlencode($toE164)
            . '&text=' . rawurlencode($body)
            . '&apikey=' . rawurlencode($apiKey);

        [$status, $response] = self::httpGet($url, $timeout);
        $lower = strtolower($response);

        if ($status < 200 || $status >= 300 || str_contains($lower, 'error') || str_contains($lower, 'apikey is invalid')) {
            throw new RuntimeException(
                'CallMeBot no pudo entregar el WhatsApp a ' . $toE164 . '. Verifica que ese número haya activado CallMeBot y que la API Key sea correcta.'
            );
        }
    }

    private static function sendViaVonage(array $cfg, string $toE164, string $body): void
    {
        $toDigits = ltrim($toE164, '+');
        $formBody = http_build_query([
            'api_key' => $cfg['vonage_api_key'],
            'api_secret' => $cfg['vonage_api_secret'],
            'from' => $cfg['vonage_from'],
            'to' => $toDigits,
            'text' => $body,
        ]);

        [$status, $response] = self::httpPost(
            'https://rest.nexmo.com/sms/json',
            $formBody,
            [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],
            $cfg['timeout']
        );

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Vonage devolvió un error de conexión (HTTP ' . $status . ').');
        }

        $decoded = json_decode($response, true);
        $first = is_array($decoded) && isset($decoded['messages'][0]) && is_array($decoded['messages'][0])
            ? $decoded['messages'][0]
            : null;

        if (!$first || (string) ($first['status'] ?? '') !== '0') {
            $detail = (string) ($first['error-text'] ?? 'Respuesta no válida de Vonage');
            throw new RuntimeException('Vonage rechazó el SMS: ' . $detail);
        }
    }

    private static function sendViaInfobip(array $cfg, string $toE164, string $body): void
    {
        $url = rtrim($cfg['infobip_base_url'], '/') . '/sms/2/text/advanced';
        $payload = json_encode([
            'messages' => [
                [
                    'destinations' => [
                        ['to' => ltrim($toE164, '+')],
                    ],
                    'from' => $cfg['infobip_from'],
                    'text' => $body,
                ],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($payload)) {
            throw new RuntimeException('No se pudo preparar el mensaje para Infobip.');
        }

        [$status, $response] = self::httpPost(
            $url,
            $payload,
            [
                'Authorization: App ' . $cfg['infobip_api_key'],
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
            ],
            $cfg['timeout']
        );

        $decoded = json_decode($response, true);

        if ($status < 200 || $status >= 300) {
            $detail = is_array($decoded)
                ? (string) ($decoded['requestError']['serviceException']['text'] ?? ('HTTP ' . $status))
                : ('HTTP ' . $status);
            throw new RuntimeException('Infobip rechazó el SMS: ' . $detail);
        }

        $msgStatus = is_array($decoded) && isset($decoded['messages'][0]['status']) && is_array($decoded['messages'][0]['status'])
            ? $decoded['messages'][0]['status']
            : null;
        $groupId = (int) ($msgStatus['groupId'] ?? 1);
        if (in_array($groupId, [2, 4, 5], true)) {
            $desc = (string) ($msgStatus['description'] ?? 'Mensaje rechazado por Infobip');
            throw new RuntimeException('Infobip no pudo entregar el SMS: ' . $desc);
        }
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
            throw new RuntimeException('No se pudo preparar la carga del mensaje.');
        }

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
        ];
        if ($cfg['webhook_token'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cfg['webhook_token'];
        }

        [$status] = self::httpPost($cfg['webhook_url'], $payload, $headers, $cfg['timeout']);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('La pasarela Webhook devolvió un error (HTTP ' . $status . ').');
        }
    }

    /**
     * @return array{0:int, 1:string}
     */
    private static function httpGet(string $url, int $timeout): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('No se pudo inicializar la conexión HTTP.');
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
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
                throw new RuntimeException('Error de conexión con WhatsApp/CallMeBot: ' . $errstr);
            }

            return [$status, (string) $response];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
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
            throw new RuntimeException('No fue posible conectar con el servicio de WhatsApp.');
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
                throw new RuntimeException('Error de conexión con la pasarela: ' . $errstr);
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
            throw new RuntimeException('No fue posible conectar con el servicio externo.');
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
