<?php

namespace App\Services\Rksv;

/**
 * Umwandlung zwischen DER-kodierter ECDSA-Signatur (OpenSSL) und der
 * rohen Form r||s (je 32 Byte), die JWS verwendet.
 */
final class Es256
{
    public static function derToRaw(string $der): string
    {
        $offset = 2;

        if ((ord($der[1]) & 0x80) !== 0) {
            $offset += ord($der[1]) & 0x7F;
        }

        $parts = [];

        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $value = substr($der, $offset + 2, $length);
            $offset += 2 + $length;
            $parts[] = str_pad(ltrim($value, "\x00"), 32, "\x00", STR_PAD_LEFT);
        }

        return $parts[0].$parts[1];
    }

    public static function rawToDer(string $raw): string
    {
        $encode = function (string $int): string {
            $int = ltrim($int, "\x00");

            if ($int === '' || (ord($int[0]) & 0x80) !== 0) {
                $int = "\x00".$int;
            }

            return "\x02".chr(strlen($int)).$int;
        };

        $body = $encode(substr($raw, 0, 32)).$encode(substr($raw, 32, 32));

        return "\x30".chr(strlen($body)).$body;
    }
}
