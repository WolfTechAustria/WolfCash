<?php

namespace App\Printing;

/**
 * Übersetzt einen Bon in Star-Druckerbefehle (StarPRNT / Star Line Mode;
 * die hier genutzten Befehle sind in beiden gleich). Layout wie beim
 * ESC/POS-Netzwerkdruck: Titel groß und zentriert, Kopfzeilen zentriert,
 * danach die Bonzeilen.
 */
class StarPrntEncoder
{
    private const ESC = "\x1B";

    private const GS = "\x1D";

    public function encode(RenderedPrint $document): string
    {
        $out = self::ESC.'@'
            // Codepage Windows-1252 (Umlaute, ß, €)
            .self::ESC.self::GS.'t'.chr(32);

        $out .= $this->align(1)
            .$this->bold(true)
            .$this->size(2, 2)
            .$this->text($document->title)."\n"
            .$this->size(1, 1)
            .$this->bold(false);

        foreach ($document->headerLines as $line) {
            $out .= $this->text((string) $line)."\n";
        }

        $out .= "\n".$this->align(0);

        foreach ($document->lines as $line) {
            if (! $line instanceof PrintLine) {
                $out .= $this->text((string) $line)."\n";

                continue;
            }

            $out .= ($line->center ? $this->align(1) : '')
                .$this->bold($line->bold)
                .$this->size($line->size->width(), $line->size->height())
                .$this->text($line->text)."\n"
                .$this->size(1, 1)
                .$this->bold(false)
                .($line->center ? $this->align(0) : '');
        }

        $out .= "\n\n";

        if ($document->openDrawer) {
            // BEL: Kassenlade (externes Gerät 1) öffnen
            $out .= "\x07";
        }

        if ($document->cutPaper) {
            // Vorschub bis zur Schneideposition, dann Teilschnitt
            $out .= self::ESC.'d'.chr(3);
        }

        return $out;
    }

    private function align(int $mode): string
    {
        return self::ESC.self::GS.'a'.chr($mode);
    }

    private function bold(bool $on): string
    {
        return self::ESC.($on ? 'E' : 'F');
    }

    /**
     * ESC i n1 n2: n1 = Höhe, n2 = Breite, jeweils Faktor - 1.
     */
    private function size(int $width, int $height): string
    {
        $height = max(1, min(6, $height));
        $width = max(1, min(6, $width));

        return self::ESC.'i'.chr($height - 1).chr($width - 1);
    }

    /**
     * Steuerzeichen werden entfernt, damit Texte wie Produktnamen keine
     * Druckerbefehle auslösen können.
     */
    private function text(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]/u', '', $text) ?? '';

        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $converted === false ? $text : $converted;
    }
}
