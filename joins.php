<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/ReportService.php';

RolePolicy::requirePermission(
    'reportes.ver',
    'index.php',
    'El módulo de Reportes está disponible únicamente para Docentes y Administradores.'
);

$canViewSql = RolePolicy::can('reportes.ver_sql');
$canViewInfra = RolePolicy::can('sistema.infraestructura');

$joinTabs = ReportService::tabs();
$activeTab = ReportService::normalizeTab((string) ($_GET['tab'] ?? 'inner'));
$currentTab = $joinTabs[$activeTab];
$columnLabels = ReportService::columnLabels();

$currentUser = current_user();
$report = ReportService::buildReport($activeTab, '', 'todos', null, $currentUser);
$sql = $report['sql'];
$rows = $report['rows'];
$displayEngine = $report['engine_label'];
$columns = $report['columns'];

$generatedAtLabel = date('d/m/Y ') . hora_corta(date('H:i:s'));
$generatedByLabel = nombre_completo($currentUser) . ' (' . trim((string) ($currentUser['nombre_rol'] ?? '')) . ')';

$pageTitle = 'Reportes';
$activeNav = 'joins';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading no-print">
    <h1>Reportes</h1>
</div>

<!-- Cabecera institucional visible únicamente al imprimir -->
<section class="print-report-header" aria-hidden="true">
    <div class="print-header-top">
        <div>
            <div class="print-brand-title"><?= e(APP_NAME) ?> · <?= e(APP_SUBTITLE) ?></div>
            <div class="print-brand-sub"><?= e(APP_INSTITUTION) ?></div>
        </div>
        <div class="print-report-title-box">
            <strong><?= e($currentTab['label']) ?></strong>
            <span><?= e($currentTab['badge']) ?> · <?= e($currentTab['subtitle'] ?? '') ?></span>
        </div>
    </div>
    <div class="print-meta-bar">
        <span><strong>Emitido:</strong> <?= e($generatedAtLabel) ?></span>
        <span><strong>Por:</strong> <?= e($generatedByLabel) ?></span>
        <span><strong>Filtros:</strong> <em id="printFiltersSummary">Sin filtros (todos los registros)</em></span>
        <span><strong>Registros:</strong> <em id="printRowsCount"><?= count($rows) ?></em></span>
        <?php if ($canViewInfra): ?>
            <span><strong>Motor:</strong> <?= e($displayEngine) ?></span>
        <?php endif; ?>
    </div>
</section>

<section class="content-card report-printable-card">
    <div class="panel-head no-print">
        <div class="module-tabs-wrapper">
            <ul class="nav entity-tabs" id="reportTabs" role="tablist">
                <?php foreach ($joinTabs as $key => $tabInfo): ?>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link entity-tab-btn<?= $activeTab === $key ? ' active' : '' ?>"
                           href="<?= e(query_con_engine_actual(['tab' => $key])) ?>"
                           <?= $activeTab === $key ? 'aria-current="page"' : '' ?>
                           title="<?= e($tabInfo['subtitle'] ?? $tabInfo['label']) ?>">
                            <i class="bi <?= e($tabInfo['icon']) ?> tab-icon" aria-hidden="true"></i>
                            <span class="tab-title"><?= e($tabInfo['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <div class="report-context-strip no-print">
        <div class="report-context-main">
            <i class="bi <?= e($currentTab['icon']) ?>" aria-hidden="true"></i>
            <strong><?= e($currentTab['label']) ?></strong>
            <?php if (!empty($currentTab['subtitle'])): ?>
                <span class="report-context-sep" aria-hidden="true">·</span>
                <span class="report-context-desc"><?= e($currentTab['subtitle']) ?></span>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if ($canViewSql): ?>
                <span class="badge-join-mini"><?= e($currentTab['badge']) ?></span>
            <?php endif; ?>
            <span class="code-chip"><?= count($rows) ?> reg.</span>
        </div>
    </div>

    <div class="filter-panel report-filter-bar d-flex flex-wrap align-items-end justify-content-between gap-3 no-print">
        <div class="report-filter-inputs d-flex flex-wrap align-items-end gap-3">
            <div class="local-search">
                <label class="form-label" for="buscarReporte">Buscar reporte</label>
                <div class="search-wrap">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input class="form-control" type="search" id="buscarReporte"
                           placeholder="Filtrar registros..." maxlength="50" autocomplete="off">
                </div>
            </div>

            <?php if ($currentTab['has_nulls']): ?>
                <div class="local-filter">
                    <label class="form-label" for="filtroCoincidencia"><?= e($currentTab['filter_label']) ?></label>
                    <select class="form-select" id="filtroCoincidencia" aria-label="<?= e($currentTab['filter_label']) ?>">
                        <option value="todos"><?= e($currentTab['filter_all']) ?></option>
                        <option value="con_coincidencia"><?= e($currentTab['filter_matched']) ?></option>
                        <option value="sin_coincidencia"><?= e($currentTab['filter_unmatched']) ?></option>
                    </select>
                </div>
            <?php endif; ?>
        </div>

        <div class="report-export-actions">
            <button class="btn btn-export btn-export-print" type="button" id="btnImprimirReporte" title="Imprimir reporte actual">
                <i class="bi bi-printer-fill" aria-hidden="true"></i>
                <span>Imprimir</span>
            </button>

            <a class="btn btn-export btn-export-pdf" id="btnExportarPdf"
               href="exportar_reporte.php?tab=<?= e($activeTab) ?>&amp;formato=pdf"
               title="Descargar reporte en formato PDF">
                <i class="bi bi-file-earmark-pdf-fill" aria-hidden="true"></i>
                <span>PDF</span>
            </a>

            <a class="btn btn-export btn-export-excel" id="btnExportarExcel"
               href="exportar_reporte.php?tab=<?= e($activeTab) ?>&amp;formato=xlsx"
               title="Descargar reporte en formato Excel (.xlsx)">
                <i class="bi bi-file-earmark-excel-fill" aria-hidden="true"></i>
                <span>Excel</span>
            </a>

            <?php if ($canViewSql): ?>
                <button class="btn btn-sql-toggle" type="button"
                        data-bs-toggle="collapse" data-bs-target="#collapseSql"
                        aria-expanded="false" aria-controls="collapseSql" id="btnToggleSql">
                    <i class="bi bi-code-slash" aria-hidden="true"></i>
                    <span id="btnToggleSqlText">Mostrar consulta</span>
                    <span class="badge-join-mini"><?= e($currentTab['badge']) ?></span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canViewSql): ?>
        <!-- Consulta SQL (oculta por defecto, exclusiva para Administrador) -->
        <div class="collapse no-print" id="collapseSql">
            <div class="p-3 border-bottom">
                <div class="sql-collapse-card">
                    <div class="sql-collapse-head">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-terminal text-info" aria-hidden="true"></i>
                            <span class="sql-collapse-title">Consulta ejecutada</span>
                            <span class="badge-join-mini"><?= e($currentTab['badge']) ?></span>
                        </div>
                    </div>
                    <pre class="sql-preview" aria-label="Consulta SQL ejecutada"><?= resaltar_sql($sql) ?></pre>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($rows === []): ?>
        <div class="empty-state">
            <i class="bi bi-clipboard-x" aria-hidden="true"></i>
            <strong>Sin registros para este reporte</strong>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table data-table align-middle" id="tablaReportes">
                <thead>
                <tr>
                    <?php foreach ($columns as $column): ?>
                        <th><?= e($columnLabels[$column] ?? ucfirst(str_replace('_', ' ', $column))) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $isUnmatched = $currentTab['has_nulls'] && array_key_exists('id_reserva', $row) && $row['id_reserva'] === null;
                    $searchText = implode(' ', array_filter(array_map(static fn ($v) => (string) $v, $row)));
                    ?>
                    <tr data-search="<?= e($searchText) ?>" data-has-null="<?= $isUnmatched ? '1' : '0' ?>">
                        <?php foreach ($columns as $column): ?>
                            <?php $value = $row[$column] ?? null; ?>
                            <td>
                                <?php if ($value === null): ?>
                                    <?php if ($column === 'categoria' || $column === 'nombre_categoria'): ?>
                                        <?= badge_null('Sin categoría / NULL') ?>
                                    <?php else: ?>
                                        <?= badge_null('Sin reserva / NULL') ?>
                                    <?php endif; ?>
                                <?php elseif ($column === 'id_reserva'): ?>
                                    <span class="code-chip">#<?= (int) $value ?></span>
                                <?php elseif ($column === 'cedula' || $column === 'codigo_inventario' || $column === 'codigo_seccion'): ?>
                                    <span class="code-chip"><?= e((string) $value) ?></span>
                                <?php elseif ($column === 'hora_inicio' || $column === 'hora_fin'): ?>
                                    <span class="time-chip"><?= e(hora_corta((string) $value)) ?></span>
                                <?php elseif ($column === 'estado_reserva'): ?>
                                    <?= badge_estado_reserva((string) $value) ?>
                                <?php elseif ($column === 'estado_equipo'): ?>
                                    <?= badge_estado_equipo((string) $value) ?>
                                <?php else: ?>
                                    <?= e((string) $value) ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <tr data-local-empty class="d-none">
                    <td colspan="<?= count($columns) ?>">
                        <div class="empty-state">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <strong>Sin coincidencias</strong>
                        </div>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="table-footer">
        <span><strong id="reportesCount"><?= count($rows) ?></strong> registros</span>
        <?php if ($canViewInfra): ?>
            <span class="engine-note no-print"><i class="bi bi-database" aria-hidden="true"></i> Lectura: <?= e($displayEngine) ?></span>
        <?php endif; ?>
    </div>
</section>

<script>
(() => {
    'use strict';

    const activeTab = <?= json_encode($activeTab) ?>;
    const searchInput = document.getElementById('buscarReporte');
    const matchFilter = document.getElementById('filtroCoincidencia');
    const countDisplay = document.getElementById('reportesCount');
    const printRowsCount = document.getElementById('printRowsCount');
    const printFiltersSummary = document.getElementById('printFiltersSummary');
    const tableBody = document.querySelector('#tablaReportes tbody');
    const sqlCollapse = document.getElementById('collapseSql');
    const toggleBtnText = document.getElementById('btnToggleSqlText');
    const btnPrint = document.getElementById('btnImprimirReporte');
    const btnPdf = document.getElementById('btnExportarPdf');
    const btnExcel = document.getElementById('btnExportarExcel');

    if (sqlCollapse && toggleBtnText) {
        sqlCollapse.addEventListener('show.bs.collapse', () => {
            toggleBtnText.textContent = 'Ocultar consulta';
        });
        sqlCollapse.addEventListener('hide.bs.collapse', () => {
            toggleBtnText.textContent = 'Mostrar consulta';
        });
    }

    const syncExportLinks = (visibleCount) => {
        const q = (searchInput?.value || '').trim();
        const mode = matchFilter?.value || 'todos';

        const buildUrl = (format) => {
            const params = new URLSearchParams();
            params.set('tab', activeTab);
            params.set('formato', format);
            if (q !== '') {
                params.set('q', q);
            }
            if (mode !== 'todos') {
                params.set('coincidencia', mode);
            }
            return `exportar_reporte.php?${params.toString()}`;
        };

        if (btnPdf) btnPdf.href = buildUrl('pdf');
        if (btnExcel) btnExcel.href = buildUrl('xlsx');

        if (printRowsCount && typeof visibleCount === 'number') {
            printRowsCount.textContent = String(visibleCount);
        }

        if (printFiltersSummary) {
            const parts = [];
            if (q !== '') parts.push(`Búsqueda: "${q}"`);
            if (matchFilter && mode !== 'todos') {
                const selectedText = matchFilter.selectedOptions[0]?.textContent?.trim();
                if (selectedText) parts.push(selectedText);
            }
            printFiltersSummary.textContent = parts.length > 0
                ? parts.join(' · ')
                : 'Sin filtros (todos los registros)';
        }
    };

    btnPrint?.addEventListener('click', () => {
        window.print();
    });

    if (!tableBody) {
        syncExportLinks(0);
        return;
    }

    const rows = Array.from(tableBody.querySelectorAll('tr[data-search]'));
    const emptyRow = tableBody.querySelector('[data-local-empty]');

    const applyFilters = () => {
        const query = (searchInput?.value || '').toLowerCase().trim();
        const mode = matchFilter?.value || 'todos';
        let visibleCount = 0;

        rows.forEach((row) => {
            const text = (row.getAttribute('data-search') || '').toLowerCase();
            const hasNull = row.getAttribute('data-has-null') === '1';

            const matchesQuery = query === '' || text.includes(query);
            let matchesMode = true;

            if (mode === 'con_coincidencia') {
                matchesMode = !hasNull;
            } else if (mode === 'sin_coincidencia') {
                matchesMode = hasNull;
            }

            if (matchesQuery && matchesMode) {
                row.classList.remove('d-none');
                visibleCount++;
            } else {
                row.classList.add('d-none');
            }
        });

        if (countDisplay) {
            countDisplay.textContent = String(visibleCount);
        }

        if (emptyRow) {
            emptyRow.classList.toggle('d-none', visibleCount > 0);
        }

        syncExportLinks(visibleCount);
    };

    searchInput?.addEventListener('input', applyFilters);
    matchFilter?.addEventListener('change', applyFilters);
    syncExportLinks(rows.length);
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
