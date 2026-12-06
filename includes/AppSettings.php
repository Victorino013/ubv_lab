<?php
declare(strict_types=1);

/**
 * AppSettings - Almacenamiento global persistente de preferencias del sistema
 * (tipografía global, URL pública del QR y configuración SMS) en la tabla interna `_app_settings`.
 *
 * Se mantiene fuera de Database::TABLES_PK para preservar la paridad 3FN de las 10 tablas académicas
 * y funciona sin migraciones manuales tanto en XAMPP como en Vercel (Neon + TiDB Cloud).
 */
final class AppSettings
{
    private const COOKIE_FONT = 'ubv_font_family';

    /** @var array<string, string>|null */
    private static ?array $cache = null;
    /** @var array<string, bool> */
    private static array $tableReady = [];

    /**
     * Obtiene un ajuste global por clave desde base de datos (con caché por petición).
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        $all = self::loadAll();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Guarda un ajuste global sincronizado en los motores disponibles (MySQL y PostgreSQL).
     */
    public static function set(string $key, string $value): void
    {
        $key = trim($key);
        if ($key === '' || strlen($key) > 64) {
            throw new InvalidArgumentException('Clave de ajuste del sistema no válida.');
        }

        $now = time();
        $savedAny = false;

        foreach (['mysql', 'postgres'] as $engine) {
            try {
                $pdo = Database::connection($engine);

                if ($engine === 'postgres') {
                    $sql = 'INSERT INTO _app_settings (setting_key, setting_value, updated_at)
                            VALUES (?, ?, ?)
                            ON CONFLICT (setting_key) DO UPDATE
                            SET setting_value = EXCLUDED.setting_value, updated_at = EXCLUDED.updated_at';
                } else {
                    $sql = 'INSERT INTO _app_settings (setting_key, setting_value, updated_at)
                            VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE
                            setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)';
                }

                try {
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$key, $value, $now]);
                } catch (PDOException $missingErr) {
                    if (!self::isMissingTableError($missingErr)) {
                        throw $missingErr;
                    }
                    self::ensureTable($pdo, $engine);
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$key, $value, $now]);
                }
                $savedAny = true;
            } catch (Throwable $error) {
                registrar_error($error, 'AppSettings::set (' . $engine . ')');
            }
        }

        if (!$savedAny) {
            throw new RuntimeException('No fue posible guardar la configuración global en la base de datos.');
        }

        if (self::$cache === null) {
            self::$cache = [];
        }
        self::$cache[$key] = $value;
        self::syncSessionCache();
    }

    /**
     * Elimina un ajuste global de los motores disponibles.
     */
    public static function delete(string $key): void
    {
        $key = trim($key);
        if ($key === '') {
            return;
        }

        foreach (['mysql', 'postgres'] as $engine) {
            try {
                $pdo = Database::connection($engine);
                try {
                    $stmt = $pdo->prepare('DELETE FROM _app_settings WHERE setting_key = ?');
                    $stmt->execute([$key]);
                } catch (PDOException $missingErr) {
                    if (!self::isMissingTableError($missingErr)) {
                        throw $missingErr;
                    }
                    self::ensureTable($pdo, $engine);
                }
            } catch (Throwable $error) {
                registrar_error($error, 'AppSettings::delete (' . $engine . ')');
            }
        }

        if (self::$cache !== null) {
            unset(self::$cache[$key]);
        }
        self::syncSessionCache();
    }

    /**
     * Limpia la caché en memoria y en sesión (útil para pruebas automatizadas).
     */
    public static function clearCache(): void
    {
        self::$cache = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_app_settings_cache']);
        }
    }

    /* ============================================================
       TIPOGRAFÍA GLOBAL DEL SISTEMA
       ============================================================ */

    public static function isValidFont(string $fontKey): bool
    {
        return defined('FUENTES_SISTEMA')
            && is_array(FUENTES_SISTEMA)
            && array_key_exists($fontKey, FUENTES_SISTEMA);
    }

    /**
     * Clave de tipografía activa para TODO el sistema (Login, Registro, Recuperar y Panel).
     * Prioridad: base de datos global -> cookie de respaldo -> predeterminada.
     */
    public static function fontKey(): string
    {
        $stored = self::get('font_family');
        if (is_string($stored) && self::isValidFont($stored)) {
            return $stored;
        }

        $cookie = trim((string) ($_COOKIE[self::COOKIE_FONT] ?? ''));
        if ($cookie !== '' && self::isValidFont($cookie)) {
            return $cookie;
        }

        return defined('DEFAULT_FONT_KEY') ? DEFAULT_FONT_KEY : 'ubuntu';
    }

    /**
     * Especificación completa (label, distro, css_stack, mono_stack, base_size, line_height, heading_scale).
     */
    public static function fontSpec(?string $fontKey = null): array
    {
        $defaultKey = defined('DEFAULT_FONT_KEY') ? DEFAULT_FONT_KEY : 'ubuntu';
        $key = ($fontKey !== null && self::isValidFont($fontKey)) ? $fontKey : self::fontKey();
        $spec = FUENTES_SISTEMA[$key] ?? FUENTES_SISTEMA[$defaultKey];

        return array_merge([
            'key' => $key,
            'mono_stack' => '"Ubuntu Mono", "DejaVu Sans Mono", monospace',
            'base_size' => '15.2px',
            'line_height' => '1.48',
            'heading_scale' => '1',
        ], $spec);
    }

    /**
     * Actualiza la tipografía global del sistema en BD (ambos motores) y actualiza la cookie.
     */
    public static function setFont(string $fontKey): array
    {
        $fontKey = trim($fontKey);
        if (!self::isValidFont($fontKey)) {
            throw new InvalidArgumentException('Seleccione una tipografía válida del catálogo.');
        }

        self::set('font_family', $fontKey);

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE_FONT, $fontKey, [
                'expires' => time() + 31536000,
                'path' => '/',
                'secure' => es_peticion_https(),
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[self::COOKIE_FONT] = $fontKey;

        return self::fontSpec($fontKey);
    }

    /**
     * Construye la URL de Google Fonts para la fuente activa (+ JetBrains Mono para código/tablas)
     * o para todo el catálogo cuando se renderiza el selector visual en Configuración.
     */
    public static function googleFontsHref(?string $fontKey = null, bool $includeAll = false): string
    {
        $families = [];

        if ($includeAll) {
            foreach (FUENTES_SISTEMA as $spec) {
                if (!empty($spec['google_family'])) {
                    $families[$spec['google_family']] = true;
                }
            }
        } else {
            $active = self::fontSpec($fontKey);
            if (!empty($active['google_family'])) {
                $families[$active['google_family']] = true;
            }
            $mono = FUENTES_SISTEMA['ubuntu_mono']['google_family'] ?? 'Ubuntu+Mono:wght@400;700';
            $families[$mono] = true;
        }

        $parts = [];
        foreach (array_keys($families) as $family) {
            $parts[] = 'family=' . $family;
        }

        return 'https://fonts.googleapis.com/css2?' . implode('&', $parts) . '&display=swap';
    }

    /* ============================================================
       URL PÚBLICA PARA EL CÓDIGO QR
       ============================================================ */

    /**
     * Retorna la URL personalizada guardada para el QR (o cadena vacía si usa autodetección).
     */
    public static function customQrUrl(): string
    {
        $stored = trim((string) (self::get('qr_custom_url', '') ?? ''));
        if ($stored !== '' && self::isValidHttpUrl($stored)) {
            return $stored;
        }

        return '';
    }

    /**
     * Guarda o restablece (si se envía vacío) la URL personalizada del código QR.
     */
    public static function setCustomQrUrl(string $url): string
    {
        $clean = trim($url);
        if ($clean === '') {
            self::delete('qr_custom_url');
            return '';
        }

        if (!self::isValidHttpUrl($clean) || strlen($clean) > 200) {
            throw new InvalidArgumentException('Ingrese una URL válida que inicie con http:// o https:// (máx. 200 caracteres).');
        }

        self::set('qr_custom_url', $clean);

        return $clean;
    }

    /**
     * Resuelve la URL absoluta del sistema para redirección mediante Código QR.
     */
    public static function systemUrl(): string
    {
        $custom = self::customQrUrl();
        if ($custom !== '') {
            return $custom;
        }

        if (defined('APP_PUBLIC_URL') && APP_PUBLIC_URL !== '' && self::isValidHttpUrl(APP_PUBLIC_URL)) {
            return rtrim(APP_PUBLIC_URL, '/') . '/';
        }

        $scheme = es_peticion_https() ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost'));
        if (str_contains($host, ',')) {
            $host = trim(explode(',', $host)[0]);
        }
        $host = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $host) ?: 'localhost';

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $dir = dirname($scriptName);
        if ($dir === '.' || $dir === '/' || $dir === '\\') {
            $basePath = '/';
        } else {
            // Si se invoca desde /api/qr.php, subir a la raíz del proyecto
            if (preg_match('#/api$#', $dir) === 1) {
                $dir = dirname($dir);
            }
            $basePath = ($dir === '.' || $dir === '/' || $dir === '\\')
                ? '/'
                : '/' . trim($dir, '/') . '/';
        }

        return $scheme . '://' . $host . $basePath;
    }

    private static function isValidHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    /**
     * Carga todos los pares clave-valor de `_app_settings` con tolerancia a fallos de conexión,
     * lectura optimista sin DDL por petición y caché corta en sesión.
     *
     * @return array<string, string>
     */
    private static function loadAll(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $canSessionCache = PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE;
        if ($canSessionCache && isset($_SESSION['_app_settings_cache']['ts'], $_SESSION['_app_settings_cache']['data'])) {
            $age = time() - (int) $_SESSION['_app_settings_cache']['ts'];
            if ($age >= 0 && $age < 45 && is_array($_SESSION['_app_settings_cache']['data'])) {
                self::$cache = $_SESSION['_app_settings_cache']['data'];

                return self::$cache;
            }
        }

        $preferred = 'mysql';
        try {
            $preferred = Database::engineSeleccionado();
        } catch (Throwable) {
            $preferred = 'mysql';
        }
        $candidates = $preferred === 'postgres' ? ['postgres', 'mysql'] : ['mysql', 'postgres'];

        foreach ($candidates as $engine) {
            try {
                $pdo = Database::connection($engine);

                try {
                    $rows = $pdo->query('SELECT setting_key, setting_value FROM _app_settings')->fetchAll(PDO::FETCH_ASSOC);
                } catch (PDOException $missingErr) {
                    if (!self::isMissingTableError($missingErr)) {
                        throw $missingErr;
                    }
                    self::ensureTable($pdo, $engine);
                    $rows = [];
                }

                $map = [];
                foreach ($rows as $row) {
                    $map[(string) $row['setting_key']] = (string) $row['setting_value'];
                }
                self::$cache = $map;
                self::syncSessionCache();

                return self::$cache;
            } catch (Throwable) {
                continue;
            }
        }

        self::$cache = [];

        return self::$cache;
    }

    private static function syncSessionCache(): void
    {
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if (self::$cache === null) {
            unset($_SESSION['_app_settings_cache']);
            return;
        }

        $_SESSION['_app_settings_cache'] = [
            'ts' => time(),
            'data' => self::$cache,
        ];
    }

    private static function isMissingTableError(PDOException $error): bool
    {
        $sqlState = (string) $error->getCode();
        if (in_array($sqlState, ['42P01', '42S02'], true)) {
            return true;
        }

        $msg = strtolower($error->getMessage());

        return str_contains($msg, '_app_settings')
            && (str_contains($msg, 'exist') || str_contains($msg, 'no such table') || str_contains($msg, 'undefined table'));
    }

    private static function ensureTable(PDO $pdo, string $engine): void
    {
        if (!empty(self::$tableReady[$engine])) {
            return;
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS _app_settings (
                setting_key VARCHAR(64) PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_at BIGINT NOT NULL
            )'
        );
        self::$tableReady[$engine] = true;
    }
}
