<?php

namespace App\Services\Rksv;

/**
 * Signaturerstellungseinheit (bei WolfCash: Cloud-HSM von A-Trust).
 */
interface SignatureDevice
{
    /**
     * Signiert die Nutzdaten (Klartext _R1-AT1_…) und liefert die
     * vollständige JWS-Kompaktdarstellung (Header.Payload.Signatur).
     *
     * @throws SignatureDeviceException wenn die Einheit nicht erreichbar ist
     */
    public function signJws(string $payload): string;

    /**
     * @return array{certificate: string, chain: array<int, string>, serial: string}
     *
     * @throws SignatureDeviceException
     */
    public function certificate(): array;
}
