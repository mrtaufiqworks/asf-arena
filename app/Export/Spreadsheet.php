<?php
declare(strict_types=1);

namespace App\Export;

/** CSV (formula-injection safe) and minimal XLSX (Office Open XML via ZipArchive). */
final class Spreadsheet
{
    /** Neutralise spreadsheet formula injection (=, +, -, @, tab, CR). */
    public static function safeCell(mixed $v): string|int|float
    {
        if (is_int($v) || is_float($v)) {
            return $v;
        }
        $s = (string)($v ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }

    public static function csv(array $columns, array $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_map([self::class, 'safeCell'], $columns), ',', '"', '\\');
        foreach ($rows as $r) {
            fputcsv($fh, array_map([self::class, 'safeCell'], array_values($r)), ',', '"', '\\');
        }
        rewind($fh);
        return (string)stream_get_contents($fh);
    }

    public static function xlsx(string $sheetName, array $columns, array $rows, string $title = ''): string
    {
        $x = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $col = function (int $i): string {
            $s = '';
            for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
                $s = chr(65 + ($i - 1) % 26) . $s;
            }
            return $s;
        };
        $sheetRows = '';
        $r = 1;
        if ($title !== '') {
            $sheetRows .= '<row r="1"><c r="A1" t="inlineStr" s="2"><is><t>' . $x($title) . '</t></is></c></row>';
            $r = 3;
        }
        $cells = '';
        foreach (array_values($columns) as $i => $c) {
            $cells .= '<c r="' . $col($i) . $r . '" t="inlineStr" s="1"><is><t>' . $x((string)$c) . '</t></is></c>';
        }
        $sheetRows .= '<row r="' . $r . '">' . $cells . '</row>';
        foreach ($rows as $row) {
            $r++;
            $cells = '';
            foreach (array_values($row) as $i => $v) {
                $ref = $col($i) . $r;
                if (is_int($v) || is_float($v)) {
                    $cells .= '<c r="' . $ref . '"><v>' . $v . '</v></c>';
                } else {
                    // Inline strings are never evaluated as formulas.
                    $cells .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $x((string)self::safeCell($v)) . '</t></is></c>';
                }
            }
            $sheetRows .= '<row r="' . $r . '">' . $cells . '</row>';
        }
        $name = $x(mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $sheetName), 0, 31));
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $name . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0B1F3A"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/><xf fontId="2" applyFont="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRows . '</sheetData></worksheet>',
        ];
        $tmp = tempnam(sys_get_temp_dir(), 'asfx');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        foreach ($files as $n => $c) {
            $zip->addFromString($n, $c);
        }
        $zip->close();
        $data = (string)file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }
}
