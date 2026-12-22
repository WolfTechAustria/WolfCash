<?php

namespace App\Services\Rksv;

use App\Models\CashRegister;
use App\Models\Club;
use App\Models\Payment;
use App\Models\RksvReceipt;
use App\Support\TaxRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * RKSV-Belegkette je Registrierkasse (Verein).
 *
 * Jeder Beleg enthält Kassen-ID, fortlaufende Belegnummer, Zeitpunkt,
 * Beträge je Steuersatz, den verschlüsselten Umsatzzähler, die
 * Zertifikatsseriennummer und einen Verweis auf die Signatur des
 * vorigen Belegs. Die Belege einer Kasse werden streng nacheinander
 * angelegt (Sperre auf der Kasse).
 *
 * Fällt die Signatur aus, wird trotzdem weiter kassiert: Die Belege
 * tragen dann „Sicherheitseinrichtung ausgefallen“, und sobald A-Trust
 * wieder antwortet, wird ein Sammelbeleg (Nullbeleg) signiert.
 */
class RksvService
{
    public const FAILED_SIGNATURE = 'Sicherheitseinrichtung ausgefallen';

    // Base64 von „STO“ (Stornobeleg) im Feld Umsatzzähler
    private const STORNO_COUNTER = 'STO';

    private const TRAINING_COUNTER = 'TRA';

    private const JWS_HEADER = '{"alg":"ES256"}';

    // Höchstens so viele Monatsbelege werden auf einmal nachgeholt
    private const MAX_CATCH_UP_MONTHS = 24;

    public function device(CashRegister $register): SignatureDevice
    {
        if (config('rksv.driver') === 'simulation') {
            return new SimulatedSignatureDevice;
        }

        $environment = $register->environment === CashRegister::ENV_TEST ? 'test' : 'production';

        return new ATrustSignatureDevice(
            baseUrl: (string) config('rksv.atrust.'.$environment),
            username: (string) $register->atrust_username,
            password: (string) $register->atrust_password,
            timeout: (int) config('rksv.atrust.timeout', 5),
        );
    }

    /**
     * Neue Kasse für einen Verein vorbereiten (Kassen-ID, AES-Schlüssel).
     */
    public function create(Club|int|null $club, string $registerId, string $environment, string $username, string $password): CashRegister
    {
        if (CashRegister::openFor($club)) {
            throw new RuntimeException('Für diesen Verein gibt es bereits eine Kasse.');
        }

        return CashRegister::query()->create([
            'club_id' => Club::normalizeId($club),
            'register_id' => $registerId,
            'status' => CashRegister::STATUS_SETUP,
            'environment' => $environment,
            'atrust_username' => $username,
            'atrust_password' => $password,
            'aes_key' => base64_encode(random_bytes(32)),
        ]);
    }

    /**
     * Holt das Signaturzertifikat (prüft damit die Zugangsdaten).
     *
     * @throws SignatureDeviceException
     */
    public function loadCertificate(CashRegister $register): CashRegister
    {
        $certificate = $this->device($register)->certificate();

        $register->update([
            'certificate' => $certificate['certificate'],
            'certificate_chain' => $certificate['chain'],
            'certificate_serial' => $certificate['serial'],
        ]);

        return $register;
    }

    /**
     * Inbetriebnahme: Startbeleg signieren. Ohne erfolgreiche Signatur
     * bleibt die Kasse in Einrichtung.
     *
     * @throws SignatureDeviceException
     */
    public function start(CashRegister $register): RksvReceipt
    {
        if (! $register->isSetup()) {
            throw new RuntimeException('Die Kasse ist bereits in Betrieb oder geschlossen.');
        }

        if (CashRegister::activeFor($register->club_id)) {
            throw new RuntimeException('Für diesen Verein ist bereits eine Kasse in Betrieb.');
        }

        $this->loadCertificate($register);

        return DB::transaction(function () use ($register): RksvReceipt {
            $receipt = $this->append($register, RksvReceipt::TYPE_START, [], requireSignature: true);

            $register->refresh()->update([
                'status' => CashRegister::STATUS_ACTIVE,
                'started_at' => now(),
            ]);

            return $receipt;
        });
    }

    /**
     * Außerbetriebnahme: Schlussbeleg signieren.
     *
     * @throws SignatureDeviceException
     */
    public function close(CashRegister $register): RksvReceipt
    {
        if (! $register->isActive()) {
            throw new RuntimeException('Die Kasse ist nicht in Betrieb.');
        }

        return DB::transaction(function () use ($register): RksvReceipt {
            $this->catchUpMonthly($register->refresh(), requireSignature: true);

            $receipt = $this->append($register, RksvReceipt::TYPE_CLOSING, [], requireSignature: true);

            $register->refresh()->update([
                'status' => CashRegister::STATUS_CLOSED,
                'closed_at' => now(),
            ]);

            return $receipt;
        });
    }

    /**
     * Nullbeleg auf Wunsch (z. B. zur Kontrolle mit der Belegcheck-App).
     *
     * @throws SignatureDeviceException
     */
    public function nullReceipt(CashRegister $register): RksvReceipt
    {
        return DB::transaction(fn () => $this->append($register, RksvReceipt::TYPE_NULL, [], requireSignature: true));
    }

    /**
     * Beleg zu einer Zahlung. Liefert null, wenn der kassierende Verein
     * keine aktive Kasse hat oder die Zahlung kein Umsatz ist (Bon).
     *
     * @param  array<int, array{rate: float|int|string|null, gross: float|int|string}>  $taxes
     */
    public function signPayment(Payment $payment, array $taxes): ?RksvReceipt
    {
        if ($payment->payment_method === Payment::VOUCHER) {
            return null;
        }

        $register = CashRegister::activeFor($payment->club_id);

        if (! $register) {
            return null;
        }

        return DB::transaction(function () use ($register, $payment, $taxes): RksvReceipt {
            $this->catchUpMonthly($register, requireSignature: false);

            return $this->append(
                $register,
                $payment->is_training ? RksvReceipt::TYPE_TRAINING : RksvReceipt::TYPE_STANDARD,
                $this->amounts($taxes),
                paymentId: $payment->id,
            );
        });
    }

    /**
     * Stornobeleg (negative Beträge) zu einem bereits signierten Beleg.
     *
     * @param  array<int, array{rate: float|int|string|null, gross: float|int|string}>  $taxes  positive Beträge des Stornos
     */
    public function signStorno(RksvReceipt $original, array $taxes): RksvReceipt
    {
        $register = $original->cashRegister;

        if (! $register || ! $register->isActive()) {
            throw new RuntimeException('Die Kasse dieses Belegs ist nicht mehr in Betrieb.');
        }

        $amounts = array_map(fn (int $cents) => -$cents, $this->amounts($taxes));

        return DB::transaction(function () use ($register, $original, $amounts): RksvReceipt {
            $this->catchUpMonthly($register, requireSignature: false);

            return $this->append(
                $register,
                RksvReceipt::TYPE_STORNO,
                $amounts,
                paymentId: $original->payment_id,
                stornoOfId: $original->id,
            );
        });
    }

    /**
     * Planer: Ausgefallene Kassen wiederherstellen und Monatsbelege
     * anlegen.
     */
    public function maintain(): void
    {
        foreach (CashRegister::query()->where('status', CashRegister::STATUS_ACTIVE)->get() as $register) {
            if ($register->failed_since) {
                $this->recover($register);
            }

            if (! $register->refresh()->failed_since) {
                try {
                    DB::transaction(fn () => $this->catchUpMonthly($register, requireSignature: true));
                } catch (SignatureDeviceException $exception) {
                    $this->markFailed($register, $exception);
                }
            }
        }
    }

    /**
     * Nach einem Ausfall: Sammelbeleg signieren. Gelingt das, ist die
     * Kasse wieder voll funktionsfähig.
     */
    public function recover(CashRegister $register): bool
    {
        try {
            DB::transaction(function () use ($register): void {
                $this->append($register, RksvReceipt::TYPE_COLLECTIVE, [], requireSignature: true);

                CashRegister::query()->whereKey($register->id)->update([
                    'failed_since' => null,
                    'last_error' => null,
                ]);
            });
        } catch (SignatureDeviceException $exception) {
            $register->update(['last_error' => $exception->getMessage()]);

            return false;
        }

        $register->refresh();

        return true;
    }

    /**
     * Monatsbelege für abgelaufene Monate nachholen (Dezember =
     * Jahresbeleg). Muss innerhalb einer Transaktion laufen.
     */
    private function catchUpMonthly(CashRegister $register, bool $requireSignature): void
    {
        $locked = CashRegister::query()->lockForUpdate()->findOrFail($register->id);

        $last = RksvReceipt::query()
            ->where('cash_register_id', $locked->id)
            ->orderByDesc('receipt_number')
            ->first();

        if (! $last) {
            return;
        }

        $timezone = (string) config('rksv.timezone');
        $month = $last->signed_at->copy()->setTimezone($timezone)->startOfMonth();
        $current = now()->setTimezone($timezone)->startOfMonth();

        $missing = 0;

        while ($month->lt($current) && $missing < self::MAX_CATCH_UP_MONTHS) {
            if (! $requireSignature && $locked->failed_since) {
                // Ausgefallen: Monatsbelege holt der Planer nach der Wiederherstellung nach
                return;
            }

            $type = $month->month === 12 ? RksvReceipt::TYPE_ANNUAL : RksvReceipt::TYPE_MONTHLY;

            if ($requireSignature) {
                $this->append($locked, $type, [], requireSignature: true);
            } else {
                try {
                    $this->append($locked, $type, [], requireSignature: true);
                } catch (SignatureDeviceException $exception) {
                    $this->markFailed($locked, $exception);

                    return;
                }
            }

            $locked->refresh();
            $month->addMonth();
            $missing++;
        }
    }

    /**
     * Hängt einen Beleg an die Kette an. Muss innerhalb einer
     * Transaktion laufen.
     *
     * @param  array<string, int>  $amounts  Cent je Satz (normal, reduced_1, reduced_2, zero, special)
     *
     * @throws SignatureDeviceException nur bei $requireSignature
     */
    private function append(
        CashRegister $register,
        string $type,
        array $amounts,
        ?int $paymentId = null,
        ?int $stornoOfId = null,
        bool $requireSignature = false,
    ): RksvReceipt {
        $register = CashRegister::query()->lockForUpdate()->findOrFail($register->id);

        $amounts = array_merge(
            ['normal' => 0, 'reduced_1' => 0, 'reduced_2' => 0, 'zero' => 0, 'special' => 0],
            $amounts,
        );

        $number = $register->last_receipt_number + 1;
        // Trainingsbelege verändern den Umsatzzähler nicht
        $turnover = $type === RksvReceipt::TYPE_TRAINING
            ? $register->turnover_cents
            : $register->turnover_cents + array_sum($amounts);
        $signedAt = Carbon::now();

        $counter = match ($type) {
            RksvReceipt::TYPE_STORNO => base64_encode(self::STORNO_COUNTER),
            RksvReceipt::TYPE_TRAINING => base64_encode(self::TRAINING_COUNTER),
            default => self::encryptTurnover($turnover, $register->register_id, (string) $number, $register->aesKeyRaw()),
        };

        $previous = $register->last_jws ?? $register->register_id;
        $chain = base64_encode(substr(hash('sha256', $previous, true), 0, 8));

        $payload = implode('_', [
            '',
            'R1-'.config('rksv.zda'),
            $register->register_id,
            (string) $number,
            $signedAt->copy()->setTimezone((string) config('rksv.timezone'))->format('Y-m-d\TH:i:s'),
            self::money($amounts['normal']),
            self::money($amounts['reduced_1']),
            self::money($amounts['reduced_2']),
            self::money($amounts['zero']),
            self::money($amounts['special']),
            $counter,
            (string) $register->certificate_serial,
            $chain,
        ]);

        $jws = null;
        $failed = false;

        if ($requireSignature || ! $register->failed_since) {
            try {
                $jws = $this->device($register)->signJws($payload);
            } catch (SignatureDeviceException $exception) {
                if ($requireSignature) {
                    throw $exception;
                }

                $this->markFailed($register, $exception);
            }
        }

        if ($jws === null) {
            $failed = true;
            $jws = Base64Url::encode(self::JWS_HEADER).'.'.Base64Url::encode($payload).'.'.Base64Url::encode(self::FAILED_SIGNATURE);
        }

        $receipt = RksvReceipt::query()->create([
            'cash_register_id' => $register->id,
            'receipt_number' => $number,
            'type' => $type,
            'payment_id' => $paymentId,
            'storno_of_id' => $stornoOfId,
            'signed_at' => $signedAt,
            'amount_normal' => $amounts['normal'] / 100,
            'amount_reduced_1' => $amounts['reduced_1'] / 100,
            'amount_reduced_2' => $amounts['reduced_2'] / 100,
            'amount_zero' => $amounts['zero'] / 100,
            'amount_special' => $amounts['special'] / 100,
            'turnover_cents' => $turnover,
            'jws' => $jws,
            'signature_failed' => $failed,
        ]);

        CashRegister::query()->whereKey($register->id)->update([
            'last_receipt_number' => $number,
            'turnover_cents' => $turnover,
            'last_jws' => $jws,
        ]);

        return $receipt->setRelation('cashRegister', $register->refresh());
    }

    private function markFailed(CashRegister $register, SignatureDeviceException $exception): void
    {
        Log::warning('RKSV: Signatur ausgefallen', [
            'cash_register' => $register->register_id,
            'error' => $exception->getMessage(),
        ]);

        CashRegister::query()->whereKey($register->id)->update([
            'failed_since' => $register->failed_since ?? now(),
            'last_error' => $exception->getMessage(),
        ]);

        $register->refresh();
    }

    /**
     * Umsatz je Steuersatz (Brutto) → Cent je RKSV-Satz.
     *
     * @param  array<int, array{rate: float|int|string|null, gross: float|int|string}>  $taxes
     * @return array<string, int>
     */
    private function amounts(array $taxes): array
    {
        $amounts = ['normal' => 0, 'reduced_1' => 0, 'reduced_2' => 0, 'zero' => 0, 'special' => 0];

        foreach ($taxes as $tax) {
            $slot = match (TaxRate::key($tax['rate'] ?? null)) {
                '20' => 'normal',
                '10' => 'reduced_1',
                '13' => 'reduced_2',
                '0' => 'zero',
                default => 'special',
            };

            $amounts[$slot] += (int) round((float) $tax['gross'] * 100);
        }

        return $amounts;
    }

    /**
     * Umsatzzähler (Cent, 8 Byte vorzeichenbehaftet) mit AES-256-ICM
     * verschlüsseln. IV = erste 16 Byte von SHA-256(Kassen-ID + Belegnummer).
     */
    public static function encryptTurnover(int $cents, string $registerId, string $number, string $key): string
    {
        $iv = substr(hash('sha256', $registerId.$number, true), 0, 16);

        $encrypted = openssl_encrypt(pack('J', $cents), 'aes-256-ctr', $key, OPENSSL_RAW_DATA, $iv);

        if ($encrypted === false) {
            throw new RuntimeException('Umsatzzähler konnte nicht verschlüsselt werden.');
        }

        return base64_encode($encrypted);
    }

    public static function decryptTurnover(string $encrypted, string $registerId, string $number, string $key): int
    {
        $iv = substr(hash('sha256', $registerId.$number, true), 0, 16);

        $plain = openssl_decrypt(base64_decode($encrypted), 'aes-256-ctr', $key, OPENSSL_RAW_DATA, $iv);

        return unpack('J', $plain)[1];
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }
}
