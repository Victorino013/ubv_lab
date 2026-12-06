<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_attr(array $data): string
{
    return e((string) json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    ));
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

function rotate_csrf(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(?string $token): bool
{
    return is_string($token)
        && $token !== ''
        && !empty($_SESSION['csrf_token'])
        && hash_equals((string) $_SESSION['csrf_token'], $token);
}

function csrf_guard(string $fallback = 'index.php'): void
{
    if (csrf_valid($_POST['_csrf'] ?? null)) {
        return;
    }

    if (es_solicitud_json()) {
        json_response([
            'ok' => false,
            'mensaje' => 'La sesión de seguridad expiró. Recargue la página.',
        ], 419);
    }

    flash('danger', 'Token de seguridad inválido. Intente nuevamente.');
    redirect($fallback);
}

function es_solicitud_json(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $requested = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';

    return str_contains($accept, 'application/json')
        || strtolower($requested) === 'xmlhttprequest';
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message): void
{
    $validTypes = ['success', 'danger', 'warning', 'info'];
    if (!in_array($type, $validTypes, true)) {
        $type = 'info';
    }

    if (!isset($_SESSION['flashes']) || !is_array($_SESSION['flashes'])) {
        $_SESSION['flashes'] = [];
    }

    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);

    return is_array($flashes) ? $flashes : [];
}

function render_flashes(): void
{
    $flashes = consume_flashes();
    if ($flashes === []) {
        return;
    }

    $icons = [
        'success' => 'bi-check2-circle',
        'danger' => 'bi-exclamation-octagon',
        'warning' => 'bi-exclamation-triangle',
        'info' => 'bi-info-circle',
    ];

    echo '<div class="app-toast-container" aria-live="polite" aria-atomic="true">';
    foreach ($flashes as $flash) {
        $type = in_array($flash['type'] ?? '', ['success', 'danger', 'warning', 'info'], true)
            ? $flash['type']
            : 'info';
        $icon = $icons[$type];
        echo '<div class="app-toast app-toast-' . e($type) . ' fade show" role="alert">';
        echo '<span class="toast-icon"><i class="bi ' . e($icon) . '" aria-hidden="true"></i></span>';
        echo '<div class="toast-body-content">';
        echo '<span class="toast-message">' . e($flash['message'] ?? '') . '</span>';
        echo '</div>';
        echo '<button type="button" class="btn-close" aria-label="Cerrar"></button>';
        echo '</div>';
    }
    echo '</div>';
}

function current_user(): ?array
{
    $user = $_SESSION['usuario'] ?? null;

    return is_array($user) && !empty($user['id']) ? $user : null;
}

function usuario_autenticado(): bool
{
    return current_user() !== null;
}

function usuario_id(): ?int
{
    $user = current_user();

    return $user ? (int) $user['id'] : null;
}

function badge_rol(string $roleName): string
{
    $class = RolePolicy::roleBadgeClass($roleName);

    return '<span class="role-chip' . ($class !== '' ? ' ' . $class : '') . '">' . e($roleName) . '</span>';
}

function nombre_completo(?array $user = null): string
{
    $user ??= current_user();
    if (!$user) {
        return '';
    }

    $nombre = trim((string) ($user['nombre'] ?? ''));
    $apellido = trim((string) ($user['apellido'] ?? ''));

    if (mb_strtolower($nombre) === 'administrador' && ($apellido === '' || in_array(mb_strtolower($apellido), ['ubv', 'sistema', 'admin'], true))) {
        return 'Administrador';
    }

    return trim($nombre . ' ' . $apellido);
}

function iniciales(string $nombre): string
{
    $parts = preg_split('/\s+/u', trim($nombre)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $letters .= mb_strtoupper(mb_substr($part, 0, 1));
        }
    }

    return $letters !== '' ? $letters : 'UB';
}

function theme_color(): string
{
    $user = current_user();
    $color = $user['color_tema'] ?? DEFAULT_THEME_COLOR;

    return color_valido($color) ? strtolower((string) $color) : DEFAULT_THEME_COLOR;
}

function theme_mode(): string
{
    $mode = strtolower(trim((string) ($_COOKIE['ubv_theme_mode'] ?? 'dark')));

    return in_array($mode, ['light', 'dark'], true) ? $mode : 'dark';
}

/**
 * Calcula contraste WCAG (blanco u oscuro) para texto sobre un color de acento HEX.
 */
function color_contraste_texto(string $hex): string
{
    $clean = color_valido($hex) ? ltrim($hex, '#') : ltrim(DEFAULT_THEME_COLOR, '#');
    $r = hexdec(substr($clean, 0, 2)) / 255;
    $g = hexdec(substr($clean, 2, 2)) / 255;
    $b = hexdec(substr($clean, 4, 2)) / 255;

    $linear = static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    $luminance = (0.2126 * $linear($r)) + (0.7152 * $linear($g)) + (0.0722 * $linear($b));

    return $luminance > 0.42 ? '#0f172a' : '#ffffff';
}

function inactivity_timeout(): int
{
    $timeout = (int) ($_SESSION['usuario']['inactividad_segundos'] ?? $_SESSION['inactividad_segundos'] ?? INACTIVITY_SECONDS);
    if (!array_key_exists($timeout, OPCIONES_INACTIVIDAD)) {
        return INACTIVITY_SECONDS;
    }

    return $timeout;
}

function formato_hora_actual(): string
{
    $formato = (string) ($_SESSION['usuario']['formato_hora'] ?? '12h');

    return in_array($formato, ['12h', '24h'], true) ? $formato : '12h';
}

function color_valido(mixed $color): bool
{
    return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1;
}

function color_a_rgb(string $color): string
{
    $color = color_valido($color) ? ltrim($color, '#') : ltrim(DEFAULT_THEME_COLOR, '#');

    return implode(', ', [
        hexdec(substr($color, 0, 2)),
        hexdec(substr($color, 2, 2)),
        hexdec(substr($color, 4, 2)),
    ]);
}

function normalizar_respuesta(string $answer): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $answer) ?? $answer));
}

function valor_bool(mixed $value): bool
{
    return in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
}

function motor_valido(mixed $engine): bool
{
    return in_array($engine, ['mysql', 'postgres'], true);
}

function motor_etiqueta(?string $engine = null): string
{
    return $engine === 'postgres' ? 'PostgreSQL' : 'MySQL';
}

function fecha_corta(?string $date): string
{
    if (!$date) {
        return '';
    }

    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return $date;
    }

    return date('d/m/Y', $timestamp);
}

function hora_corta(?string $time): string
{
    if (!$time) {
        return '';
    }

    $timestamp = strtotime($time);
    if ($timestamp === false) {
        return substr($time, 0, 5);
    }

    return formato_hora_actual() === '24h'
        ? date('H:i', $timestamp)
        : date('h:i A', $timestamp);
}

function hora_input(?string $time): string
{
    if (!$time) {
        return '';
    }

    return substr($time, 0, 5);
}

function rango_horario(?string $start, ?string $end): string
{
    if (!$start || !$end) {
        return '';
    }

    return hora_corta($start) . ' – ' . hora_corta($end);
}

function badge_estado_reserva(?string $status): string
{
    $status = (string) $status;
    [$class, $icon] = match ($status) {
        'Activa' => ['status-active', 'bi-record-fill'],
        'Finalizada' => ['status-finished', 'bi-check2'],
        'Cancelada' => ['status-cancelled', 'bi-x-lg'],
        default => ['status-neutral', 'bi-dash'],
    };

    return '<span class="status-badge ' . $class . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . e($status ?: 'Sin estado') . '</span>';
}

function badge_estado_equipo(?string $status): string
{
    $status = (string) $status;
    [$class, $icon] = match ($status) {
        'Disponible' => ['status-available', 'bi-check2-circle'],
        'En uso' => ['status-in-use', 'bi-hourglass-split'],
        'Mantenimiento' => ['status-maintenance', 'bi-tools'],
        'Fuera de servicio' => ['status-offline', 'bi-slash-circle'],
        default => ['status-neutral', 'bi-dash'],
    };

    return '<span class="status-badge ' . $class . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . e($status ?: 'Sin estado') . '</span>';
}

function badge_bloqueo(mixed $blocked): string
{
    return valor_bool($blocked)
        ? '<span class="status-badge status-cancelled"><i class="bi bi-lock-fill" aria-hidden="true"></i>Bloqueado</span>'
        : '<span class="status-badge status-active"><i class="bi bi-shield-check" aria-hidden="true"></i>Activo</span>';
}

function turno_normalizado(string $turno): string
{
    $t = mb_strtolower(trim($turno), 'UTF-8');
    if (str_contains($t, 'mañ') || str_contains($t, 'man')) {
        return 'Mañana';
    }
    if (str_contains($t, 'tard')) {
        return 'Tarde';
    }
    if (str_contains($t, 'noch')) {
        return 'Noche';
    }

    return $turno;
}

function turno_info(string $turno): ?array
{
    $norm = turno_normalizado($turno);
    $info = TURNOS_SECCION[$norm] ?? null;

    if ($info === null) {
        return null;
    }

    $info['label'] = rango_horario($info['inicio'], $info['fin']);

    return $info;
}

function badge_turno(string $turno): string
{
    $norm = turno_normalizado($turno);
    $class = match ($norm) {
        'Mañana' => 'shift-badge shift-manana',
        'Tarde'  => 'shift-badge shift-tarde',
        'Noche'  => 'shift-badge shift-noche',
        default  => 'shift-badge',
    };

    return '<span class="' . $class . '">' . e($norm) . '</span>';
}

function badge_null(?string $label = null): string
{
    $text = $label !== null && $label !== '' ? $label : 'Sin reserva / NULL';

    return '<span class="null-badge">' . e($text) . '</span>';
}

function resaltar_sql(string $sql): string
{
    $safe = htmlspecialchars(trim($sql), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $safe = preg_replace(
        '/\b(INNER\s+JOIN|LEFT\s+JOIN|RIGHT\s+JOIN|CROSS\s+JOIN)\b/i',
        '<span class="sql-join">$1</span>',
        $safe
    );

    $safe = preg_replace(
        '/\b(ON)\b/i',
        '<span class="sql-on">$1</span>',
        $safe
    );

    $safe = preg_replace(
        '/\b(SELECT|FROM|WHERE|ORDER\s+BY|GROUP\s+BY|LIMIT|AS|AND|OR|CONCAT|DESC|ASC|CASE|WHEN|THEN|ELSE|END|IS|NULL)\b/i',
        '<span class="sql-kw">$1</span>',
        $safe
    );

    return $safe;
}

function normalizar_identificador(string $value): string
{
    $clean = trim(preg_replace('/[<>\'"`;]/', '', $value) ?? $value);

    if (preg_match('/^[VvEe]\s*-?\s*([0-9]{6,9})$/', $clean, $matches) === 1) {
        return $matches[1];
    }

    // Normalizar teléfono venezolano con guiones, espacios o prefijo +58 (ej. +58 414-1234567 -> 04141234567)
    $digitsOnly = preg_replace('/[\s\-().]+/', '', $clean) ?? $clean;
    if (preg_match('/^\+?58(412|414|424|416|426)([0-9]{7})$/', $digitsOnly, $phoneMatches) === 1) {
        return '0' . $phoneMatches[1] . $phoneMatches[2];
    }
    if (preg_match('/^(0412|0414|0424|0416|0426)([0-9]{7})$/', $digitsOnly) === 1) {
        return $digitsOnly;
    }

    return $clean;
}

function mask_email(?string $email): string
{
    $email = trim((string) $email);
    if ($email === '' || !str_contains($email, '@')) {
        return '';
    }

    [$local, $domain] = explode('@', $email, 2);
    $visible = mb_substr($local, 0, 2, 'UTF-8');

    return $visible . str_repeat('•', max(3, mb_strlen($local, 'UTF-8') - 2)) . '@' . $domain;
}

function mask_phone(?string $phone): string
{
    $digits = preg_replace('/[^0-9]/', '', trim((string) $phone)) ?? '';
    if (strlen($digits) < 7) {
        return '';
    }

    $prefix = substr($digits, 0, 4);
    $suffix = substr($digits, -3);
    $hidden = max(3, strlen($digits) - 7);

    return $prefix . str_repeat('•', $hidden) . $suffix;
}

function codigo_verificacion_valido(string $code): bool
{
    return preg_match('/^[0-9]{6}$/', trim($code)) === 1;
}

function password_valida(string $password): bool
{
    $len = mb_strlen($password);

    return $len >= 6
        && $len <= 64
        && preg_match('/[a-zA-ZáéíóúÁÉÍÓÚñÑ]/u', $password) === 1
        && preg_match('/[0-9]/', $password) === 1;
}

function email_valido(string $email): bool
{
    $email = trim($email);

    return mb_strlen($email) >= 6
        && mb_strlen($email) <= 100
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function cedula_valida(string $cedula): bool
{
    return preg_match('/^[0-9]{6,9}$/', trim($cedula)) === 1;
}

function nombre_persona_valido(string $nombre): bool
{
    return preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]{2,50}$/u', trim($nombre)) === 1;
}

function telefono_valido(string $phone): bool
{
    return preg_match('/^(0412|0414|0424|0416|0426)[0-9]{7}$/', trim($phone)) === 1;
}

function respuesta_seguridad_valida(string $respuesta): bool
{
    $len = mb_strlen(trim($respuesta));

    return $len >= 3
        && $len <= 60
        && preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s]+$/u', $respuesta) === 1;
}

function codigo_inventario_valido(string $code): bool
{
    return preg_match('/^[A-Z0-9-]{4,15}$/', trim($code)) === 1;
}

function nombre_equipo_valido(string $name): bool
{
    return preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s.\-]{3,80}$/u', trim($name)) === 1;
}

function codigo_materia_valido(string $code): bool
{
    return preg_match('/^[A-Z0-9-]{4,12}$/', trim($code)) === 1;
}

function nombre_materia_valido(string $name): bool
{
    return preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑüÜ\s\-]{4,80}$/u', trim($name)) === 1;
}

function trayecto_normalizado(string $trayecto): string
{
    $value = trim(preg_replace('/\s+/u', ' ', $trayecto) ?? $trayecto);
    $lower = mb_strtolower($value, 'UTF-8');

    $map = [
        '0' => 'Trayecto Inicial',
        'inicial' => 'Trayecto Inicial',
        'trayecto inicial' => 'Trayecto Inicial',
        '1' => 'Trayecto I',
        'i' => 'Trayecto I',
        'trayecto 1' => 'Trayecto I',
        'trayecto i' => 'Trayecto I',
        '2' => 'Trayecto II',
        'ii' => 'Trayecto II',
        'trayecto 2' => 'Trayecto II',
        'trayecto ii' => 'Trayecto II',
        '3' => 'Trayecto III',
        'iii' => 'Trayecto III',
        'trayecto 3' => 'Trayecto III',
        'trayecto iii' => 'Trayecto III',
        '4' => 'Trayecto IV',
        'iv' => 'Trayecto IV',
        'trayecto 4' => 'Trayecto IV',
        'trayecto iv' => 'Trayecto IV',
    ];

    return $map[$lower] ?? $value;
}

function trayecto_valido(string $trayecto): bool
{
    return in_array(trayecto_normalizado($trayecto), TRAYECTOS_ACADEMICOS, true);
}

function codigo_seccion_valido(string $code): bool
{
    return preg_match('/^[A-Z0-9-]{4,12}$/', trim($code)) === 1;
}

function es_error_duplicado(Throwable $error): bool
{
    $message = mb_strtolower($error->getMessage());

    return in_array((string) $error->getCode(), ['23505', '23000'], true)
        && (str_contains($message, 'duplicate') || str_contains($message, 'unique') || str_contains($message, 'llave duplicada'));
}

function es_error_llave_foranea(Throwable $error): bool
{
    $message = mb_strtolower($error->getMessage());

    return (string) $error->getCode() === '23503'
        || str_contains($message, 'foreign key')
        || str_contains($message, 'llave foránea');
}

function registrar_error(Throwable $error, string $context = ''): void
{
    $prefix = $context !== '' ? '[' . $context . '] ' : '';
    error_log($prefix . $error->getMessage() . ' @ ' . $error->getFile() . ':' . $error->getLine());
}

function es_peticion_local(): bool
{
    if (PHP_SAPI === 'cli') {
        return true;
    }

    if (defined('APP_IS_SERVERLESS') && APP_IS_SERVERLESS) {
        return false;
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return in_array($ip, ['127.0.0.1', '::1'], true);
}

function es_peticion_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));

    return $proto === 'https';
}

function selected_attr(mixed $value, mixed $expected): string
{
    return (string) $value === (string) $expected ? ' selected' : '';
}

function limpiar_texto(mixed $value, int $maxLength = 255): string
{
    return mb_substr(trim((string) $value), 0, $maxLength);
}

function limpiar_filtros_reserva(array $source): array
{
    $keys = ['cedula', 'nombre', 'categoria', 'materia', 'dia', 'seccion', 'estado'];

    $filters = [];
    foreach ($keys as $key) {
        $filters[$key] = limpiar_texto($source[$key] ?? '', 100);
    }

    return $filters;
}

function filtros_activos(array $filters): bool
{
    foreach ($filters as $value) {
        if ((string) $value !== '') {
            return true;
        }
    }

    return false;
}

function query_con_engine_actual(array $overrides = []): string
{
    $params = $_GET;
    unset($params['engine']);
    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }
    }

    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $query = http_build_query($params);

    return $script . ($query !== '' ? '?' . $query : '');
}
