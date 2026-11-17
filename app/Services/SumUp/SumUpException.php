<?php

namespace App\Services\SumUp;

use RuntimeException;

/**
 * Fehler bei einem Aufruf der SumUp-API (nicht erreichbar,
 * abgelehnt, unerwartete Antwort).
 */
class SumUpException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
