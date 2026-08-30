<?php
declare(strict_types=1);

/**
 * SimplePdf — a minimal, dependency-free PDF writer.
 *
 * Why hand-rolled instead of a package: this project has no Composer
 * setup and no vendored PDF library, and the sandboxed network here
 * cannot reach Packagist to add one cleanly. Rather than fake a PDF
 * export (e.g. silently serving HTML with a .pdf name) or add an
 * unmanaged dependency, this writes a real, valid PDF (objects, an
 * xref table, and a trailer) using only core PHP. It supports exactly
 * what the Reports module needs: a title/header block, a summary
 * strip, and a paginated text table — left-aligned columns, automatic
 * page breaks, Helvetica only. It intentionally does not attempt
 * rich layout (borders, colors, wrapped cells); if the project later
 * adds a real dependency manager, swap this for a proper library
 * without changing call sites (see pdfExportTable() below).
 */
final class SimplePdf
{
    private array $pages = [];
    private array $lines = [];
    private float $y = 792 - 40;
    private const PAGE_H = 792.0; // US Letter, points
    private const PAGE_W = 612.0;
    private const MARGIN = 40.0;
    private const LINE_H = 14.0;

    public function addText(string $text, float $size = 10, bool $bold = false): void
    {
        if ($this->y < self::MARGIN + self::LINE_H) {
            $this->newPage();
        }
        $this->lines[] = [$text, $size, $bold, $this->y];
        $this->y -= self::LINE_H * ($size > 12 ? 1.4 : 1.0);
    }

    public function addSpacer(float $h = 6): void
    {
        $this->y -= $h;
    }

    private function newPage(): void
    {
        $this->pages[] = $this->lines;
        $this->lines = [];
        $this->y = self::PAGE_H - self::MARGIN;
    }

    private static function esc(string $s): string
    {
        // PDF literal string escaping + drop non-Latin1 chars (WinAnsi base font).
        $s = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s) ?: $s;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    /** Render one page's collected lines into a content stream. */
    private function renderContentStream(array $lines): string
    {
        $ops = "BT\n";
        $lastFont = null;
        foreach ($lines as [$text, $size, $bold, $y]) {
            $font = $bold ? '/F2' : '/F1';
            if ($font !== $lastFont || true) {
                $ops .= "$font $size Tf\n";
                $lastFont = $font;
            }
            $ops .= sprintf("1 0 0 1 %.2f %.2f Tm\n", self::MARGIN, $y);
            $ops .= '(' . self::esc($text) . ") Tj\n";
        }
        $ops .= "ET\n";
        return $ops;
    }

    public function output(string $filename): void
    {
        if ($this->lines) {
            $this->pages[] = $this->lines;
        }
        if (!$this->pages) {
            $this->pages[] = [];
        }

        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

        $pageIds = [];
        $nextId = 4; // 1=catalog, 2=pages, 3=font1(+4=font2), then pages/content start after
        $fontF1Id = 3;
        $fontF2Id = 4;
        $objects[$fontF1Id] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
        $objects[$fontF2Id] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";
        $nextId = 5;

        $kids = [];
        foreach ($this->pages as $lines) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $stream = $this->renderContentStream($lines);
            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n$stream\nendstream";
            $objects[$pageId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.0f %.0f] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>",
                self::PAGE_W,
                self::PAGE_H,
                $fontF1Id,
                $fontF2Id,
                $contentId
            );
            $kids[] = "$pageId 0 R";
        }
        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count " . count($kids) . " >>";

        ksort($objects);
        $body = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $content) {
            $offsets[$id] = strlen($body);
            $body .= "$id 0 obj\n$content\nendobj\n";
        }
        $xrefStart = strlen($body);
        $maxId = max(array_keys($objects));
        $body .= "xref\n0 " . ($maxId + 1) . "\n";
        $body .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $off = $offsets[$i] ?? 0;
            $body .= sprintf("%010d 00000 n \n", $off);
        }
        $body .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n$xrefStart\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($body));
        echo $body;
    }
}

/**
 * Build a SimplePdf for a Reports-module export: title, generation
 * metadata, a summary strip, then the filtered table — paginating
 * automatically. Shared by every report type so a new report only
 * needs to hand it $title/$summary/$columns/$rows.
 */
function pdfExportTable(string $title, string $meta, array $summary, array $columns, array $rows): SimplePdf
{
    $pdf = new SimplePdf();
    $pdf->addText($title, 16, true);
    $pdf->addText($meta, 8);
    $pdf->addSpacer(10);

    if ($summary) {
        $summaryLine = [];
        foreach ($summary as $label => $val) {
            $summaryLine[] = $label . ': ' . (is_numeric($val) ? number_format((float)$val) : (string)$val);
        }
        $pdf->addText(implode('   |   ', $summaryLine), 9, true);
        $pdf->addSpacer(10);
    }

    // Fixed-width columns (Helvetica isn't monospace, but consistent
    // padding keeps a readable grid without a layout engine).
    $colWidth = 18;
    $header = '';
    foreach ($columns as $label) {
        $header .= str_pad(mb_substr((string)$label, 0, $colWidth - 1), $colWidth);
    }
    $pdf->addText($header, 9, true);
    $pdf->addText(str_repeat('-', $colWidth * count($columns)), 9);

    foreach ($rows as $row) {
        $line = '';
        foreach (array_keys($columns) as $key) {
            $val = (string)($row[$key] ?? '');
            $line .= str_pad(mb_substr($val, 0, $colWidth - 1), $colWidth);
        }
        $pdf->addText($line, 8);
    }

    if (!$rows) {
        $pdf->addText('No records match these filters.', 9);
    }

    return $pdf;
}
