<?php

namespace App\Support;

use DateTimeInterface;

/**
 * Kleiner Excel-Export (.xlsx) ohne Zusatzpaket und ohne die
 * PHP-Erweiterung zip, die auf den Kassenservern nicht vorausgesetzt ist.
 *
 * Zelltypen folgen dem PHP-Typ: int = Ganzzahl, float = Betrag in Euro,
 * Datum = Datum mit Uhrzeit, alles andere Text. Text wird nie als Formel
 * ausgewertet, auch wenn er mit „=“ beginnt.
 */
class Xlsx
{
    private const STYLE_DEFAULT = 0;

    private const STYLE_BOLD = 1;

    private const STYLE_INTEGER = 2;

    private const STYLE_MONEY = 3;

    private const STYLE_DATETIME = 4;

    private const STYLE_MONEY_BOLD = 5;

    private const STYLE_INTEGER_BOLD = 6;

    /** @var list<array{name: string, xml: string}> */
    private array $sheets = [];

    /**
     * @param  list<string>  $headings
     * @param  iterable<array<int, mixed>>  $rows
     * @param  array<int, mixed>|null  $totals  fette Summenzeile am Ende
     */
    public function sheet(string $name, array $headings, iterable $rows, ?array $totals = null): self
    {
        $widths = array_map(fn (string $heading) => mb_strlen($heading) + 3, $headings);
        $lines = [$this->row(1, $headings, true)];
        $number = 1;

        foreach ($rows as $row) {
            $row = array_values($row);

            foreach ($row as $column => $value) {
                $length = match (true) {
                    $value instanceof DateTimeInterface => 16,
                    is_float($value) => 12,
                    default => mb_strlen((string) $value) + 2,
                };
                $widths[$column] = max($widths[$column] ?? 8, min(50, $length));
            }

            $lines[] = $this->row(++$number, $row);
        }

        $filter = 'A1:'.self::column(max(0, count($headings) - 1)).$number;

        if ($totals !== null) {
            $lines[] = $this->row(++$number, array_values($totals), true);
        }

        $columns = '';

        foreach ($widths as $index => $width) {
            $columns .= sprintf('<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"/>', $index + 1, $width);
        }

        $this->sheets[] = [
            // Excel erlaubt höchstens 31 Zeichen und keine der Zeichen \ / ? * [ ] :
            'name' => mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name), 0, 31),
            'xml' => self::HEADER.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                .'<cols>'.$columns.'</cols><sheetData>'.implode('', $lines).'</sheetData>'
                .'<autoFilter ref="'.$filter.'"/></worksheet>',
        ];

        return $this;
    }

    public function output(): string
    {
        $types = $entries = $relations = '';
        $files = [];

        foreach ($this->sheets as $index => $sheet) {
            $id = $index + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet'.$id.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $entries .= '<sheet name="'.self::escape($sheet['name']).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
            $relations .= '<Relationship Id="rId'.$id.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$id.'.xml"/>';
            $files['xl/worksheets/sheet'.$id.'.xml'] = $sheet['xml'];
        }

        $styleId = count($this->sheets) + 1;

        return self::zip([
            '[Content_Types].xml' => self::HEADER.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .$types.'</Types>',
            '_rels/.rels' => self::HEADER.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => self::HEADER.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="'.self::REL.'">'
                .'<sheets>'.$entries.'</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => self::HEADER.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .$relations.'<Relationship Id="rId'.$styleId.'" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => self::STYLES,
            ...$files,
        ]);
    }

    private const HEADER = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const STYLES = self::HEADER.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<numFmts count="2"><numFmt numFmtId="164" formatCode="#,##0.00\ &quot;€&quot;"/><numFmt numFmtId="165" formatCode="dd\.mm\.yyyy\ hh:mm"/></numFmts>'
        .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        .'<cellXfs count="7">'
        .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        .'<xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        .'<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        .'<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
        .'<xf numFmtId="1" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
        .'</cellXfs></styleSheet>';

    /**
     * @param  array<int, mixed>  $values
     */
    private function row(int $number, array $values, bool $bold = false): string
    {
        $cells = '';

        foreach ($values as $index => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $ref = self::column($index).$number;

            $cells .= match (true) {
                is_int($value) => $this->number($ref, (string) $value, $bold ? self::STYLE_INTEGER_BOLD : self::STYLE_INTEGER),
                is_float($value) => $this->number($ref, number_format($value, 2, '.', ''), $bold ? self::STYLE_MONEY_BOLD : self::STYLE_MONEY),
                $value instanceof DateTimeInterface => $this->number($ref, self::serial($value), self::STYLE_DATETIME),
                default => '<c r="'.$ref.'" s="'.($bold ? self::STYLE_BOLD : self::STYLE_DEFAULT).'" t="inlineStr"><is><t xml:space="preserve">'.self::escape((string) $value).'</t></is></c>',
            };
        }

        return '<row r="'.$number.'">'.$cells.'</row>';
    }

    private function number(string $ref, string $value, int $style): string
    {
        return '<c r="'.$ref.'" s="'.$style.'"><v>'.$value.'</v></c>';
    }

    /** Tage seit 30.12.1899 in Ortszeit. */
    private static function serial(DateTimeInterface $date): string
    {
        return number_format(($date->getTimestamp() + $date->getOffset()) / 86400 + 25569, 8, '.', '');
    }

    private static function column(int $index): string
    {
        $name = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26).$name;
        }

        return $name;
    }

    private static function escape(string $text): string
    {
        // In XML unzulässige Steuerzeichen entfernen
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', mb_scrub($text)) ?? '';

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  array<string, string>  $files
     */
    private static function zip(array $files): string
    {
        $body = $directory = '';
        $now = getdate();
        $time = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
        $date = (($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];

        foreach ($files as $name => $content) {
            $data = gzdeflate($content);
            // Version, Flags, Methode (8 = Deflate), Zeit, Datum, Prüfsumme, Größen, Namenslänge, Extra
            $header = pack('vvvvvVVVvv', 20, 0, 8, $time, $date, crc32($content), strlen($data), strlen($content), strlen($name), 0);

            $directory .= "PK\x01\x02".pack('v', 20).$header.pack('vvvVV', 0, 0, 0, 0, strlen($body)).$name;
            $body .= "PK\x03\x04".$header.$name.$data;
        }

        return $body.$directory."PK\x05\x06"
            .pack('vvvvVVv', 0, 0, count($files), count($files), strlen($directory), strlen($body), 0);
    }
}
