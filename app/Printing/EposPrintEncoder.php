<?php

namespace App\Printing;

/**
 * Übersetzt einen Bon in Epson ePOS-Print-XML (für Server Direct Print).
 * Layout wie beim ESC/POS-Netzwerkdruck: Titel groß und zentriert,
 * Kopfzeilen zentriert, danach die Bonzeilen.
 *
 * Text bleibt UTF-8; der Drucker setzt ihn selbst in seine Zeichentabelle
 * um. Steuerzeichen werden entfernt, XML-Sonderzeichen maskiert.
 */
class EposPrintEncoder
{
    public const NAMESPACE = 'http://www.epson-pos.com/schemas/2011/03/epos-print';

    public function encode(RenderedPrint $document): string
    {
        $xml = '<epos-print xmlns="'.self::NAMESPACE.'">'
            .'<text lang="en" smooth="true"/>';

        $xml .= $this->align('center')
            .$this->style(true, 2, 2)
            .$this->line($document->title)
            .$this->style(false, 1, 1);

        foreach ($document->headerLines as $line) {
            $xml .= $this->line((string) $line);
        }

        $xml .= '<feed line="1"/>'.$this->align('left');

        foreach ($document->lines as $line) {
            if (! $line instanceof PrintLine) {
                $xml .= $this->line((string) $line);

                continue;
            }

            if ($line->qr !== null) {
                $xml .= $this->align('center')
                    .'<symbol type="qrcode_model_2" level="level_l" width="4">'
                    .htmlspecialchars($line->qr, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    .'</symbol><feed line="1"/>'
                    .$this->align('left');

                continue;
            }

            $xml .= ($line->center ? $this->align('center') : '')
                .$this->style($line->bold, $line->size->width(), $line->size->height())
                .$this->line($line->text)
                .$this->style(false, 1, 1)
                .($line->center ? $this->align('left') : '');
        }

        $xml .= '<feed line="2"/>';

        if ($document->openDrawer) {
            $xml .= '<pulse drawer="drawer_1" time="pulse_100"/>';
        }

        if ($document->cutPaper) {
            $xml .= '<cut type="feed"/>';
        }

        return $xml.'</epos-print>';
    }

    private function align(string $align): string
    {
        return '<text align="'.$align.'"/>';
    }

    private function style(bool $bold, int $width, int $height): string
    {
        $width = max(1, min(8, $width));
        $height = max(1, min(8, $height));

        return '<text em="'.($bold ? 'true' : 'false').'" width="'.$width.'" height="'.$height.'"/>';
    }

    private function line(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]/u', '', $text) ?? '';

        return '<text>'.htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'&#10;</text>';
    }
}
