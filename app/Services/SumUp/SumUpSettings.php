<?php

namespace App\Services\SumUp;

use App\Models\Club;
use App\Models\SumUpCredential;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SumUp-Zugangsdaten je Verein: im Admin gepflegte Werte haben
 * Vorrang. Der Standardverein fällt auf die .env (config/services.php)
 * zurück. Andere Vereine übernehmen nur die App-Daten (SHARED) vom
 * Standardverein – Händlercode und API-Key nie, sonst landete Geld
 * auf dem Konto eines anderen Vereins. Geheimnisse werden nie
 * vollständig angezeigt, nur maskiert.
 */
class SumUpSettings
{
    /*
     * Gehören zur WolfCash-App (OAuth-App, Affiliate-Key), nicht zu
     * einem Händlerkonto, und gelten daher für alle Vereine.
     */
    public const SHARED = ['affiliate_app_id', 'affiliate_key', 'oauth_client_id', 'oauth_client_secret'];

    /**
     * Gespeicherte Vereins-ID (NULL = Standardverein).
     */
    private ?int $clubId = null;

    /**
     * Einstellungen eines Vereins (NULL = Standardverein).
     */
    public function forClub(Club|int|string|null $club): self
    {
        $clubId = Club::normalizeId($club);

        if ($clubId === $this->clubId) {
            return $this;
        }

        $settings = new self;
        $settings->clubId = $clubId;

        return $settings;
    }

    public function clubId(): ?int
    {
        return $this->clubId;
    }

    public function club(): Club
    {
        return Club::resolve($this->clubId);
    }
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

        if (isset($this->stored()[$field])) {
            return $this->stored()[$field];
        }

        if ($this->clubId === null) {
            return (string) config('services.sumup.'.$field);
        }

        return in_array($field, self::SHARED, true)
            ? $this->forClub(null)->get($field)
            : '';
    }

    /**
     * Woher der aktuelle Wert kommt: 'admin', 'env', 'default'
     * (vom Standardverein übernommen) oder null (leer).
     */
    public function source(string $field): ?string
    {
        $this->assertField($field);

        if (isset($this->stored()[$field])) {
            return 'admin';
        }

        if ($this->clubId !== null) {
            return in_array($field, self::SHARED, true) && $this->forClub(null)->source($field) !== null
                ? 'default'
                : null;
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

                $existing = $this->query()->where('key', $field)->first();

                if ($existing) {
                    $existing->update(['value' => $value, 'updated_by' => $userId]);
                } else {
                    SumUpCredential::query()->create([
                        'club_id' => $this->clubId,
                        'key' => $field,
                        'value' => $value,
                        'updated_by' => $userId,
                    ]);
                }
            }

            foreach ($clear as $field) {
                $this->assertField($field);

                $this->query()->where('key', $field)->delete();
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
            $this->stored = $this->query()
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

    /**
     * @return \Illuminate\Database\Eloquent\Builder<SumUpCredential>
     */
    private function query()
    {
        return SumUpCredential::query()->when(
            $this->clubId === null,
            fn ($query) => $query->whereNull('club_id'),
            fn ($query) => $query->where('club_id', $this->clubId),
        );
    }

    private function assertField(string $field): void
    {
        if (! array_key_exists($field, self::FIELDS)) {
            throw new \InvalidArgumentException("Unbekanntes SumUp-Feld: {$field}");
        }
    }
}
