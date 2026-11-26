<?php

namespace App\Livewire\Admin\CardReaders;

use App\Enums\DeviceStatus;
use App\Models\ActivityLog;
use App\Models\CardReader;
use App\Models\Device;
use App\Services\ActivityLogger;
use App\Services\SumUp\SumUpClient;
use App\Services\SumUp\SumUpException;
use App\Services\SumUp\SumUpOAuth;
use Livewire\Component;

/**
 * SumUp-Solo-Terminals koppeln und Kassengeräten zuordnen; SumUp-Konto
 * für Tap to Pay verbinden.
 */
class Index extends Component
{
    public string $pairingCode = '';

    public string $name = '';

    /**
     * Zuletzt abgefragter Status je Terminal (CardReader-ID).
     *
     * @var array<int, array{online: bool, label: string}>
     */
    public array $statuses = [];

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

    public function render(SumUpClient $sumUp, SumUpOAuth $oauth)
    {
        return view('livewire.admin.card-readers.index', [
            'configured' => $sumUp->isConfigured(),
            'oauthConfigured' => $oauth->isConfigured(),
            'affiliateConfigured' => filled(config('services.sumup.affiliate_key')),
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
