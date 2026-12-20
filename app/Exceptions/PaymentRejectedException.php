<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Die Zahlung ist so nicht zulässig (z. B. Pfand-Auszahlung mit Karte,
 * Helfer-Kontingent überschritten). Die Meldung ist für den Kellner
 * bestimmt; es wird nichts verbucht.
 */
class PaymentRejectedException extends RuntimeException
{
}
