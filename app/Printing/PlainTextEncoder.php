<?php

namespace App\Printing;

/**
 * Notlösung für CloudPRNT-Drucker, die keine Star-Befehle annehmen:
 * reiner UTF-8-Text ohne Formatierung.
 */
class PlainTextEncoder
{
    public function encode(RenderedPrint $document): string
    {
        $lines = [$document->title, ...$document->headerLines, ''];

        foreach ($document->lines as $line) {
            $lines[] = $line instanceof PrintLine && $line->qr !== null ? $line->qr : (string) $line;
        }

        $lines[] = '';

        $text = implode("\n", array_map(
            fn (string $line): string => preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $line) ?? '',
            $lines,
        ));

        return $text."\n";
    }
}
