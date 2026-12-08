<?php

namespace App\Services\SumUp;

use App\Models\SumUpCredential;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SumUp-Zugangsdaten: im Admin gepflegte Werte haben Vorrang, sonst
 * gilt die .env (config/services.php). Geheimnisse werden nie
 * vollständig angezeigt, nur maskiert.
 */
class SumUpSettings
{
    /**
     * Im Admin pflegbare Felder.
     *
     * @var array<string, array{label: string, secret: bool, env: string}>
     */
    public const FIELDS = [
        'merchant_code' => ['label' => 'Händlercode', 'secret' => false, 'env' => 'SUMUP_MERCHANT_CODE'],
        'api_key' => ['label' => 'API-Key', 'secret' => true, 'env' => 'SUMUP_API_KEY'],
        'affiliate_app_id' => ['label' => 'Affiliate App-ID', 'secret' => false, 'env' => 'SUMUP_AFFILIATE_APP_ID'],
        'affiliate_key' => ['label' => 'Affiliate Key', 'secret' => true, 'env' => 'SUMUP_AFFILIATE_KEY'],
        'oauth_client_id' => ['label' => 'OAuth Client-ID', 'secret' => false, 'env' => 'SUMUP_OAUTH_CLIENT_ID'],
        'oauth_client_secret' => ['label' => 'OAuth Client-Secret', 'secret' => true, 'env' => 'SUMUP_OAUTH_CLIENT_SECRET'],
    ];

    /** @var array<string, string>|null */
    private ?array $stored = null;

    public function get(string $field): string
    {
        $this->assertField($field);

        return $this->stored()[$field]
            ?? (string) config('services.sumup.'.$field);
    }

    /**
     * Woher der aktuelle Wert kommt: 'admin', 'env' oder null (leer).
     */
    public function source(string $field): ?string
    {
        $this->assertField($field);

        if (isset($this->stored()[$field])) {
            return 'admin';
        }

        return filled(config('services.sumup.'.$field)) ? 'env' : null;
    }

    /**
     * Anzeigewert: Geheimnisse nur Anfang/Ende.
     */
    public function display(string $field): string
    {
        $value = $this->get($field);

        if ($value === '' || ! self::FIELDS[$field]['secret']) {
            return $value;
        }

        return mb_strlen($value) > 14
            ? mb_substr($value, 0, 7).'…'.mb_substr($value, -4)
            : '••••••';
    }

    /**
     * @param  array<string, string>  $values  Feld => neuer Wert
     * @param  list<string>  $clear  Felder, die wieder aus der .env kommen
     */
    public function update(array $values, array $clear = [], ?int $userId = null): void
    {
        DB::transaction(function () use ($values, $clear, $userId): void {
            foreach ($values as $field => $value) {
                $this->assertField($field);

                SumUpCredential::query()->updateOrCreate(
                    ['key' => $field],
                    ['value' => $value, 'updated_by' => $userId],
                );
            }

            foreach ($clear as $field) {
                $this->assertField($field);

                SumUpCredential::query()->where('key', $field)->delete();
            }
        });

        $this->stored = null;
    }

    /**
     * @return array<string, string>
     */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            $this->stored = SumUpCredential::query()
                ->get()
                ->filter(fn (SumUpCredential $credential) => $credential->value !== '')
                ->mapWithKeys(fn (SumUpCredential $credential) => [$credential->key => $credential->value])
                ->all();
        } catch (Throwable $exception) {
            // z. B. vor der Migration: nur .env verwenden
            report($exception);

            return [];
        }

        return $this->stored;
    }

    private function assertField(string $field): void
    {
        if (! array_key_exists($field, self::FIELDS)) {
            throw new \InvalidArgumentException("Unbekanntes SumUp-Feld: {$field}");
        }
    }
}
