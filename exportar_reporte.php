<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/ReportService.php';

RolePolicy::requirePermission(
    'reportes.ver',
    'index.php',
    'No tiene permisos para exportar reportes.'
);

$tab = ReportService::normalizeTab((string) ($_GET['tab'] ?? 'inner'));
$formato = strtolower(trim((string) ($_GET['formato'] ?? 'pdf')));
$search = (string) ($_GET['q'] ?? '');
$matchMode = (string) ($_GET['coincidencia'] ?? 'todos');

if (!in_array($formato, ['pdf', 'xlsx'], true)) {
    flash('danger', 'Formato de exportación no válido.');
    redirect('joins.php?tab=' . urlencode($tab));
}

try {
    $user = current_user();
    $report = ReportService::buildReport($tab, $search, $matchMode, null, $user);
    $context = [
        'generated_at' => date('d/m/Y ') . hora_corta(date('H:i:s')),
        'generated_by' => nombre_completo($user),
        'role_label' => (string) ($user['nombre_rol'] ?? $user['rol'] ?? ''),
        'include_engine' => RolePolicy::can('sistema.infraestructura'),
        'theme_color' => theme_color(),
    ];

    $slug = (string) ($report['meta']['slug'] ?? $tab);
    $stamp = date('Ymd_Hi');

    if ($formato === 'pdf') {
        $binary = ReportService::renderPdf($report, $context);
        $mime = 'application/pdf';
        $filename = "ubv_lab_{$slug}_{$stamp}.pdf";
    } else {
        $binary = ReportService::renderXlsx($report, $context);
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $filename = "ubv_lab_{$slug}_{$stamp}.xlsx";
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($binary));
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');

    echo $binary;
    exit;
} catch (Throwable $exception) {
    registrar_error($exception, 'exportar_reporte');
    flash('danger', 'No fue posible generar el archivo del reporte. Intente nuevamente.');
    redirect('joins.php?tab=' . urlencode($tab));
}
