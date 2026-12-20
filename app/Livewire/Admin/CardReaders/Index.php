<?php

namespace App\Livewire\Admin\CardReaders;

use App\Enums\DeviceStatus;
use App\Livewire\Concerns\ClubAdminOnly;
use App\Models\ActivityLog;
use App\Models\CardReader;
use App\Models\Club;
use App\Models\Device;
use App\Services\ActivityLogger;
use App\Services\SumUp\SumUpClient;
use App\Services\SumUp\SumUpException;
use App\Services\SumUp\SumUpOAuth;
use App\Services\SumUp\SumUpSettings;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * SumUp-Solo-Terminals koppeln und Kassengeräten zuordnen; SumUp-Konto
 * für Tap to Pay verbinden. Bei mehreren Vereinen gilt alles für den
 * oben gewählten Verein; Vereins-Admins sehen nur ihren eigenen.
 */
class Index extends Component
{
    use ClubAdminOnly;

    /**
     * Gewählter Verein (ID; leer = Standardverein bzw. eigener Verein).
     */
    #[Url(as: 'club')]
    public ?int $clubId = null;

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

    public function mount(): void
    {
        // Standardverein ohne ?club= in der Adresse
        $this->clubId = $this->club()->is_default ? null : $this->club()->id;

        $this->fillCredentials($this->settings());
    }

    public function updatedClubId(): void
    {
        // Standardverein ohne ?club= in der Adresse
        $this->clubId = $this->club()->is_default ? null : $this->club()->id;
        $this->statuses = [];
        $this->resetErrorBag();

        $this->fillCredentials($this->settings());
    }

    /**
     * Gewählter Verein; Vereins-Admins immer der eigene.
     */
    private function club(): Club
    {
        $user = auth()->user();

        if (! $user->isAdmin()) {
            return Club::resolve($user->club_id);
        }

        return Club::resolve($this->clubId);
    }

    private function settings(): SumUpSettings
    {
        return app(SumUpSettings::class)->forClub($this->club());
    }

    private function sumUp(): SumUpClient
    {
        return app(SumUpClient::class)->forClub($this->club());
    }

    private function oauth(): SumUpOAuth
    {
        return app(SumUpOAuth::class)->forClub($this->club());
    }

    /**
     * Terminal des gewählten Vereins (fremde Terminals: 404).
     */
    private function reader(int $readerId): CardReader
    {
        return $this->club()
            ->constrain(CardReader::query())
            ->findOrFail($readerId);
    }

    public function saveCredentials(ActivityLogger $activityLogger): void
    {
        $settings = $this->settings();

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

        $this->applyCredentials($values, $clear, $settings, $activityLogger);
    }

    /**
     * Admin-Wert entfernen: das Feld kommt wieder aus der .env bzw.
     * (andere Vereine, App-Daten) vom Standardverein.
     */
    public function resetCredential(string $field, ActivityLogger $activityLogger): void
    {
        $settings = $this->settings();

        $this->resetErrorBag();

        if (! array_key_exists($field, SumUpSettings::FIELDS) || $settings->source($field) !== 'admin') {
            return;
        }

        $this->applyCredentials([], [$field], $settings, $activityLogger);
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $clear
     */
    private function applyCredentials(
        array $values,
        array $clear,
        SumUpSettings $settings,
        ActivityLogger $activityLogger,
    ): void {
        $sumUp = $this->sumUp();
        $oauth = $this->oauth();

        // Wert nach dem Entfernen des Admin-Werts
        $fallback = fn (string $field): string => $settings->clubId() === null
            ? (string) config('services.sumup.'.$field)
            : (in_array($field, SumUpSettings::SHARED, true) ? $settings->forClub(null)->get($field) : '');

        $candidate = fn (string $field): string => $values[$field]
            ?? (in_array($field, $clear, true)
                ? $fallback($field)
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
                ->implode(', ')
                .(Club::isMulti() ? ' ('.$this->club()->name.')' : ''),
            properties: [
                'club_id' => $this->club()->id,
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

    public function pair(ActivityLogger $activityLogger): void
    {
        $sumUp = $this->sumUp();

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
                // gekoppelt mit dem SumUp-Konto dieses Vereins
                'club_id' => Club::normalizeId($this->club()),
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
        $cardReader = $this->reader($readerId);

        $deviceId = $deviceId === '' || $deviceId === null
            ? null
            : (int) $deviceId;

        /*
         * Ein Gerät hat je Verein höchstens ein Terminal: eine
         * bestehende Zuordnung dieses Vereins wird übernommen.
         */
        if ($deviceId !== null) {
            Club::resolve($cardReader->club_id)
                ->constrain(CardReader::query())
                ->where('device_id', $deviceId)
                ->whereKeyNot($cardReader->id)
                ->update(['device_id' => null]);
        }

        $cardReader->update(['device_id' => $deviceId]);
    }

    public function checkStatus(int $readerId): void
    {
        $cardReader = $this->reader($readerId);

        try {
            $status = $this->sumUp()->readerStatus($cardReader->sumup_reader_id);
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

    public function remove(int $readerId, ActivityLogger $activityLogger): void
    {
        $cardReader = $this->reader($readerId);

        try {
            $this->sumUp()->deleteReader($cardReader->sumup_reader_id);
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
    public function disconnectSumUp(ActivityLogger $activityLogger): void
    {
        $oauth = $this->oauth();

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

    public function render()
    {
        $sumUp = $this->sumUp();
        $oauth = $this->oauth();
        $settings = $this->settings();
        $club = $this->club();

        return view('livewire.admin.card-readers.index', [
            'club' => $club,
            'clubs' => auth()->user()->isAdmin() && Club::isMulti() ? Club::ordered() : collect(),
            'isDefaultClub' => $club->is_default,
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
            'readers' => $club->constrain(CardReader::query())->with('device')->orderBy('name')->get(),
            'devices' => Device::query()
                ->where('status', DeviceStatus::Approved)
                ->orderBy('name')
                ->get(['id', 'name']),
        ])->layout('components.layouts.app');
    }
}
