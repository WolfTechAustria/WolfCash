<?php

namespace App\Services\Rksv;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * A-Trust a.sign RK (Cloud-HSM) über die REST-Schnittstelle
 * asignrkonline/v2. Jeder Verein hat eigene Zugangsdaten.
 */
class ATrustSignatureDevice implements SignatureDevice
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $username,
        private readonly string $password,
        private readonly int $timeout = 5,
    ) {
    }

    public function signJws(string $payload): string
    {
        $response = $this->request(fn () => Http::timeout($this->timeout)
            ->connectTimeout($this->timeout)
            ->acceptJson()
            ->post($this->url('Sign/JWS'), [
                'password' => $this->password,
                'jws_payload' => $payload,
            ]));

        $jws = (string) $response->json('result', '');
        $parts = explode('.', $jws);

        if (count($parts) !== 3 || Base64Url::decode($parts[1]) !== $payload || $parts[2] === '') {
            throw new SignatureDeviceException('A-Trust hat keine gültige Signatur geliefert.');
        }

        return $jws;
    }

    public function certificate(): array
    {
        $response = $this->request(fn () => Http::timeout($this->timeout)
            ->connectTimeout($this->timeout)
            ->acceptJson()
            ->get($this->url('Certificate')));

        $certificate = (string) $response->json('Signaturzertifikat', '');
        $serial = (string) ($response->json('ZertifikatsseriennummerHex') ?? $response->json('Zertifikatsseriennummer') ?? '');

        if ($certificate === '' || $serial === '') {
            throw new SignatureDeviceException('A-Trust hat kein Signaturzertifikat geliefert.');
        }

        return [
            'certificate' => $certificate,
            'chain' => array_values(array_map('strval', (array) $response->json('Zertifizierungsstellen', []))),
            'serial' => strtolower(ltrim($serial, '0x')) ?: $serial,
        ];
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/'.rawurlencode($this->username).'/'.$path;
    }

    /**
     * @param  callable(): Response  $send
     */
    private function request(callable $send): Response
    {
        try {
            $response = $send();
        } catch (Throwable $exception) {
            throw new SignatureDeviceException('A-Trust ist nicht erreichbar: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new SignatureDeviceException('A-Trust hat die Zugangsdaten abgelehnt (Benutzername oder Passwort falsch).');
        }

        if (! $response->successful()) {
            throw new SignatureDeviceException('A-Trust hat mit Fehler '.$response->status().' geantwortet.');
        }

        return $response;
    }
}
