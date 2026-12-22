<?php

namespace App\Printing;

/**
 * Kennzeichnet Bons und Belege aus dem Trainingsmodus oben und unten
 * deutlich, damit Küche und Gäste sie nicht mit echten verwechseln.
 */
class TrainingMark
{
    public const PRODUCTION = 'NICHT ZUBEREITEN';

    public const RECEIPT = 'KEIN VERKAUF';

    public static function apply(RenderedPrint $document, string $notice): RenderedPrint
    {
        $mark = [
            PrintLine::boldCentered('*** TRAINING ***'),
            PrintLine::boldCentered($notice),
        ];

        return new RenderedPrint(
            title: $document->title,
            lines: [...$mark, '', ...$document->lines, '', ...$mark],
            cutPaper: $document->cutPaper,
            openDrawer: false,
            headerLines: $document->headerLines,
        );
    }
}
