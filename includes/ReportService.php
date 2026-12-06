<?php
declare(strict_types=1);

require_once __DIR__ . '/PortalRepository.php';

/**
 * ReportService - Módulo profundo para consulta, filtrado y exportación
 * de reportes del sistema (Vista HTML/Impresión, PDF 1.4 y Excel .xlsx nativo).
 */
final class ReportService
{
    private const PDF_PAGE_W = 841.89; // A4 Horizontal (pt)
    private const PDF_PAGE_H = 595.28;
    private const PDF_MARGIN_X = 28.0;
    private const PDF_MARGIN_TOP = 26.0;
    private const PDF_MARGIN_BOTTOM = 34.0;

    public static function tabs(): array
    {
        return [
            'inner' => [
                'label' => 'Reservas Efectivas',
                'subtitle' => 'Alumnos con equipos asignados',
                'badge' => 'INNER JOIN',
                'icon' => 'bi-check2-all',
                'color' => 'text-primary',
                'has_nulls' => false,
                'slug' => 'reservas_efectivas',
                'sheet_name' => 'Reservas Efectivas',
            ],
            'left' => [
                'label' => 'Actividad de Usuarios',
                'subtitle' => 'Historial y usuarios inactivos',
                'badge' => 'LEFT JOIN',
                'icon' => 'bi-people',
                'color' => 'text-indigo',
                'has_nulls' => true,
                'filter_label' => 'Filtrar por actividad',
                'filter_all' => 'Todos los usuarios',
                'filter_matched' => 'Con reservas realizadas',
                'filter_unmatched' => 'Sin reservas (Inactivos)',
                'slug' => 'actividad_usuarios',
                'sheet_name' => 'Actividad de Usuarios',
            ],
            'right' => [
                'label' => 'Uso de Inventario',
                'subtitle' => 'Equipos en uso vs disponibles',
                'badge' => 'RIGHT JOIN',
                'icon' => 'bi-pc-display',
                'color' => 'text-emerald',
                'has_nulls' => true,
                'filter_label' => 'Estado de asignación',
                'filter_all' => 'Todos los equipos',
                'filter_matched' => 'Equipos reservados',
                'filter_unmatched' => 'Sin reservas (Disponibles)',
                'slug' => 'uso_inventario',
                'sheet_name' => 'Uso de Inventario',
            ],
            'cross' => [
                'label' => 'Programación Semanal',
                'subtitle' => 'Cruce de turnos y días lectivos',
                'badge' => 'CROSS JOIN',
                'icon' => 'bi-calendar-week',
                'color' => 'text-amber',
                'has_nulls' => false,
                'slug' => 'programacion_semanal',
                'sheet_name' => 'Programacion Semanal',
            ],
        ];
    }

    public static function columnLabels(): array
    {
        return [
            'id_reserva' => 'N.º Reserva',
            'cedula' => 'Cédula',
            'nombre_usuario' => 'Usuario',
            'correo' => 'Correo',
            'codigo_inventario' => 'Código',
            'nombre_equipo' => 'Equipo',
            'categoria' => 'Categoría',
            'nombre_categoria' => 'Categoría',
            'nombre_materia' => 'Materia',
            'dia' => 'Día',
            'nombre_dia' => 'Día',
            'codigo_seccion' => 'Sección',
            'turno' => 'Turno',
            'hora_inicio' => 'Inicio',
            'hora_fin' => 'Fin',
            'estado_reserva' => 'Estado reserva',
            'estado_equipo' => 'Estado equipo',
        ];
    }

    public static function normalizeTab(string $tab): string
    {
        $tabs = self::tabs();

        return isset($tabs[$tab]) ? $tab : 'inner';
    }

    public static function buildReport(
        string $tab,
        string $search = '',
        string $matchMode = 'todos',
        ?string $engine = null,
        ?array $actor = null
    ): array {
        $actor ??= current_user();
        $tab = self::normalizeTab($tab);
        $tabs = self::tabs();
        $meta = $tabs[$tab];
        $labels = self::columnLabels();

        $search = limpiar_texto($search, 60);
        if (!in_array($matchMode, ['todos', 'con_coincidencia', 'sin_coincidencia'], true)) {
            $matchMode = 'todos';
        }
        if (empty($meta['has_nulls'])) {
            $matchMode = 'todos';
        }

        $repository = new PortalRepository($engine);
        ReservationService::sincronizarSiCorresponde($repository->engine(), 30);
        $sql = $repository->joinSql($tab, $actor);
        $allRows = $repository->joinRows($tab, $actor);
        $columns = $allRows !== [] ? array_keys($allRows[0]) : [];
        $headers = array_map(
            static fn (string $col): string => $labels[$col] ?? ucfirst(str_replace('_', ' ', $col)),
            $columns
        );

        $searchLower = mb_strtolower($search, 'UTF-8');
        $filteredRows = [];
        $formattedRows = [];

        foreach ($allRows as $row) {
            $isUnmatched = !empty($meta['has_nulls'])
                && array_key_exists('id_reserva', $row)
                && $row['id_reserva'] === null;

            if ($matchMode === 'con_coincidencia' && $isUnmatched) {
                continue;
            }
            if ($matchMode === 'sin_coincidencia' && !$isUnmatched) {
                continue;
            }

            if ($searchLower !== '') {
                $haystack = mb_strtolower(
                    implode(' ', array_filter(array_map(static fn ($v): string => (string) $v, $row))),
                    'UTF-8'
                );
                if (!str_contains($haystack, $searchLower)) {
                    continue;
                }
            }

            $filteredRows[] = $row;

            $formatted = [];
            foreach ($columns as $column) {
                $formatted[$column] = self::formatCell($column, $row[$column] ?? null);
            }
            $formattedRows[] = $formatted;
        }

        $filterParts = [];
        if ($search !== '') {
            $filterParts[] = 'Búsqueda: "' . $search . '"';
        }
        if ($matchMode === 'con_coincidencia') {
            $filterParts[] = (string) ($meta['filter_matched'] ?? 'Con coincidencia');
        } elseif ($matchMode === 'sin_coincidencia') {
            $filterParts[] = (string) ($meta['filter_unmatched'] ?? 'Sin coincidencia');
        }

        return [
            'tab' => $tab,
            'meta' => $meta,
            'sql' => $sql,
            'engine_label' => $repository->engineLabel(),
            'columns' => $columns,
            'headers' => $headers,
            'rows' => $filteredRows,
            'formatted_rows' => $formattedRows,
            'total_all' => count($allRows),
            'total_filtered' => count($filteredRows),
            'search' => $search,
            'match_mode' => $matchMode,
            'filters_summary' => $filterParts !== [] ? implode(' · ', $filterParts) : 'Sin filtros (todos los registros)',
        ];
    }

    public static function formatCell(string $column, mixed $value): array
    {
        if ($value === null) {
            $isCategory = $column === 'categoria' || $column === 'nombre_categoria';
            return [
                'text' => $isCategory ? 'Sin categoría / NULL' : 'Sin reserva / NULL',
                'is_null' => true,
                'is_code' => false,
                'status' => '',
            ];
        }

        if ($column === 'id_reserva') {
            return [
                'text' => '#' . (int) $value,
                'is_null' => false,
                'is_code' => true,
                'status' => '',
            ];
        }

        if ($column === 'cedula' || $column === 'codigo_inventario' || $column === 'codigo_seccion') {
            return [
                'text' => (string) $value,
                'is_null' => false,
                'is_code' => true,
                'status' => '',
            ];
        }

        if ($column === 'hora_inicio' || $column === 'hora_fin') {
            return [
                'text' => hora_corta((string) $value),
                'is_null' => false,
                'is_code' => true,
                'status' => '',
            ];
        }

        $text = (string) $value;
        $status = '';
        if ($column === 'estado_reserva' || $column === 'estado_equipo') {
            $status = $text;
        }

        return [
            'text' => $text,
            'is_null' => false,
            'is_code' => false,
            'status' => $status,
        ];
    }

    /* ============================================================
       EXPORTACIÓN A PDF 1.4 NATIVO (A4 HORIZONTAL, MULTIPÁGINA)
       ============================================================ */

    public static function renderPdf(array $report, array $context = []): string
    {
        $title = (string) ($report['meta']['label'] ?? 'Reporte');
        $subtitle = (string) ($report['meta']['subtitle'] ?? '');
        $badge = (string) ($report['meta']['badge'] ?? '');
        $columns = $report['columns'] ?? [];
        $headers = $report['headers'] ?? [];
        $formattedRows = $report['formatted_rows'] ?? [];
        $totalFiltered = (int) ($report['total_filtered'] ?? count($formattedRows));
        $filtersSummary = (string) ($report['filters_summary'] ?? 'Sin filtros');

        $generatedAt = (string) ($context['generated_at'] ?? date('d/m/Y ') . hora_corta(date('H:i:s')));
        $generatedBy = (string) ($context['generated_by'] ?? 'Usuario');
        $roleLabel = (string) ($context['role_label'] ?? '');
        $includeEngine = !empty($context['include_engine']);
        $engineLabel = (string) ($report['engine_label'] ?? 'MySQL');
        $accentHex = (string) ($context['theme_color'] ?? DEFAULT_THEME_COLOR);
        [$ar, $ag, $ab] = self::hexToPdfRgb($accentHex);

        $usableW = self::PDF_PAGE_W - (2 * self::PDF_MARGIN_X);
        $colWidths = self::computePdfColumnWidths($columns, $headers, $formattedRows, $usableW);

        $headerBlockH = 82.0;
        $tableHeadH = 22.0;
        $lineH = 10.5;
        $cellPadX = 5.0;
        $cellPadY = 4.5;
        $fontSize = count($columns) >= 10 ? 7.4 : 8.2;
        $headFontSize = count($columns) >= 10 ? 7.2 : 8.0;
        $minCursorY = self::PDF_MARGIN_BOTTOM + 16.0;

        $metaParts = [
            'Emitido: ' . $generatedAt,
            'Por: ' . $generatedBy . ($roleLabel !== '' ? ' (' . $roleLabel . ')' : ''),
            'Filtros: ' . $filtersSummary,
            'Registros: ' . $totalFiltered,
        ];
        if ($includeEngine) {
            $metaParts[] = 'Motor: ' . $engineLabel;
        }
        $metaLine = implode('   |   ', $metaParts);

        $pages = [];
        $currentStream = '';
        $cursorY = 0.0;

        $drawPageHeader = static function () use (
            &$currentStream,
            &$cursorY,
            $usableW,
            $ar,
            $ag,
            $ab,
            $title,
            $subtitle,
            $badge,
            $metaLine,
            $columns,
            $headers,
            $colWidths,
            $tableHeadH,
            $headFontSize,
            $cellPadX
        ): void {
            $left = self::PDF_MARGIN_X;
            $topY = self::PDF_PAGE_H - self::PDF_MARGIN_TOP;

            // Franja superior de color corporativo
            $currentStream .= sprintf(
                "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n",
                $ar,
                $ag,
                $ab,
                $left,
                $topY - 4.0,
                $usableW,
                4.0
            );

            // Cabecera institucional
            $currentStream .= "0.06 0.09 0.16 rg\n";
            $currentStream .= sprintf(
                "BT /F2 13 Tf %.2F %.2F Td (%s) Tj ET\n",
                $left,
                $topY - 22.0,
                self::pdfEscape(APP_NAME . ' · ' . APP_SUBTITLE)
            );
            $currentStream .= "0.39 0.45 0.55 rg\n";
            $currentStream .= sprintf(
                "BT /F1 8.5 Tf %.2F %.2F Td (%s) Tj ET\n",
                $left,
                $topY - 34.0,
                self::pdfEscape(APP_INSTITUTION)
            );

            // Título del reporte alineado a la derecha
            $rightTitle = $title . ($badge !== '' ? ' [' . $badge . ']' : '');
            $rightTitleW = self::measurePdfText($rightTitle, 11.5, true);
            $currentStream .= "0.06 0.09 0.16 rg\n";
            $currentStream .= sprintf(
                "BT /F2 11.5 Tf %.2F %.2F Td (%s) Tj ET\n",
                $left + $usableW - $rightTitleW,
                $topY - 22.0,
                self::pdfEscape($rightTitle)
            );
            if ($subtitle !== '') {
                $subW = self::measurePdfText($subtitle, 8.2, false);
                $currentStream .= "0.39 0.45 0.55 rg\n";
                $currentStream .= sprintf(
                    "BT /F1 8.2 Tf %.2F %.2F Td (%s) Tj ET\n",
                    $left + $usableW - $subW,
                    $topY - 34.0,
                    self::pdfEscape($subtitle)
                );
            }

            // Caja de metadatos
            $metaBoxY = $topY - 58.0;
            $currentStream .= sprintf(
                "0.96 0.97 0.98 rg %.2F %.2F %.2F %.2F re f\n",
                $left,
                $metaBoxY,
                $usableW,
                18.0
            );
            $currentStream .= sprintf(
                "0.85 0.88 0.92 RG 0.5 w %.2F %.2F %.2F %.2F re S\n",
                $left,
                $metaBoxY,
                $usableW,
                18.0
            );

            $clippedMeta = self::truncatePdfText($metaLine, $usableW - 14.0, 7.6, false);
            $currentStream .= "0.20 0.25 0.33 rg\n";
            $currentStream .= sprintf(
                "BT /F1 7.6 Tf %.2F %.2F Td (%s) Tj ET\n",
                $left + 7.0,
                $metaBoxY + 6.0,
                self::pdfEscape($clippedMeta)
            );

            $cursorY = $metaBoxY - 8.0;

            if ($columns === []) {
                return;
            }

            // Encabezado de tabla
            $headBottomY = $cursorY - $tableHeadH;
            $currentStream .= sprintf(
                "0.11 0.15 0.23 rg %.2F %.2F %.2F %.2F re f\n",
                $left,
                $headBottomY,
                $usableW,
                $tableHeadH
            );

            $x = $left;
            foreach ($headers as $idx => $headerText) {
                $w = $colWidths[$idx];
                $label = self::truncatePdfText($headerText, $w - ($cellPadX * 2), $headFontSize, true);
                $currentStream .= "1 1 1 rg\n";
                $currentStream .= sprintf(
                    "BT /F2 %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
                    $headFontSize,
                    $x + $cellPadX,
                    $headBottomY + (($tableHeadH - $headFontSize) / 2.0) + 1.2,
                    self::pdfEscape($label)
                );
                $x += $w;
            }

            $cursorY = $headBottomY;
        };

        $startNewPage = static function () use (&$pages, &$currentStream, $drawPageHeader): void {
            if ($currentStream !== '') {
                $pages[] = $currentStream;
            }
            $currentStream = '';
            $drawPageHeader();
        };

        $startNewPage();

        if ($formattedRows === []) {
            $emptyBoxH = 38.0;
            $emptyY = $cursorY - $emptyBoxH;
            $currentStream .= sprintf(
                "0.97 0.98 0.99 rg %.2F %.2F %.2F %.2F re f\n",
                self::PDF_MARGIN_X,
                $emptyY,
                $usableW,
                $emptyBoxH
            );
            $currentStream .= sprintf(
                "0.82 0.85 0.90 RG 0.5 w %.2F %.2F %.2F %.2F re S\n",
                self::PDF_MARGIN_X,
                $emptyY,
                $usableW,
                $emptyBoxH
            );
            $msg = 'No se encontraron registros para este reporte con los filtros aplicados.';
            $msgW = self::measurePdfText($msg, 9.0, false);
            $currentStream .= "0.42 0.48 0.56 rg\n";
            $currentStream .= sprintf(
                "BT /F3 9 Tf %.2F %.2F Td (%s) Tj ET\n",
                self::PDF_MARGIN_X + (($usableW - $msgW) / 2.0),
                $emptyY + 15.0,
                self::pdfEscape($msg)
            );
        } else {
            foreach ($formattedRows as $rowIndex => $row) {
                $wrappedCells = [];
                $maxLines = 1;

                foreach ($columns as $idx => $col) {
                    $cell = $row[$col];
                    $cellW = max(12.0, $colWidths[$idx] - ($cellPadX * 2));
                    $lines = self::wrapPdfText((string) $cell['text'], $cellW, $fontSize, !empty($cell['is_code']));
                    if (count($lines) > 3) {
                        $lines = array_slice($lines, 0, 3);
                        $lines[2] = self::truncatePdfText($lines[2] . '…', $cellW, $fontSize, !empty($cell['is_code']));
                    }
                    $wrappedCells[$idx] = $lines;
                    if (count($lines) > $maxLines) {
                        $maxLines = count($lines);
                    }
                }

                $rowH = max(18.0, ($maxLines * $lineH) + ($cellPadY * 2));
                if (($cursorY - $rowH) < $minCursorY) {
                    $startNewPage();
                }

                $rowBottomY = $cursorY - $rowH;
                $isZebra = ($rowIndex % 2) === 1;

                // Fondo de fila
                if ($isZebra) {
                    $currentStream .= sprintf(
                        "0.972 0.980 0.988 rg %.2F %.2F %.2F %.2F re f\n",
                        self::PDF_MARGIN_X,
                        $rowBottomY,
                        $usableW,
                        $rowH
                    );
                }

                // Bordes de fila y celdas
                $currentStream .= "0.85 0.88 0.92 RG 0.45 w\n";
                $currentStream .= sprintf(
                    "%.2F %.2F %.2F %.2F re S\n",
                    self::PDF_MARGIN_X,
                    $rowBottomY,
                    $usableW,
                    $rowH
                );

                $x = self::PDF_MARGIN_X;
                foreach ($columns as $idx => $col) {
                    $w = $colWidths[$idx];
                    $cell = $row[$col];
                    $lines = $wrappedCells[$idx];

                    if ($idx > 0) {
                        $currentStream .= sprintf(
                            "0.90 0.92 0.95 RG 0.35 w %.2F %.2F m %.2F %.2F l S\n",
                            $x,
                            $rowBottomY,
                            $x,
                            $cursorY
                        );
                    }

                    // Color y fuente por tipo de dato
                    $fontKey = '/F1';
                    $rgb = '0.12 0.16 0.23';
                    if (!empty($cell['is_null'])) {
                        $fontKey = '/F3';
                        $rgb = '0.48 0.53 0.60';
                    } elseif (!empty($cell['is_code'])) {
                        $fontKey = '/F2';
                        $rgb = '0.07 0.10 0.18';
                    } elseif ($cell['status'] !== '') {
                        $fontKey = '/F2';
                        $rgb = match ($cell['status']) {
                            'Activa', 'Disponible' => '0.04 0.52 0.36',
                            'En uso' => '0.15 0.39 0.82',
                            'Mantenimiento' => '0.72 0.43 0.04',
                            'Cancelada', 'Fuera de servicio' => '0.78 0.15 0.15',
                            default => '0.35 0.40 0.48',
                        };
                    }

                    $currentStream .= "{$rgb} rg\n";
                    $textStartY = $cursorY - $cellPadY - $fontSize;
                    foreach ($lines as $lineIdx => $lineText) {
                        $yLine = $textStartY - ($lineIdx * $lineH);
                        $currentStream .= sprintf(
                            "BT %s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
                            $fontKey,
                            $fontSize,
                            $x + $cellPadX,
                            $yLine,
                            self::pdfEscape($lineText)
                        );
                    }

                    $x += $w;
                }

                $cursorY = $rowBottomY;
            }
        }

        if ($currentStream !== '') {
            $pages[] = $currentStream;
        }

        // Agregar pie de página con "Página X de Y" a cada página
        $totalPages = count($pages);
        $footerY = self::PDF_MARGIN_BOTTOM - 14.0;
        foreach ($pages as $i => &$pageStream) {
            $pageNum = $i + 1;
            $pageStream .= sprintf(
                "0.82 0.85 0.90 RG 0.5 w %.2F %.2F m %.2F %.2F l S\n",
                self::PDF_MARGIN_X,
                $footerY + 11.0,
                self::PDF_PAGE_W - self::PDF_MARGIN_X,
                $footerY + 11.0
            );
            $pageStream .= "0.45 0.50 0.58 rg\n";
            $leftFoot = APP_NAME . ' · ' . APP_INSTITUTION . ' · Documento generado automáticamente';
            $rightFoot = "Página {$pageNum} de {$totalPages}";
            $rightFootW = self::measurePdfText($rightFoot, 7.8, true);

            $pageStream .= sprintf(
                "BT /F1 7.8 Tf %.2F %.2F Td (%s) Tj ET\n",
                self::PDF_MARGIN_X,
                $footerY,
                self::pdfEscape($leftFoot)
            );
            $pageStream .= sprintf(
                "BT /F2 7.8 Tf %.2F %.2F Td (%s) Tj ET\n",
                self::PDF_PAGE_W - self::PDF_MARGIN_X - $rightFootW,
                $footerY,
                self::pdfEscape($rightFoot)
            );
        }
        unset($pageStream);

        return self::assemblePdfDocument($pages, $title);
    }

    private static function assemblePdfDocument(array $pageStreams, string $title): string
    {
        $objects = [];
        // 1: Catalog, 2: Pages, 3: F1 Helvetica, 4: F2 Helvetica-Bold, 5: F3 Helvetica-Oblique, 6: Info
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>';
        $objects[6] = sprintf(
            '<< /Title (%s) /Author (%s) /Creator (%s) /Producer (%s) >>',
            self::pdfEscape(APP_NAME . ' - ' . $title),
            self::pdfEscape(APP_INSTITUTION),
            self::pdfEscape(APP_NAME),
            self::pdfEscape('UBV Lab ReportExporter')
        );

        $pageRefs = [];
        $nextId = 7;

        foreach ($pageStreams as $stream) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $compressed = gzcompress($stream, 6);

            $objects[$contentId] = sprintf(
                "<< /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream",
                strlen($compressed),
                $compressed
            );

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents %d 0 R >>',
                self::PDF_PAGE_W,
                self::PDF_PAGE_H,
                $contentId
            );

            $pageRefs[] = $pageId . ' 0 R';
        }

        $objects[2] = sprintf(
            '<< /Type /Pages /Kids [%s] /Count %d >>',
            implode(' ', $pageRefs),
            count($pageRefs)
        );
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjects = count($objects) + 1;

        $pdf .= "xref\n0 {$totalObjects}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id < $totalObjects; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= sprintf(
            "trailer\n<< /Size %d /Root 1 0 R /Info 6 0 R >>\nstartxref\n%d\n%%%%EOF\n",
            $totalObjects,
            $xrefOffset
        );

        return $pdf;
    }

    private static function computePdfColumnWidths(array $columns, array $headers, array $formattedRows, float $usableW): array
    {
        $count = count($columns);
        if ($count === 0) {
            return [];
        }

        $weights = [];
        foreach ($columns as $idx => $col) {
            $maxLen = max(6, mb_strlen((string) ($headers[$idx] ?? $col), 'UTF-8'));
            $sampleCount = 0;
            foreach ($formattedRows as $row) {
                $len = mb_strlen((string) ($row[$col]['text'] ?? ''), 'UTF-8');
                if ($len > $maxLen) {
                    $maxLen = $len;
                }
                if (++$sampleCount >= 60) {
                    break;
                }
            }

            // Cap razonable por columna para mantener balance visual
            $capped = match ($col) {
                'id_reserva' => min($maxLen, 10),
                'cedula', 'codigo_inventario', 'codigo_seccion', 'hora_inicio', 'hora_fin', 'dia', 'nombre_dia', 'turno' => min($maxLen, 13),
                'estado_reserva', 'estado_equipo' => min($maxLen, 16),
                'correo' => min($maxLen, 28),
                default => min($maxLen, 24),
            };
            $weights[$idx] = max(6.0, (float) $capped);
        }

        $totalWeight = array_sum($weights);
        $widths = [];
        $minW = $count >= 10 ? 44.0 : 56.0;

        foreach ($weights as $idx => $weight) {
            $widths[$idx] = max($minW, ($weight / $totalWeight) * $usableW);
        }

        // Normalizar exactamente al ancho útil
        $sumW = array_sum($widths);
        $scale = $usableW / $sumW;
        foreach ($widths as $idx => $w) {
            $widths[$idx] = round($w * $scale, 2);
        }

        // Ajustar residuo de redondeo en la última columna
        $diff = round($usableW - array_sum($widths), 2);
        $widths[$count - 1] += $diff;

        return $widths;
    }

    private static function measurePdfText(string $text, float $fontSize, bool $bold = false): float
    {
        $len = mb_strlen($text, 'UTF-8');
        $narrow = preg_match_all('/[iIljtf1.,:;\'|\!\s\-]/u', $text) ?: 0;
        $wide = preg_match_all('/[WMQ@#%&]/u', $text) ?: 0;
        $normal = max(0, $len - $narrow - $wide);

        $factor = $bold ? 1.05 : 1.0;

        return (($narrow * 0.30) + ($normal * 0.53) + ($wide * 0.80)) * $fontSize * $factor;
    }

    private static function truncatePdfText(string $text, float $maxWidth, float $fontSize, bool $bold = false): string
    {
        if (self::measurePdfText($text, $fontSize, $bold) <= $maxWidth) {
            return $text;
        }

        $ellipsis = '...';
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';

        foreach ($chars as $ch) {
            if (self::measurePdfText($out . $ch . $ellipsis, $fontSize, $bold) > $maxWidth) {
                break;
            }
            $out .= $ch;
        }

        return rtrim($out) . $ellipsis;
    }

    private static function wrapPdfText(string $text, float $maxWidth, float $fontSize, bool $bold = false): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($text === '') {
            return [''];
        }

        if (self::measurePdfText($text, $fontSize, $bold) <= $maxWidth) {
            return [$text];
        }

        $words = explode(' ', $text);
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if (self::measurePdfText($candidate, $fontSize, $bold) <= $maxWidth) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                if (self::measurePdfText($word, $fontSize, $bold) > $maxWidth) {
                    $current = self::truncatePdfText($word, $maxWidth, $fontSize, $bold);
                } else {
                    $current = $word;
                }
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines !== [] ? $lines : [''];
    }

    private static function pdfEscape(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
    }

    private static function hexToPdfRgb(string $hex): array
    {
        $clean = color_valido($hex) ? ltrim($hex, '#') : ltrim(DEFAULT_THEME_COLOR, '#');

        return [
            round(hexdec(substr($clean, 0, 2)) / 255, 3),
            round(hexdec(substr($clean, 2, 2)) / 255, 3),
            round(hexdec(substr($clean, 4, 2)) / 255, 3),
        ];
    }

    /* ============================================================
       EXPORTACIÓN A EXCEL .XLSX (OOXML NATIVO SIN DEPENDENCIAS)
       ============================================================ */

    public static function renderXlsx(array $report, array $context = []): string
    {
        $title = (string) ($report['meta']['label'] ?? 'Reporte');
        $badge = (string) ($report['meta']['badge'] ?? '');
        $sheetName = self::sanitizeSheetName((string) ($report['meta']['sheet_name'] ?? $title));
        $columns = $report['columns'] ?? [];
        $headers = $report['headers'] ?? [];
        $formattedRows = $report['formatted_rows'] ?? [];
        $totalFiltered = (int) ($report['total_filtered'] ?? count($formattedRows));
        $filtersSummary = (string) ($report['filters_summary'] ?? 'Sin filtros');

        $generatedAt = (string) ($context['generated_at'] ?? date('d/m/Y ') . hora_corta(date('H:i:s')));
        $generatedBy = (string) ($context['generated_by'] ?? 'Usuario');
        $roleLabel = (string) ($context['role_label'] ?? '');
        $includeEngine = !empty($context['include_engine']);
        $engineLabel = (string) ($report['engine_label'] ?? 'MySQL');
        $accentHex = strtoupper(ltrim(color_valido($context['theme_color'] ?? null) ? (string) $context['theme_color'] : DEFAULT_THEME_COLOR, '#'));

        $colCount = max(1, count($columns));
        $lastColLetter = self::xlsxColLetter($colCount);

        $metaParts = [
            APP_INSTITUTION,
            'Emitido: ' . $generatedAt,
            'Por: ' . $generatedBy . ($roleLabel !== '' ? ' (' . $roleLabel . ')' : ''),
            'Filtros: ' . $filtersSummary,
            'Registros: ' . $totalFiltered,
        ];
        if ($includeEngine) {
            $metaParts[] = 'Motor: ' . $engineLabel;
        }
        $metaLine = implode('  |  ', $metaParts);

        // Calcular anchos de columna
        $colWidths = [];
        for ($i = 0; $i < $colCount; $i++) {
            $colKey = $columns[$i] ?? '';
            $maxLen = max(10, mb_strlen((string) ($headers[$i] ?? ''), 'UTF-8') + 3);
            foreach ($formattedRows as $row) {
                $len = mb_strlen((string) ($row[$colKey]['text'] ?? ''), 'UTF-8') + 3;
                if ($len > $maxLen) {
                    $maxLen = $len;
                }
            }
            $colWidths[$i + 1] = min(42, max(12, $maxLen));
        }

        $colsXml = '<cols>';
        foreach ($colWidths as $colIdx => $width) {
            $colsXml .= sprintf('<col min="%d" max="%d" width="%.2F" customWidth="1"/>', $colIdx, $colIdx, (float) $width);
        }
        $colsXml .= '</cols>';

        // Construir filas del worksheet
        $rowsXml = '';
        $titleText = APP_NAME . ' · ' . $title . ($badge !== '' ? ' (' . $badge . ')' : '');
        $rowsXml .= '<row r="1" ht="28" customHeight="1">' . self::xlsxInlineCell('A1', $titleText, 1) . '</row>';
        $rowsXml .= '<row r="2" ht="20" customHeight="1">' . self::xlsxInlineCell('A2', $metaLine, 2) . '</row>';
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';

        // Fila 4: encabezados de tabla
        $rowsXml .= '<row r="4" ht="24" customHeight="1">';
        foreach ($headers as $idx => $headerText) {
            $ref = self::xlsxColLetter($idx + 1) . '4';
            $rowsXml .= self::xlsxInlineCell($ref, $headerText, 3);
        }
        $rowsXml .= '</row>';

        $rowNum = 5;
        if ($formattedRows === []) {
            $rowsXml .= '<row r="' . $rowNum . '" ht="24" customHeight="1">'
                . self::xlsxInlineCell('A' . $rowNum, 'Sin registros para los filtros aplicados.', 8)
                . '</row>';
            $emptyMergeRow = $rowNum;
            $lastDataRow = 4;
            $rowNum++;
        } else {
            $emptyMergeRow = null;
            foreach ($formattedRows as $rIdx => $row) {
                $isOdd = ($rIdx % 2) === 1;
                $rowsXml .= '<row r="' . $rowNum . '" ht="20" customHeight="1">';
                foreach ($columns as $cIdx => $col) {
                    $cell = $row[$col];
                    $ref = self::xlsxColLetter($cIdx + 1) . $rowNum;
                    if (!empty($cell['is_null'])) {
                        $style = 8;
                    } elseif (!empty($cell['is_code'])) {
                        $style = $isOdd ? 7 : 6;
                    } else {
                        $style = $isOdd ? 5 : 4;
                    }
                    $rowsXml .= self::xlsxInlineCell($ref, (string) $cell['text'], $style);
                }
                $rowsXml .= '</row>';
                $rowNum++;
            }
            $lastDataRow = $rowNum - 1;
        }

        // Fila resumen final
        $footerRow = $rowNum + 1;
        $footerText = "Total de registros exportados: {$totalFiltered}  |  Generado por " . APP_NAME;
        $rowsXml .= '<row r="' . $footerRow . '" ht="20" customHeight="1">'
            . self::xlsxInlineCell('A' . $footerRow, $footerText, 9)
            . '</row>';

        // Celdas combinadas
        $merges = [];
        if ($colCount > 1) {
            $merges[] = "A1:{$lastColLetter}1";
            $merges[] = "A2:{$lastColLetter}2";
            if ($emptyMergeRow !== null) {
                $merges[] = "A{$emptyMergeRow}:{$lastColLetter}{$emptyMergeRow}";
            }
            $merges[] = "A{$footerRow}:{$lastColLetter}{$footerRow}";
        }

        $mergeXml = '';
        if ($merges !== []) {
            $mergeXml = '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $ref) {
                $mergeXml .= '<mergeCell ref="' . $ref . '"/>';
            }
            $mergeXml .= '</mergeCells>';
        }

        $autoFilterXml = ($columns !== [] && $lastDataRow >= 4)
            ? sprintf('<autoFilter ref="A4:%s%d"/>', $lastColLetter, $lastDataRow)
            : '';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView tabSelected="1" workbookViewId="0">'
            . '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . $colsXml
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . $autoFilterXml
            . $mergeXml
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="7">'
            . '<font><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="13"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><sz val="9"/><color rgb="FF475569"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="9"/><color rgb="FF334155"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="7">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $accentHex . '"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="3">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '<border>'
            . '<left style="thin"><color rgb="FF1E293B"/></left>'
            . '<right style="thin"><color rgb="FF1E293B"/></right>'
            . '<top style="thin"><color rgb="FF1E293B"/></top>'
            . '<bottom style="medium"><color rgb="FF0F172A"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="10">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="3" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="5" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="6" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xmlEscape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        return self::buildZip([
            '[Content_Types].xml' => $contentTypesXml,
            '_rels/.rels' => $relsXml,
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => $workbookRelsXml,
            'xl/styles.xml' => $stylesXml,
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ]);
    }

    private static function xlsxColLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    private static function xlsxInlineCell(string $ref, string $text, int $styleIndex): string
    {
        return sprintf(
            '<c r="%s" t="inlineStr" s="%d"><is><t xml:space="preserve">%s</t></is></c>',
            $ref,
            $styleIndex,
            self::xmlEscape($text)
        );
    }

    private static function xmlEscape(string $value): string
    {
        // Eliminar caracteres de control ilegales en XML 1.0
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? $value;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[\\\\\/\?\*\[\]\:]/', ' ', trim($name)) ?? 'Reporte';
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);

        return mb_substr($clean !== '' ? $clean : 'Reporte', 0, 31, 'UTF-8');
    }

    /**
     * Empaquetador ZIP PKZIP 2.0 puro en PHP usando zlib (sin requerir extensión zip).
     */
    private static function buildZip(array $files): string
    {
        $dataSection = '';
        $centralDir = '';
        $offset = 0;

        $year = max(1980, (int) date('Y'));
        $dosTime = (((int) date('H')) << 11) | (((int) date('i')) << 5) | (intdiv((int) date('s'), 2));
        $dosDate = (($year - 1980) << 9) | (((int) date('n')) << 5) | ((int) date('j'));

        foreach ($files as $filename => $content) {
            $uncompressedSize = strlen($content);
            $crc = crc32($content);
            $compressed = gzdeflate($content, 6);
            if ($compressed === false) {
                throw new RuntimeException('No fue posible comprimir el archivo Excel.');
            }
            $compressedSize = strlen($compressed);
            $nameLen = strlen($filename);

            // Local File Header
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50,
                20,
                0x0800, // UTF-8 filename flag
                8,      // Deflate
                $dosTime,
                $dosDate,
                $crc,
                $compressedSize,
                $uncompressedSize,
                $nameLen,
                0
            );

            $dataSection .= $localHeader . $filename . $compressed;

            // Central Directory Header
            $centralDir .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0x0800,
                8,
                $dosTime,
                $dosDate,
                $crc,
                $compressedSize,
                $uncompressedSize,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $filename;

            $offset += strlen($localHeader) + $nameLen + $compressedSize;
        }

        $count = count($files);
        $cdSize = strlen($centralDir);

        // End of Central Directory Record
        $endRecord = pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $count,
            $count,
            $cdSize,
            $offset,
            0
        );

        return $dataSection . $centralDir . $endRecord;
    }
}
