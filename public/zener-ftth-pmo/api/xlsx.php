<?php
declare(strict_types=1);

function zener_ftth_xlsx_escape(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function zener_ftth_xlsx_col_name(int $index): string
{
    $name = '';
    $current = $index;
    while ($current > 0) {
        $current--;
        $name = chr(65 + ($current % 26)) . $name;
        $current = intdiv($current, 26);
    }

    return $name;
}

function zener_ftth_xlsx_sheet_name(string $value, int $index): string
{
    $name = trim($value);
    $name = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $name) ?? $name;
    $name = trim($name);
    if ($name === '') {
        $name = 'Hoja ' . $index;
    }

    if (function_exists('mb_substr')) {
        return mb_substr($name, 0, 31);
    }

    return substr($name, 0, 31);
}

/**
 * @param mixed $value
 */
function zener_ftth_xlsx_cell_xml(string $cellRef, mixed $value): string
{
    if ($value === null || $value === '') {
        return '<c r="' . $cellRef . '"/>';
    }

    if (is_int($value) || is_float($value)) {
        return '<c r="' . $cellRef . '"><v>' . $value . '</v></c>';
    }

    if (is_string($value)) {
        $trimmed = trim($value);
        $numericLike = preg_match('/^-?\d+(\.\d+)?$/', $trimmed) === 1;
        $preserveAsString = str_starts_with($trimmed, '0') && strlen($trimmed) > 1;
        if ($numericLike && !$preserveAsString) {
            return '<c r="' . $cellRef . '"><v>' . $trimmed . '</v></c>';
        }

        return '<c r="' . $cellRef . '" t="inlineStr"><is><t xml:space="preserve">'
            . zener_ftth_xlsx_escape($value)
            . '</t></is></c>';
    }

    return '<c r="' . $cellRef . '" t="inlineStr"><is><t xml:space="preserve">'
        . zener_ftth_xlsx_escape((string) $value)
        . '</t></is></c>';
}

/**
 * @param array<int, array<string, mixed>> $sheets
 * @return array{data:string, content_type:string, extension:string}
 */
function zener_ftth_build_spreadsheet(array $sheets): array
{
    if (class_exists('ZipArchive')) {
        return zener_ftth_build_xlsx($sheets);
    }

    return zener_ftth_build_fallback_csv($sheets);
}

/**
 * @param array<int, array<string, mixed>> $sheets
 * @return array{data:string, content_type:string, extension:string}
 */
function zener_ftth_build_fallback_csv(array $sheets): array
{
    $first = $sheets[0] ?? ['rows' => []];
    $rows = is_array($first['rows'] ?? null) ? $first['rows'] : [];
    $lines = [];
    foreach ($rows as $row) {
        $cells = [];
        if (!is_array($row)) {
            continue;
        }
        foreach ($row as $value) {
            $text = str_replace('"', '""', (string) ($value ?? ''));
            $cells[] = '"' . $text . '"';
        }
        $lines[] = implode(',', $cells);
    }

    return [
        'data' => "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n",
        'content_type' => 'text/csv; charset=UTF-8',
        'extension' => 'csv',
    ];
}

/**
 * @param array<int, array<string, mixed>> $sheets
 * @return array{data:string, content_type:string, extension:string}
 */
function zener_ftth_build_xlsx(array $sheets): array
{
    $tmpFile = tempnam(sys_get_temp_dir(), 'zener-xlsx-');
    if ($tmpFile === false) {
        throw new RuntimeException('No se pudo preparar archivo temporal para Excel.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tmpFile);
        throw new RuntimeException('No se pudo crear el archivo Excel.');
    }

    $sheetEntries = [];
    $workbookSheetsXml = '';
    $workbookRelsXml = '';
    $contentTypesSheetsXml = '';
    $sheetIndex = 1;

    foreach ($sheets as $sheet) {
        $name = zener_ftth_xlsx_sheet_name((string) ($sheet['name'] ?? ''), $sheetIndex);
        $rows = is_array($sheet['rows'] ?? null) ? $sheet['rows'] : [];
        $sheetEntries[] = ['index' => $sheetIndex, 'name' => $name, 'rows' => $rows];
        $workbookSheetsXml .= '<sheet name="' . zener_ftth_xlsx_escape($name) . '" sheetId="' . $sheetIndex . '" r:id="rId' . $sheetIndex . '"/>';
        $workbookRelsXml .= '<Relationship Id="rId' . $sheetIndex . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sheetIndex . '.xml"/>';
        $contentTypesSheetsXml .= '<Override PartName="/xl/worksheets/sheet' . $sheetIndex . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $sheetIndex++;
    }

    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
        . $contentTypesSheetsXml
        . '</Types>');

    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>');

    $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
        . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
        . ' xmlns:dcterms="http://purl.org/dc/terms/"'
        . ' xmlns:dcmitype="http://purl.org/dc/dcmitype/"'
        . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:creator>Codex</dc:creator>'
        . '<cp:lastModifiedBy>Codex</cp:lastModifiedBy>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
        . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:modified>'
        . '</cp:coreProperties>');

    $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"'
        . ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
        . '<Application>Codex</Application>'
        . '</Properties>');

    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $workbookSheetsXml . '</sheets>'
        . '</workbook>');

    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . $workbookRelsXml
        . '<Relationship Id="rId' . $sheetIndex . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>');

    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>');

    foreach ($sheetEntries as $sheetEntry) {
        $sheetRowsXml = '';
        $rowIndex = 1;
        foreach ($sheetEntry['rows'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $cellsXml = '';
            $columnIndex = 1;
            foreach ($row as $cellValue) {
                $cellRef = zener_ftth_xlsx_col_name($columnIndex) . $rowIndex;
                $cellsXml .= zener_ftth_xlsx_cell_xml($cellRef, $cellValue);
                $columnIndex++;
            }
            $sheetRowsXml .= '<row r="' . $rowIndex . '">' . $cellsXml . '</row>';
            $rowIndex++;
        }

        $zip->addFromString(
            'xl/worksheets/sheet' . $sheetEntry['index'] . '.xml',
            '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $sheetRowsXml . '</sheetData>'
            . '</worksheet>'
        );
    }

    $zip->close();
    $data = file_get_contents($tmpFile);
    @unlink($tmpFile);

    if (!is_string($data)) {
        throw new RuntimeException('No se pudo leer el archivo Excel generado.');
    }

    return [
        'data' => $data,
        'content_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'extension' => 'xlsx',
    ];
}
