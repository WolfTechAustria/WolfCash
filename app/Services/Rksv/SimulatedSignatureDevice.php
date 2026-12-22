<?php

namespace App\Services\Rksv;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Lokale Signatur mit einem Testschlüssel (ES256), nur für Tests und
 * Entwicklung (RKSV_DRIVER=simulation). Ersetzt keine echte
 * Signaturerstellungseinheit.
 */
class SimulatedSignatureDevice implements SignatureDevice
{
    /*
     * Fester Testschlüssel (öffentlich bekannt, nur Simulation).
     * openssl_pkey_new() braucht unter Windows eine openssl.cnf.
     */
    private const TEST_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgoO6fd3/1euUN78PI
KJBItX1TsDSLr7g89DSuOLzxIpihRANCAAScuR7o6ThHLh0DW1OdxZ1dZYDAFDi+
9NTgjnslizndPwxDrRcL3wFVpCs+Sh7iDU/gwVatedheSBo4B+X8K060
-----END PRIVATE KEY-----
PEM;

    private static ?OpenSSLAsymmetricKey $key = null;

    private static ?string $certificate = null;

    private static string $serial = '';

    // Tests: Ausfall der Einheit simulieren
    public static bool $failing = false;

    public function signJws(string $payload): string
    {
        if (self::$failing) {
            throw new SignatureDeviceException('Simulierte Signatureinheit ist ausgefallen.');
        }

        $input = Base64Url::encode('{"alg":"ES256"}').'.'.Base64Url::encode($payload);

        if (! openssl_sign($input, $der, self::key(), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Simulierte Signatur fehlgeschlagen.');
        }

        return $input.'.'.Base64Url::encode(Es256::derToRaw($der));
    }

    public function certificate(): array
    {
        if (self::$failing) {
            throw new SignatureDeviceException('Simulierte Signatureinheit ist ausgefallen.');
        }

        self::key();

        return [
            'certificate' => (string) self::$certificate,
            'chain' => [],
            'serial' => self::$serial,
        ];
    }

    public static function publicKey(): OpenSSLAsymmetricKey
    {
        $details = openssl_pkey_get_details(self::key());

        return openssl_pkey_get_public($details['key']);
    }

    private static function key(): OpenSSLAsymmetricKey
    {
        if (self::$key === null) {
            $key = openssl_pkey_get_private(self::TEST_KEY);

            // kein echtes Zertifikat (braucht openssl.cnf): öffentlicher Schlüssel als Platzhalter
            $pem = openssl_pkey_get_details($key)['key'];

            self::$key = $key;
            self::$certificate = trim(preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem));
            self::$serial = '5157434153484553';
        }

        return self::$key;
    }
}
