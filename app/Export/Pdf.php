<?php
declare(strict_types=1);

namespace App\Export;

/**
 * Dependency-free PDF 1.4 writer (A4, Helvetica core fonts, JPEG images,
 * lines/rectangles, simple tables). Coordinates in millimetres from top-left.
 * Text is converted to Windows-1252 (core font encoding).
 */
final class Pdf
{
    private array $pages = [];
    private int $cur = -1;
    private array $pageSizes = [];
    private array $images = [];
    private string $font = 'F1';
    private float $size = 10;
    private array $fill = [0, 0, 0];
    private array $textColor = [0, 0, 0];
    private const K = 2.834645669;

    private const W_REG = [32 => 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
    private const W_BOLD = [32 => 278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];

    public function addPage(bool $landscape = false): void
    {
        $this->pages[] = '';
        $this->cur = count($this->pages) - 1;
        $this->pageSizes[$this->cur] = $landscape ? [297, 210] : [210, 297];
    }

    public function width(): float { return $this->pageSizes[$this->cur][0]; }
    public function height(): float { return $this->pageSizes[$this->cur][1]; }

    public function font(bool $bold, float $size): void
    {
        $this->font = $bold ? 'F2' : 'F1';
        $this->size = $size;
    }

    public function textColor(int $r, int $g, int $b): void { $this->textColor = [$r, $g, $b]; }
    public function fillColor(int $r, int $g, int $b): void { $this->fill = [$r, $g, $b]; }

    public static function enc(string $s): string
    {
        $c = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c;
    }

    public function textWidth(string $s): float
    {
        $w = $this->font === 'F2' ? self::W_BOLD : self::W_REG;
        $sum = 0;
        foreach (str_split(self::enc($s)) as $ch) {
            $sum += $w[ord($ch)] ?? 556;
        }
        return $sum * $this->size / 1000 / self::K;
    }

    private function out(string $s): void { $this->pages[$this->cur] .= $s . "\n"; }

    private function esc(string $s): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], self::enc($s));
    }

    private function y(float $mm): float { return ($this->height() - $mm) * self::K; }

    public function text(float $x, float $y, string $s): void
    {
        [$r, $g, $b] = $this->textColor;
        $this->out(sprintf('BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET', $this->font, $this->size, $r / 255, $g / 255, $b / 255, $x * self::K, $this->y($y), $this->esc($s)));
    }

    public function textCenter(float $y, string $s, ?float $cx = null): void
    {
        $cx ??= $this->width() / 2;
        $this->text($cx - $this->textWidth($s) / 2, $y, $s);
    }

    public function textRight(float $xRight, float $y, string $s): void
    {
        $this->text($xRight - $this->textWidth($s), $y, $s);
    }

    /** Word-wrapped paragraph; returns the y after the last line. */
    public function paragraph(float $x, float $y, float $w, string $s, float $lineH = 5): float
    {
        foreach (preg_split('/\R/', $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', $para) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->textWidth($try) > $w && $line !== '') {
                    $this->text($x, $y, $line);
                    $y += $lineH;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            if ($line !== '') {
                $this->text($x, $y, $line);
            }
            $y += $lineH;
        }
        return $y;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.3, array $rgb = [180, 180, 180]): void
    {
        $this->out(sprintf('%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S', $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255, $width * self::K, $x1 * self::K, $this->y($y1), $x2 * self::K, $this->y($y2)));
    }

    public function rect(float $x, float $y, float $w, float $h, bool $fill = true): void
    {
        [$r, $g, $b] = $this->fill;
        $this->out(sprintf('%.3F %.3F %.3F rg %.3F %.3F %.3F RG %.2F %.2F %.2F %.2F re %s', $r / 255, $g / 255, $b / 255, $r / 255, $g / 255, $b / 255, $x * self::K, $this->y($y + $h), $w * self::K, $h * self::K, $fill ? 'f' : 'S'));
    }

    /** JPEG (or any GD-readable image converted to JPEG). */
    public function image(string $data, float $x, float $y, float $w, ?float $h = null): void
    {
        $info = @getimagesizefromstring($data);
        if (!$info) {
            return;
        }
        if ($info[2] !== IMAGETYPE_JPEG) {
            $im = @imagecreatefromstring($data);
            if (!$im) {
                return;
            }
            $bg = imagecreatetruecolor(imagesx($im), imagesy($im));
            imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
            imagecopy($bg, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
            ob_start();
            imagejpeg($bg, null, 90);
            $data = (string)ob_get_clean();
            $info = getimagesizefromstring($data);
        }
        $name = 'I' . (count($this->images) + 1);
        $this->images[$name] = ['data' => $data, 'w' => $info[0], 'h' => $info[1]];
        $h ??= $w * $info[1] / $info[0];
        $this->out(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q', $w * self::K, $h * self::K, $x * self::K, $this->y($y + $h), $name));
    }

    /**
     * Simple table with header row, page breaks and zebra striping.
     * @return float y after table
     */
    public function table(float $x, float $y, array $columns, array $rows, array $widths, ?callable $onNewPage = null): float
    {
        $rowH = 6.5;
        $drawHeader = function (float $y) use ($x, $columns, $widths, $rowH) {
            $this->fillColor(11, 31, 58);
            $this->rect($x, $y, array_sum($widths), $rowH);
            $this->font(true, 8);
            $this->textColor(255, 255, 255);
            $cx = $x;
            foreach ($columns as $i => $c) {
                $this->text($cx + 1.5, $y + 4.4, $this->fit($c, $widths[$i] - 3));
                $cx += $widths[$i];
            }
            $this->textColor(20, 20, 20);
            return $y + $rowH;
        };
        $y = $drawHeader($y);
        $this->font(false, 8);
        foreach ($rows as $n => $r) {
            if ($y + $rowH > $this->height() - 15) {
                $this->addPage($this->width() > $this->height());
                $y = $onNewPage ? $onNewPage($this) : 15;
                $y = $drawHeader($y);
                $this->font(false, 8);
            }
            if ($n % 2) {
                $this->fillColor(244, 246, 249);
                $this->rect($x, $y, array_sum($widths), $rowH);
            }
            $cx = $x;
            foreach (array_values($r) as $i => $v) {
                $this->text($cx + 1.5, $y + 4.4, $this->fit((string)$v, $widths[$i] - 3));
                $cx += $widths[$i];
            }
            $y += $rowH;
        }
        return $y;
    }

    public function fit(string $s, float $w): string
    {
        if ($this->textWidth($s) <= $w) {
            return $s;
        }
        while ($s !== '' && $this->textWidth($s . '…') > $w) {
            $s = mb_substr($s, 0, -1);
        }
        return $s . '…';
    }

    public function output(): string
    {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $next = 5;
        $imgRefs = [];
        foreach ($this->images as $name => $img) {
            $imgRefs[$name] = $next;
            $objs[$next++] = ['dict' => sprintf('<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>', $img['w'], $img['h'], strlen($img['data'])), 'stream' => $img['data']];
        }
        $xobj = '';
        foreach ($imgRefs as $n => $ref) {
            $xobj .= "/$n $ref 0 R ";
        }
        $kids = [];
        foreach ($this->pages as $i => $content) {
            $c = gzcompress($content);
            $contentRef = $next++;
            $objs[$contentRef] = ['dict' => '<< /Filter /FlateDecode /Length ' . strlen($c) . ' >>', 'stream' => $c];
            $pageRef = $next++;
            [$w, $h] = $this->pageSizes[$i];
            $objs[$pageRef] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << %s>> >> /Contents %d 0 R >>', $w * self::K, $h * self::K, $xobj, $contentRef);
            $kids[] = "$pageRef 0 R";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objs[$next] = '<< /Producer (ASF ARENA) /CreationDate (D:' . gmdate('YmdHis') . 'Z) >>';
        $infoRef = $next;
        ksort($objs);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $n => $o) {
            $offsets[$n] = strlen($pdf);
            if (is_array($o)) {
                $pdf .= "$n 0 obj\n{$o['dict']}\nstream\n{$o['stream']}\nendstream\nendobj\n";
            } else {
                $pdf .= "$n 0 obj\n$o\nendobj\n";
            }
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objs));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info $infoRef 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $pdf;
    }
}
