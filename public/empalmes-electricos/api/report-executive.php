<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function pdf_text_escape(string $text): string
{
    return str_replace(
        ['\\', '(', ')'],
        ['\\\\', '\\(', '\\)'],
        $text
    );
}

function to_pdf_safe_text(string $text): string
{
    $clean = trim($text);
    if ($clean === '') {
        return '-';
    }

    $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $clean);
    if (!is_string($converted) || trim($converted) === '') {
        return preg_replace('/[^\x20-\x7E]/', '', $clean) ?? '-';
    }

    $converted = preg_replace('/\s+/', ' ', $converted) ?? $converted;
    return trim($converted) !== '' ? trim($converted) : '-';
}

/**
 * @return array<int, string>
 */
function pdf_wrap_lines(string $text, int $maxChars = 96): array
{
    $safe = to_pdf_safe_text($text);
    if ($safe === '-') {
        return ['-'];
    }

    $parts = preg_split('/\r\n|\r|\n/', $safe) ?: [$safe];
    $result = [];

    foreach ($parts as $line) {
        $line = trim((string) $line);
        if ($line === '') {
            $result[] = '';
            continue;
        }

        $words = preg_split('/\s+/', $line) ?: [$line];
        $current = '';
        foreach ($words as $word) {
            $word = trim((string) $word);
            if ($word === '') {
                continue;
            }

            $candidate = $current === '' ? $word : ($current . ' ' . $word);
            if (strlen($candidate) <= $maxChars) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $result[] = $current;
            }
            $current = $word;
        }

        if ($current !== '') {
            $result[] = $current;
        }
    }

    return $result !== [] ? $result : ['-'];
}

function pdf_truncate(string $text, int $maxChars): string
{
    $safe = to_pdf_safe_text($text);
    if ($safe === '-' || $maxChars <= 1) {
        return $safe;
    }

    if (strlen($safe) <= $maxChars) {
        return $safe;
    }

    return rtrim(substr($safe, 0, max(1, $maxChars - 3))) . '...';
}

function normalize_status_key(string $status): string
{
    $safe = strtolower(to_pdf_safe_text($status));
    $safe = str_replace(['-', '_'], ' ', $safe);
    $safe = preg_replace('/\s+/', ' ', $safe) ?? $safe;
    return trim($safe);
}

function is_truthy(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value)) {
        return $value !== 0;
    }

    $text = strtolower(trim((string) $value));
    return !in_array($text, ['', '0', 'false', 'no', 'off'], true);
}

/**
 * @return array{bytes: string, width: int, height: int}|null
 */
function read_logo_jpeg(): ?array
{
    $candidates = [
        __DIR__ . '/../assets/group-pb-logo.print.jpg',
        __DIR__ . '/../assets/group-pb-logo.jpg',
    ];

    foreach ($candidates as $path) {
        if (!is_file($path)) {
            continue;
        }

        $size = @getimagesize($path);
        if (!is_array($size)) {
            continue;
        }

        $mime = strtolower((string) ($size['mime'] ?? ''));
        if ($mime !== 'image/jpeg' && $mime !== 'image/jpg') {
            continue;
        }

        $bytes = file_get_contents($path);
        if (!is_string($bytes) || $bytes === '') {
            continue;
        }

        $width = (int) ($size[0] ?? 0);
        $height = (int) ($size[1] ?? 0);
        if ($width <= 0 || $height <= 0) {
            continue;
        }

        return [
            'bytes' => $bytes,
            'width' => $width,
            'height' => $height,
        ];
    }

    return null;
}

function pdf_set_fill(float $r, float $g, float $b): string
{
    return sprintf('%.3F %.3F %.3F rg' . "\n", $r, $g, $b);
}

function pdf_set_stroke(float $r, float $g, float $b): string
{
    return sprintf('%.3F %.3F %.3F RG' . "\n", $r, $g, $b);
}

function pdf_rect(float $x, float $y, float $w, float $h, string $mode = 'S'): string
{
    return sprintf('%.2F %.2F %.2F %.2F re %s' . "\n", $x, $y, $w, $h, $mode);
}

function pdf_line(float $x1, float $y1, float $x2, float $y2, float $width = 0.6): string
{
    return sprintf('%.2F w %.2F %.2F m %.2F %.2F l S' . "\n", $width, $x1, $y1, $x2, $y2);
}

function pdf_text(float $x, float $y, string $text, float $size = 10, float $r = 0.09, float $g = 0.17, float $b = 0.29): string
{
    $safe = to_pdf_safe_text($text);
    return "BT\n"
        . sprintf('/F1 %.2F Tf' . "\n", $size)
        . pdf_set_fill($r, $g, $b)
        . sprintf('%.2F %.2F Td' . "\n", $x, $y)
        . '(' . pdf_text_escape($safe) . ") Tj\n"
        . "ET\n";
}

/**
 * @param array<int, string> $lines
 */
function pdf_text_lines(float $x, float $y, array $lines, float $size = 9, float $lineStep = 12, float $r = 0.09, float $g = 0.17, float $b = 0.29): string
{
    $cmd = '';
    foreach ($lines as $idx => $line) {
        $cmd .= pdf_text($x, $y - ($idx * $lineStep), (string) $line, $size, $r, $g, $b);
    }
    return $cmd;
}

function build_pdf_document(string $stream, ?array $logo = null): string
{
    $pageResource = '<< /Font << /F1 4 0 R >>';
    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        5 => "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
    ];

    if (is_array($logo)) {
        $pageResource .= ' /XObject << /Im1 6 0 R >>';
        $bytes = (string) $logo['bytes'];
        $width = (int) $logo['width'];
        $height = (int) $logo['height'];
        $objects[6] = "<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "
            . strlen($bytes)
            . " >>\nstream\n"
            . $bytes
            . "\nendstream";
    }

    $pageResource .= ' >>';
    $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources ' . $pageResource . ' /Contents 5 0 R >>';

    ksort($objects);

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    $objectCount = count($objects);

    for ($i = 1; $i <= $objectCount; $i++) {
        $offsets[$i] = strlen($pdf);
        $pdf .= $i . " 0 obj\n" . (string) ($objects[$i] ?? '') . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . ($objectCount + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";

    for ($i = 1; $i <= $objectCount; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", (int) ($offsets[$i] ?? 0));
    }

    $pdf .= "trailer\n<< /Size " . ($objectCount + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

    return $pdf;
}

/**
 * @param array<int, string> $streams
 */
function build_pdf_multi_document(array $streams, ?array $logo = null): string
{
    $pageStreams = array_values(array_filter(
        $streams,
        static fn (mixed $stream): bool => is_string($stream) && $stream !== ''
    ));
    if ($pageStreams === []) {
        $pageStreams = [''];
    }

    $pageCount = count($pageStreams);
    $catalogId = 1;
    $pagesRootId = 2;
    $firstPageId = 3;
    $fontId = $firstPageId + $pageCount;
    $firstContentId = $fontId + 1;
    $logoId = $firstContentId + $pageCount;

    $objects = [];
    $objects[$catalogId] = '<< /Type /Catalog /Pages ' . $pagesRootId . ' 0 R >>';

    $kids = [];
    for ($i = 0; $i < $pageCount; $i++) {
        $kids[] = ($firstPageId + $i) . ' 0 R';
    }
    $objects[$pagesRootId] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $pageCount . ' >>';

    for ($i = 0; $i < $pageCount; $i++) {
        $pageId = $firstPageId + $i;
        $contentId = $firstContentId + $i;
        $resource = '<< /Font << /F1 ' . $fontId . ' 0 R >>';
        if (is_array($logo)) {
            $resource .= ' /XObject << /Im1 ' . $logoId . ' 0 R >>';
        }
        $resource .= ' >>';
        $objects[$pageId] = '<< /Type /Page /Parent ' . $pagesRootId . ' 0 R /MediaBox [0 0 612 792] /Resources ' . $resource . ' /Contents ' . $contentId . ' 0 R >>';
    }

    $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

    foreach ($pageStreams as $i => $stream) {
        $contentId = $firstContentId + $i;
        $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
    }

    if (is_array($logo)) {
        $bytes = (string) ($logo['bytes'] ?? '');
        $width = (int) ($logo['width'] ?? 0);
        $height = (int) ($logo['height'] ?? 0);
        if ($bytes !== '' && $width > 0 && $height > 0) {
            $objects[$logoId] = "<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "
                . strlen($bytes)
                . " >>\nstream\n"
                . $bytes
                . "\nendstream";
        }
    }

    ksort($objects);
    $maxId = max(array_keys($objects));

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    for ($id = 1; $id <= $maxId; $id++) {
        if (!array_key_exists($id, $objects)) {
            continue;
        }
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $objects[$id] . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($id = 1; $id <= $maxId; $id++) {
        if (array_key_exists($id, $offsets)) {
            $pdf .= sprintf("%010d 00000 n \n", (int) $offsets[$id]);
        } else {
            $pdf .= "0000000000 00000 f \n";
        }
    }

    $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root " . $catalogId . " 0 R >>\n";
    $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";
    return $pdf;
}

/**
 * @param array<int, string> $lines
 */
function build_simple_pdf(array $lines, ?array $logo = null): string
{
    $safeLines = [];
    foreach ($lines as $line) {
        $safeLines[] = to_pdf_safe_text($line);
    }

    $maxLines = $logo ? 42 : 52;
    if (count($safeLines) > $maxLines) {
        $safeLines = array_slice($safeLines, 0, $maxLines - 1);
        $safeLines[] = '... (resumen truncado, revisa version web para detalle completo)';
    }

    $stream = '';
    if (is_array($logo)) {
        $drawWidth = 190;
        $ratio = ((int) $logo['height']) > 0 ? ((float) $logo['width'] / (float) $logo['height']) : 3.5;
        $drawHeight = max(26, min(58, (int) round($drawWidth / max($ratio, 0.1))));
        $stream .= "q\n{$drawWidth} 0 0 {$drawHeight} 50 730 cm\n/Im1 Do\nQ\n";
    }

    $stream .= "BT\n/F1 11 Tf\n";
    $stream .= pdf_set_fill(0.09, 0.17, 0.29);
    $startY = $logo ? 690 : 780;
    $stream .= sprintf('50 %.2F Td' . "\n", $startY);
    foreach ($safeLines as $index => $line) {
        if ($index > 0) {
            $stream .= "0 -14 Td\n";
        }
        $stream .= '(' . pdf_text_escape($line) . ") Tj\n";
    }
    $stream .= "ET";

    return build_pdf_document($stream, $logo);
}

/**
 * @param array<string, mixed> $meeting
 */
function build_meeting_minute_pdf(array $meeting, ?array $logo = null): string
{
    $meetingDate = to_pdf_safe_text((string) ($meeting['meetingDate'] ?? date('Y-m-d')));
    $meetingClient = to_pdf_safe_text((string) ($meeting['meetingClient'] ?? 'Cliente no indicado'));
    $meetingTitle = to_pdf_safe_text((string) ($meeting['meetingTitle'] ?? 'Reunion de seguimiento'));
    $summary = (string) ($meeting['summary'] ?? '');
    $otherAgreements = (string) ($meeting['otherAgreements'] ?? '');
    $generalCommitments = (string) ($meeting['generalCommitments'] ?? ($meeting['commitments'] ?? ''));

    $attendees = normalize_attendees($meeting['attendees'] ?? []);
    $attendeesText = $attendees !== [] ? implode(', ', $attendees) : 'Sin asistentes registrados';

    $rawActions = is_array($meeting['actions'] ?? null) ? $meeting['actions'] : [];
    $actions = [];
    foreach ($rawActions as $row) {
        if (!is_array($row)) {
            continue;
        }
        if (!is_truthy($row['include'] ?? true)) {
            continue;
        }
        $actions[] = $row;
    }

    $left = 40.0;
    $contentW = 532.0;
    $colWidths = [52, 58, 94, 62, 155, 48, 63];
    $colLabels = ['Codigo', 'Solicitud', 'Cliente', 'Estado', 'Accion', 'Fecha', 'Resp'];
    $colX = [$left];
    $cursorX = $left;
    foreach ($colWidths as $width) {
        $cursorX += $width;
        $colX[] = $cursorX;
    }

    $rowsFirstPage = 20;
    $rowsNextPage = 27;
    $rowHFirst = 18.8;
    $rowHNext = 18.5;
    $totalActions = count($actions);
    $totalPages = 1;
    if ($totalActions > $rowsFirstPage) {
        $totalPages += (int) ceil(($totalActions - $rowsFirstPage) / $rowsNextPage);
    }

    $streams = [];
    for ($page = 1; $page <= $totalPages; $page++) {
        $isFirst = $page === 1;
        $rowsPerPage = $isFirst ? $rowsFirstPage : $rowsNextPage;
        $rowH = $isFirst ? $rowHFirst : $rowHNext;
        $headerY = $isFirst ? 596.0 : 644.0;
        $tableTitleY = $isFirst ? 628.0 : 676.0;
        $legendY = $isFirst ? 620.0 : 668.0;

        $offset = $isFirst ? 0 : ($rowsFirstPage + (($page - 2) * $rowsNextPage));
        $pageActions = array_slice($actions, $offset, $rowsPerPage);
        $pageActionCount = count($pageActions);

        $stream = '';
        $stream .= pdf_set_fill(0.05, 0.24, 0.52);
        $stream .= pdf_rect($left, 734, $contentW, 44, 'f');
        $stream .= pdf_text(
            $left + 12,
            758,
            $isFirst ? 'MINUTA EJECUTIVA DE REUNION CON CLIENTE' : 'MINUTA EJECUTIVA - CONTINUACION DE ACCIONES',
            $isFirst ? 13.2 : 12.0,
            1,
            1,
            1
        );
        $stream .= pdf_text($left + 12, 744, 'Control de Empalmes Electricos', 9, 0.89, 0.95, 1.0);

        if (is_array($logo)) {
            $drawW = 108.0;
            $ratio = ((int) ($logo['height'] ?? 0)) > 0 ? ((float) ($logo['width'] ?? 1) / (float) ($logo['height'] ?? 1)) : 3.2;
            $drawH = max(22.0, min(40.0, $drawW / max($ratio, 0.1)));
            $logoX = 612.0 - 40.0 - $drawW;
            $logoY = 736.0;
            $stream .= sprintf("q\n%.2F 0 0 %.2F %.2F %.2F cm\n/Im1 Do\nQ\n", $drawW, $drawH, $logoX, $logoY);
        }
        $stream .= pdf_text($left + 470, 744, 'Pag. ' . $page . '/' . $totalPages, 8.2, 0.87, 0.94, 1.0);

        if ($isFirst) {
            $stream .= pdf_text($left, 716, 'Fecha: ' . $meetingDate, 9.3, 0.11, 0.20, 0.34);
            $stream .= pdf_text($left + 170, 716, 'Cliente: ' . $meetingClient, 9.3, 0.11, 0.20, 0.34);
            $stream .= pdf_text($left, 704, 'Tema: ' . $meetingTitle, 9.3, 0.11, 0.20, 0.34);
            $stream .= pdf_text_lines(
                $left,
                692,
                array_slice(pdf_wrap_lines('Asistentes: ' . $attendeesText, 98), 0, 2),
                8.5,
                10.5,
                0.16,
                0.28,
                0.43
            );

            $stream .= pdf_set_fill(0.94, 0.97, 1.00);
            $stream .= pdf_rect($left, 642, $contentW, 48, 'f');
            $stream .= pdf_set_stroke(0.78, 0.86, 0.95);
            $stream .= pdf_rect($left, 642, $contentW, 48, 'S');
            $stream .= pdf_text($left + 10, 678, 'Resumen ejecutivo', 9.6, 0.10, 0.30, 0.56);
            $stream .= pdf_text_lines(
                $left + 10,
                665,
                array_slice(pdf_wrap_lines($summary !== '' ? $summary : 'Sin resumen de reunion.', 102), 0, 3),
                8.2,
                10.2,
                0.13,
                0.24,
                0.36
            );
        } else {
            $stream .= pdf_text($left, 716, 'Fecha: ' . $meetingDate . '    Cliente: ' . $meetingClient, 9.0, 0.12, 0.21, 0.35);
            $stream .= pdf_text($left, 704, 'Tema: ' . $meetingTitle . '    Asistentes: ' . pdf_truncate($attendeesText, 70), 8.5, 0.14, 0.24, 0.37);
        }

        $stream .= pdf_text($left, $tableTitleY, 'Acciones por ampliaciones abiertas', 9.4, 0.10, 0.30, 0.56);
        $stream .= pdf_set_fill(0.89, 0.97, 0.90);
        $stream .= pdf_rect($left + 248, $legendY, 10, 10, 'f');
        $stream .= pdf_set_fill(0.12, 0.44, 0.24);
        $stream .= pdf_text($left + 262, $legendY + 2, 'Factibilidad', 7.8, 0.12, 0.44, 0.24);
        $stream .= pdf_set_fill(0.88, 0.94, 1.00);
        $stream .= pdf_rect($left + 338, $legendY, 10, 10, 'f');
        $stream .= pdf_text($left + 352, $legendY + 2, 'En coordinacion', 7.8, 0.09, 0.31, 0.58);
        $stream .= pdf_set_fill(1.00, 0.89, 0.89);
        $stream .= pdf_rect($left + 446, $legendY, 10, 10, 'f');
        $stream .= pdf_text($left + 460, $legendY + 2, 'Observado', 7.8, 0.63, 0.16, 0.12);

        $stream .= pdf_set_fill(0.08, 0.27, 0.52);
        $stream .= pdf_rect($left, $headerY, $contentW, $rowH, 'f');
        foreach ($colLabels as $idx => $label) {
            $stream .= pdf_text($colX[$idx] + 3, $headerY + 6, $label, 7.3, 1, 1, 1);
        }

        for ($i = 0; $i < $rowsPerPage; $i++) {
            $rowY = $headerY - (($i + 1) * $rowH);
            $item = $pageActions[$i] ?? null;

            $bg = [1.00, 1.00, 1.00];
            if ($item !== null) {
                $statusKey = normalize_status_key((string) ($item['reportedStatus'] ?? $item['estadoActual'] ?? $item['estado'] ?? ''));
                if (str_contains($statusKey, 'observado')) {
                    $bg = [1.00, 0.89, 0.89];
                } elseif (str_contains($statusKey, 'factibilidad')) {
                    $bg = [0.89, 0.97, 0.90];
                } elseif (str_contains($statusKey, 'cordinacion') || str_contains($statusKey, 'coordinacion')) {
                    $bg = [0.88, 0.94, 1.00];
                } elseif ($i % 2 === 0) {
                    $bg = [0.97, 0.98, 1.00];
                }
            } elseif ($i % 2 === 0) {
                $bg = [0.98, 0.99, 1.00];
            }

            $stream .= pdf_set_fill($bg[0], $bg[1], $bg[2]);
            $stream .= pdf_rect($left, $rowY, $contentW, $rowH, 'f');

            if ($item !== null) {
                $statusText = (string) ($item['reportedStatus'] ?? $item['estadoActual'] ?? $item['estado'] ?? '-');
                $statusKey = normalize_status_key($statusText);
                $statusColor = [0.10, 0.18, 0.28];
                if (str_contains($statusKey, 'observado')) {
                    $statusColor = [0.63, 0.16, 0.12];
                } elseif (str_contains($statusKey, 'factibilidad')) {
                    $statusColor = [0.12, 0.44, 0.24];
                } elseif (str_contains($statusKey, 'cordinacion') || str_contains($statusKey, 'coordinacion')) {
                    $statusColor = [0.09, 0.31, 0.58];
                }

                $actionLines = array_slice(pdf_wrap_lines((string) ($item['action'] ?? '-'), 28), 0, 2);
                if ($actionLines === []) {
                    $actionLines = ['-'];
                }

                $rowValues = [
                    pdf_truncate((string) ($item['codigo'] ?? '-'), 10),
                    pdf_truncate((string) ($item['numeroSolicitud'] ?? '-'), 11),
                    pdf_truncate((string) ($item['cliente'] ?? '-'), 18),
                    pdf_truncate((string) ($item['reportedStatus'] ?? $statusText), 12),
                    '',
                    pdf_truncate((string) ($item['commitmentDate'] ?? '-'), 10),
                    pdf_truncate((string) ($item['owner'] ?? '-'), 12),
                ];
                $rowTextY = $rowY + ($rowH * 0.42);

                foreach ($rowValues as $idx => $value) {
                    if ($idx === 4) {
                        continue;
                    }
                    if ($idx === 3) {
                        $stream .= pdf_text($colX[$idx] + 3, $rowTextY, $value, 7.0, $statusColor[0], $statusColor[1], $statusColor[2]);
                    } else {
                        $stream .= pdf_text($colX[$idx] + 3, $rowTextY, $value, 7.0, 0.12, 0.20, 0.32);
                    }
                }

                $actionY = $rowY + ($rowH * 0.61);
                $stream .= pdf_text($colX[4] + 3, $actionY, (string) ($actionLines[0] ?? '-'), 6.6, 0.12, 0.20, 0.32);
                if (isset($actionLines[1])) {
                    $stream .= pdf_text($colX[4] + 3, $actionY - 6.8, (string) $actionLines[1], 6.6, 0.12, 0.20, 0.32);
                }
            } elseif ($i === 0 && $actions === []) {
                $stream .= pdf_text($left + 8, $rowY + 7, 'Sin acciones registradas para ampliaciones abiertas.', 8.2, 0.20, 0.28, 0.38);
            }

            $stream .= pdf_set_stroke(0.77, 0.84, 0.93);
            $stream .= pdf_line($left, $rowY, $left + $contentW, $rowY, 0.5);
        }

        $tableBottom = $headerY - ($rowsPerPage * $rowH);
        $stream .= pdf_set_stroke(0.62, 0.73, 0.86);
        $stream .= pdf_rect($left, $tableBottom, $contentW, ($rowsPerPage + 1) * $rowH, 'S');
        foreach ($colX as $x) {
            $stream .= pdf_line($x, $tableBottom, $x, $headerY + $rowH, 0.45);
        }

        $from = $pageActionCount > 0 ? ($offset + 1) : 0;
        $to = $pageActionCount > 0 ? ($offset + $pageActionCount) : 0;
        $stream .= pdf_text(
            $left,
            $tableBottom - 12,
            'Registros mostrados: ' . $from . ' - ' . $to . ' de ' . $totalActions,
            8.2,
            0.19,
            0.31,
            0.45
        );

        if ($isFirst) {
            $boxY = 104.0;
            $boxH = 96.0;
            $boxGap = 12.0;
            $boxW = ($contentW - $boxGap) / 2.0;

            $stream .= pdf_set_fill(0.95, 0.98, 1.00);
            $stream .= pdf_rect($left, $boxY, $boxW, $boxH, 'f');
            $stream .= pdf_set_stroke(0.77, 0.86, 0.95);
            $stream .= pdf_rect($left, $boxY, $boxW, $boxH, 'S');
            $stream .= pdf_text($left + 8, $boxY + $boxH - 14, 'Otros acuerdos', 9.2, 0.10, 0.30, 0.56);
            $stream .= pdf_text_lines(
                $left + 8,
                $boxY + $boxH - 28,
                array_slice(pdf_wrap_lines($otherAgreements !== '' ? $otherAgreements : 'Sin acuerdos adicionales.', 46), 0, 7),
                7.7,
                9.6,
                0.14,
                0.24,
                0.35
            );

            $rightX = $left + $boxW + $boxGap;
            $stream .= pdf_set_fill(0.95, 0.98, 1.00);
            $stream .= pdf_rect($rightX, $boxY, $boxW, $boxH, 'f');
            $stream .= pdf_set_stroke(0.77, 0.86, 0.95);
            $stream .= pdf_rect($rightX, $boxY, $boxW, $boxH, 'S');
            $stream .= pdf_text($rightX + 8, $boxY + $boxH - 14, 'Compromisos generales', 9.2, 0.10, 0.30, 0.56);
            $stream .= pdf_text_lines(
                $rightX + 8,
                $boxY + $boxH - 28,
                array_slice(pdf_wrap_lines($generalCommitments !== '' ? $generalCommitments : 'Sin compromisos generales.', 46), 0, 7),
                7.7,
                9.6,
                0.14,
                0.24,
                0.35
            );
        }

        $stream .= pdf_set_stroke(0.75, 0.80, 0.87);
        $stream .= pdf_line($left, 92, $left + $contentW, 92, 0.7);
        $stream .= pdf_text($left, 80, 'Documento ejecutivo generado automaticamente por mapsig.cl', 7.8, 0.37, 0.45, 0.55);
        $stream .= pdf_text($left + 360, 80, 'Fecha emision: ' . to_pdf_safe_text(date('Y-m-d H:i')), 7.8, 0.37, 0.45, 0.55);

        $streams[] = $stream;
    }

    return build_pdf_multi_document($streams, $logo);
}

/**
 * @return array<int, string>
 */
function normalize_attendees(mixed $value): array
{
    if (is_array($value)) {
        $source = $value;
    } else {
        $text = trim((string) $value);
        $source = $text !== '' ? (preg_split('/[\r\n,;]+/', $text) ?: []) : [];
    }

    $result = [];
    foreach ($source as $item) {
        $text = trim((string) $item);
        if ($text !== '') {
            $result[] = $text;
        }
    }

    return array_values(array_unique($result));
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

if ($method !== 'POST') {
    send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
}

try {
    $pdo = empalmes_pdo();
    empalmes_require_scope($pdo, 'reportes', 'view');
} catch (Throwable $exception) {
    send_json([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 403);
}

$rawBody = file_get_contents('php://input');
$decoded = json_decode((string) $rawBody, true);
if (!is_array($decoded)) {
    send_json([
        'ok' => false,
        'error' => 'Payload invalido.',
    ], 400);
}

$reportType = strtolower(trim((string) ($decoded['reportType'] ?? 'dashboard')));
$logo = read_logo_jpeg();
$filename = 'reporte_ejecutivo_' . date('Ymd') . '.pdf';

if ($reportType === 'meeting-minute') {
    $meeting = is_array($decoded['meeting'] ?? null) ? $decoded['meeting'] : [];
    if ($meeting === []) {
        $meeting = $decoded;
    }

    $pdfData = build_meeting_minute_pdf($meeting, $logo);
    $filename = 'minuta_reunion_cliente_' . date('Ymd') . '.pdf';
} else {
    $kpis = is_array($decoded['kpis'] ?? null) ? $decoded['kpis'] : [];
    $stateSummary = is_array($decoded['stateSummary'] ?? null) ? $decoded['stateSummary'] : [];
    $urgentCases = is_array($decoded['urgentCases'] ?? null) ? $decoded['urgentCases'] : [];
    $generatedAt = to_pdf_safe_text((string) ($decoded['generatedAt'] ?? date('Y-m-d H:i:s')));

    $lines = [
        'Reporte Ejecutivo - Control de Empalmes',
        'Generado: ' . $generatedAt,
        '',
        'Resumen KPI',
        'Total casos: ' . (string) ((int) ($kpis['total'] ?? 0)),
        'Activos: ' . (string) ((int) ($kpis['activos'] ?? 0)),
        'Vencidos: ' . (string) ((int) ($kpis['vencidos'] ?? 0)),
        'Casos con alerta: ' . (string) ((int) ($kpis['casosConAlerta'] ?? 0)),
        'Casos con alerta alta: ' . (string) ((int) ($kpis['casosConAlertaAlta'] ?? 0)),
        'SLA: ' . (string) ((int) ($kpis['sla'] ?? 0)) . '%',
        'Promedio dias: ' . (string) ((float) ($kpis['promedioDias'] ?? 0)),
        '',
        'Resumen por estado',
    ];

    foreach (array_slice($stateSummary, 0, 12) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $estado = to_pdf_safe_text((string) ($row['estado'] ?? ''));
        $cantidad = (int) ($row['cantidad'] ?? 0);
        $lines[] = $estado . ': ' . (string) $cantidad;
    }

    $lines[] = '';
    $lines[] = 'Casos urgentes';
    if ($urgentCases === []) {
        $lines[] = 'Sin casos urgentes.';
    } else {
        foreach (array_slice($urgentCases, 0, 15) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $lines[] = '- '
                . to_pdf_safe_text((string) ($item['codigo'] ?? '-'))
                . ' | '
                . to_pdf_safe_text((string) ($item['cliente'] ?? '-'))
                . ' | '
                . to_pdf_safe_text((string) ($item['estado'] ?? '-'));
        }
    }

    $pdfData = build_simple_pdf($lines, $logo);
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('Content-Length: ' . strlen($pdfData));
echo $pdfData;
exit;
