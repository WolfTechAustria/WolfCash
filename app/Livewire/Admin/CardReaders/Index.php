<?php

namespace App\Livewire\Admin\CardReaders;

use App\Enums\DeviceStatus;
use App\Livewire\Concerns\AdminOnly;
use App\Models\ActivityLog;
use App\Models\CardReader;
use App\Models\Device;
use App\Services\ActivityLogger;
use App\Services\SumUp\SumUpClient;
use App\Services\SumUp\SumUpException;
use App\Services\SumUp\SumUpOAuth;
use App\Services\SumUp\SumUpSettings;
use Livewire\Component;

/**
 * SumUp-Solo-Terminals koppeln und Kassengeräten zuordnen; SumUp-Konto
 * für Tap to Pay verbinden.
 */
class Index extends Component
{
    use AdminOnly;

    public string $pairingCode = '';

    public string $name = '';

    /**
     * Zuletzt abgefragter Status je Terminal (CardReader-ID).
     *
     * @var array<int, array{online: bool, label: string}>
     */
    public array $statuses = [];

    /**
     * Formular SumUp-Zugangsdaten. Geheimnisse bleiben leer; leer
     * gelassen ändert sie nicht.
     *
     * @var array<string, string>
     */
    public array $credentials = [];

    public function mount(SumUpSettings $settings): void
    {
        $this->fillCredentials($settings);
    }

    public function saveCredentials(
        SumUpSettings $settings,
        SumUpClient $sumUp,
        SumUpOAuth $oauth,
        ActivityLogger $activityLogger,
    ): void {
        $this->resetErrorBag();

        $this->validate([
            'credentials.merchant_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{4,20}$/'],
            'credentials.*' => ['nullable', 'string', 'max:255', 'not_regex:/\s/'],
        ], [
            'credentials.merchant_code.regex' => 'Der Händlercode besteht aus 4–20 Buchstaben/Ziffern.',
            'credentials.*.not_regex' => 'Bitte ohne Leerzeichen eingeben.',
        ]);

        $values = [];
        $clear = [];

        foreach (SumUpSettings::FIELDS as $field => $meta) {
            $value = trim((string) ($this->credentials[$field] ?? ''));

            if ($field === 'merchant_code') {
                $value = strtoupper($value);
            }

            if ($meta['secret']) {
                // Leer = unverändert
                if ($value !== '' && $value !== $settings->get($field)) {
                    $values[$field] = $value;
                }

                continue;
            }

            if ($value === '') {
                if ($settings->source($field) === 'admin') {
                    $clear[] = $field;
                }
            } elseif ($value !== $settings->get($field)) {
                $values[$field] = $value;
            }
        }

        if ($values === [] && $clear === []) {
            session()->flash('credentialsSaved', 'Keine Änderungen.');

            return;
        }

        $this->applyCredentials($values, $clear, $settings, $sumUp, $oauth, $activityLogger);
    }

    /**
     * Admin-Wert entfernen: das Feld kommt wieder aus der .env.
     */
    public function resetCredential(
        string $field,
        SumUpSettings $settings,
        SumUpClient $sumUp,
        SumUpOAuth $oauth,
        ActivityLogger $activityLogger,
    ): void {
        $this->resetErrorBag();

        if (! array_key_exists($field, SumUpSettings::FIELDS) || $settings->source($field) !== 'admin') {
            return;
        }

        $this->applyCredentials([], [$field], $settings, $sumUp, $oauth, $activityLogger);
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $clear
     */
    private function applyCredentials(
        array $values,
        array $clear,
        SumUpSettings $settings,
        SumUpClient $sumUp,
        SumUpOAuth $oauth,
        ActivityLogger $activityLogger,
    ): void {
        $candidate = fn (string $field): string => $values[$field]
            ?? (in_array($field, $clear, true)
                ? (string) config('services.sumup.'.$field)
                : $settings->get($field));

        $changed = [...array_keys($values), ...$clear];

        /*
         * API-Key und Händlercode müssen zusammenpassen, sonst würde
         * jede Kartenzahlung erst an der Kasse scheitern.
         */
        if (
            array_intersect(['api_key', 'merchant_code'], $changed) !== []
            && filled($candidate('api_key'))
            && filled($candidate('merchant_code'))
        ) {
            try {
                $sumUp->verifyCredentials($candidate('api_key'), $candidate('merchant_code'));
            } catch (SumUpException $exception) {
                $this->addError(
                    'credentials.'.(in_array('api_key', $changed, true) ? 'api_key' : 'merchant_code'),
                    'Nicht gespeichert: '.$exception->getMessage()
                );

                return;
            }
        }

        $previousMerchant = $settings->get('merchant_code');

        $settings->update($values, $clear, auth()->id());

        $merchant = $settings->get('merchant_code');

        $activityLogger->log(
            ActivityLog::SETTINGS_UPDATED,
            'SumUp-Zugangsdaten geändert: '.collect($changed)
                ->map(fn (string $field) => SumUpSettings::FIELDS[$field]['label'])
                ->implode(', '),
            properties: [
                // Nur Feldnamen, keine Werte (Geheimnisse)
                'sumup_fields' => $changed,
                'reset_to_env' => $clear,
            ],
        );

        /*
         * Anderes Konto: die Tap-to-Pay-Verbindung gehört zum alten
         * Händler und wird getrennt.
         */
        $connection = $oauth->connection();

        if (
            $connection
            && strcasecmp($previousMerchant, $merchant) !== 0
            && strcasecmp($connection->merchant_code, $merchant) !== 0
        ) {
            $oauth->disconnect();

            $activityLogger->log(
                ActivityLog::SUMUP_DISCONNECTED,
                "SumUp-Konto {$connection->merchant_code} für Tap to Pay getrennt (Händlercode geändert)",
            );
        }

        $this->fillCredentials($settings);

        session()->flash('credentialsSaved', 'SumUp-Zugangsdaten gespeichert.');
    }

    private function fillCredentials(SumUpSettings $settings): void
    {
        $this->credentials = collect(SumUpSettings::FIELDS)
            ->map(fn (array $meta, string $field) => $meta['secret'] ? '' : $settings->get($field))
            ->all();
    }

    public function pair(SumUpClient $sumUp, ActivityLogger $activityLogger): void
    {
        $validated = $this->validate([
            'pairingCode' => ['required', 'string', 'alpha_num', 'between:4,16'],
            'name' => ['required', 'string', 'max:100'],
        ], [], [
            'pairingCode' => 'Pairing-Code',
            'name' => 'Name',
        ]);

        try {
            $reader = $sumUp->createReader(
                strtoupper($validated['pairingCode']),
                $validated['name']
            );
        } catch (SumUpException $exception) {
            $this->addError('pairingCode', 'Koppeln fehlgeschlagen: '.$exception->getMessage());

            return;
        }

        $cardReader = CardReader::updateOrCreate(
            ['sumup_reader_id' => $reader['id']],
            [
                'name' => $reader['name'] ?? $validated['name'],
                'serial_number' => $reader['device']['identifier'] ?? null,
                'model' => $reader['device']['model'] ?? null,
            ]
        );

        $activityLogger->log(
            ActivityLog::CARD_READER_PAIRED,
            "Kartenterminal „{$cardReader->name}“ gekoppelt",
            $cardReader,
        );

        $this->reset('pairingCode', 'name');
    }

    public function assign(int $readerId, ?string $deviceId): void
    {
        $cardReader = CardReader::findOrFail($readerId);

        $deviceId = $deviceId === '' || $deviceId === null
            ? null
            : (int) $deviceId;

        /*
         * Ein Gerät hat höchstens ein Terminal: eine bestehende
         * Zuordnung wird übernommen.
         */
        if ($deviceId !== null) {
            CardReader::query()
                ->where('device_id', $deviceId)
                ->whereKeyNot($cardReader->id)
                ->update(['device_id' => null]);
        }

        $cardReader->update(['device_id' => $deviceId]);
    }

    public function checkStatus(int $readerId, SumUpClient $sumUp): void
    {
        $cardReader = CardReader::findOrFail($readerId);

        try {
            $status = $sumUp->readerStatus($cardReader->sumup_reader_id);
        } catch (SumUpException $exception) {
            $this->statuses[$readerId] = [
                'online' => false,
                'label' => 'Fehler: '.$exception->getMessage(),
            ];

            return;
        }

        $online = ($status['status'] ?? null) === 'ONLINE';

        $this->statuses[$readerId] = [
            'online' => $online,
            'label' => trim(
                ($online ? 'Online' : 'Offline')
                .(isset($status['battery_level']) ? sprintf(' · Akku %d %%', $status['battery_level']) : '')
                .(isset($status['state']) && $online ? ' · '.$status['state'] : '')
            ),
        ];
    }

    public function remove(int $readerId, SumUpClient $sumUp, ActivityLogger $activityLogger): void
    {
        $cardReader = CardReader::findOrFail($readerId);

        try {
            $sumUp->deleteReader($cardReader->sumup_reader_id);
        } catch (SumUpException $exception) {
            // Bei SumUp bereits entfernt: lokal trotzdem löschen.
            if ($exception->status !== 404) {
                $this->addError('remove', 'Entfernen fehlgeschlagen: '.$exception->getMessage());

                return;
            }
        }

        $activityLogger->log(
            ActivityLog::CARD_READER_REMOVED,
            "Kartenterminal „{$cardReader->name}“ entfernt",
            $cardReader,
        );

        $cardReader->delete();

        unset($this->statuses[$readerId]);
    }

    /**
     * Trennt das per OAuth verbundene SumUp-Konto: Geräte bekommen
     * danach keine Tap-to-Pay-Tokens mehr.
     */
    public function disconnectSumUp(SumUpOAuth $oauth, ActivityLogger $activityLogger): void
    {
        $connection = $oauth->connection();

        if (! $connection) {
            return;
        }

        $oauth->disconnect();

        $activityLogger->log(
            ActivityLog::SUMUP_DISCONNECTED,
            "SumUp-Konto {$connection->merchant_code} für Tap to Pay getrennt",
        );
    }

    public function render(SumUpClient $sumUp, SumUpOAuth $oauth, SumUpSettings $settings)
    {
        return view('livewire.admin.card-readers.index', [
            'configured' => $sumUp->isConfigured(),
            'oauthConfigured' => $oauth->isConfigured(),
            'affiliateConfigured' => filled($settings->get('affiliate_key')),
            'credentialFields' => collect(SumUpSettings::FIELDS)
                ->map(fn (array $meta, string $field) => $meta + [
                    'source' => $settings->source($field),
                    'display' => $settings->display($field),
                ])
                ->all(),
            'connection' => $oauth->connection(),
            'redirectUri' => $oauth->redirectUri(),
            'readers' => CardReader::query()->with('device')->orderBy('name')->get(),
            'devices' => Device::query()
                ->where('status', DeviceStatus::Approved)
                ->orderBy('name')
                ->get(['id', 'name']),
        ])->layout('components.layouts.app');
    }
}
