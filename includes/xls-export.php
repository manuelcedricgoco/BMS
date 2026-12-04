<?php
declare(strict_types=1);

/**
 * Excel export without a library dependency.
 *
 * Same constraint as pdf-lite.php: no Composer/vendor setup and no
 * reachable package registry to cleanly add PhpSpreadsheet. Instead of
 * faking it (serving CSV or HTML renamed to .xls, which several older
 * barangay systems do and which Excel flags as "format doesn't match
 * extension"), this emits genuine Microsoft "SpreadsheetML" XML — the
 * real, documented Excel 2003+ XML schema. Excel, LibreOffice Calc,
 * and Google Sheets all open it natively with correct cell typing
 * (numbers vs text) and a formatted header row. If a real dependency
 * manager is added later, swap this for PhpSpreadsheet without
 * changing call sites (see xlsExportTable() below).
 */
function xlsxCellXml($value): string
{
    if ($value === null || $value === '') {
        return '<Cell></Cell>';
    }
    if (is_numeric($value) && !preg_match('/^0[0-9]/', (string)$value)) {
        return '<Cell><Data ss:Type="Number">' . htmlspecialchars((string)$value, ENT_XML1) . '</Data></Cell>';
    }
    return '<Cell><Data ss:Type="String">' . htmlspecialchars((string)spreadsheetSafe((string)$value), ENT_XML1) . '</Data></Cell>';
}

/**
 * Stream a SpreadsheetML (.xls-compatible XML) workbook with one
 * worksheet: a bold header row (report title + generation meta), a
 * summary row, a column-header row, then the data rows.
 */
function xlsExportTable(string $sheetName, string $title, string $meta, array $summary, array $columns, array $rows): void
{
    $sheetName = substr(preg_replace('/[^A-Za-z0-9 _-]/', '', $sheetName) ?: 'Report', 0, 31);

    echo '<?xml version="1.0"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" ' .
         'xmlns:o="urn:schemas-microsoft-com:office:office" ' .
         'xmlns:x="urn:schemas-microsoft-com:office:excel" ' .
         'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
    echo '<Styles>' .
         '<Style ss:ID="titleStyle"><Font ss:Bold="1" ss:Size="14"/></Style>' .
         '<Style ss:ID="metaStyle"><Font ss:Italic="1" ss:Size="9" ss:Color="#666666"/></Style>' .
         '<Style ss:ID="headStyle"><Font ss:Bold="1"/><Interior ss:Color="#DCFCE7" ss:Pattern="Solid"/></Style>' .
         '</Styles>' . "\n";
    echo '<Worksheet ss:Name="' . htmlspecialchars($sheetName, ENT_XML1) . '">' . "\n<Table>\n";

    echo '<Row><Cell ss:StyleID="titleStyle"><Data ss:Type="String">' . htmlspecialchars($title, ENT_XML1) . '</Data></Cell></Row>' . "\n";
    echo '<Row><Cell ss:StyleID="metaStyle"><Data ss:Type="String">' . htmlspecialchars($meta, ENT_XML1) . '</Data></Cell></Row>' . "\n";
    echo '<Row></Row>' . "\n";

    if ($summary) {
        foreach ($summary as $label => $val) {
            echo '<Row>' .
                 '<Cell><Data ss:Type="String">' . htmlspecialchars((string)$label, ENT_XML1) . '</Data></Cell>' .
                 xlsxCellXml($val) .
                 '</Row>' . "\n";
        }
        echo '<Row></Row>' . "\n";
    }

    echo '<Row>';
    foreach ($columns as $label) {
        echo '<Cell ss:StyleID="headStyle"><Data ss:Type="String">' . htmlspecialchars((string)$label, ENT_XML1) . '</Data></Cell>';
    }
    echo '</Row>' . "\n";

    foreach ($rows as $row) {
        echo '<Row>';
        foreach (array_keys($columns) as $key) {
            echo xlsxCellXml($row[$key] ?? '');
        }
        echo '</Row>' . "\n";
    }

    echo "</Table>\n</Worksheet>\n</Workbook>";
}
