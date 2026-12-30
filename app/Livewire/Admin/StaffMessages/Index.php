<?php

namespace App\Livewire\Admin\StaffMessages;

use App\Enums\DeviceStatus;
use App\Events\StaffMessageSent;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\StaffMessage;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

/**
 * Nachrichten an Kellner (Kassen/App) und Arbeitsplätze senden.
 * Für Admins und Mitarbeiter.
 */
class Index extends Component
{
    public string $body = '';

    public string $audience = StaffMessage::AUDIENCE_ALL;

    public string $area = StaffMessage::AREA_SERVICE;

    /** @var array<int, int|string> */
    public array $deviceIds = [];

    public function send(ActivityLogger $activityLogger): void
    {
        abort_if(auth()->user()?->isClubPaused(), 403, 'Dein Verein ist gerade pausiert.');

        $this->body = trim($this->body);

        $validated = $this->validate([
            'body' => ['required', 'string', 'max:'.StaffMessage::MAX_LENGTH],
            'audience' => ['required', Rule::in([
                StaffMessage::AUDIENCE_ALL,
                StaffMessage::AUDIENCE_AREA,
                StaffMessage::AUDIENCE_DEVICES,
            ])],
            'area' => ['required_if:audience,'.StaffMessage::AUDIENCE_AREA, Rule::in(array_keys(StaffMessage::areaLabels()))],
            'deviceIds' => ['required_if:audience,'.StaffMessage::AUDIENCE_DEVICES, 'array'],
            'deviceIds.*' => ['integer', Rule::exists('devices', 'id')->where('status', DeviceStatus::Approved->value)],
        ], [
            'body.required' => 'Bitte eine Nachricht eingeben.',
            'deviceIds.required_if' => 'Bitte mindestens ein Gerät auswählen.',
        ]);

        $message = DB::transaction(function () use ($validated): StaffMessage {
            $message = StaffMessage::create([
                'body' => $validated['body'],
                'audience' => $validated['audience'],
                'area' => $validated['audience'] === StaffMessage::AUDIENCE_AREA ? $validated['area'] : null,
                'sent_by' => auth()->id(),
            ]);

            if ($message->audience === StaffMessage::AUDIENCE_DEVICES) {
                $message->devices()->sync(array_map('intval', $validated['deviceIds']));
            }

            return $message;
        });

        $activityLogger->log(
            ActivityLog::STAFF_MESSAGE_SENT,
            'Nachricht an '.$message->audienceLabel().': „'.Str::limit($message->body, 80).'“',
            $message,
        );

        /*
         * Reverb ist nur das Sofort-Signal; die Kassen fragen ohnehin
         * regelmäßig nach. Ein Fehler beim Versand darf das Senden
         * nicht scheitern lassen.
         */
        try {
            StaffMessageSent::dispatch();
        } catch (Throwable $exception) {
            report($exception);
        }

        $this->reset('body', 'deviceIds');

        session()->flash('messageSent', 'Nachricht gesendet.');
    }

    public function render()
    {
        return view('livewire.admin.staff-messages.index', [
            'devices' => Device::query()
                ->where('status', DeviceStatus::Approved)
                ->orderBy('name')
                ->get(['id', 'name', 'last_seen_at']),
            'paused' => auth()->user()?->isClubPaused() ?? false,
            // Vereins-Benutzer: nur Nachrichten aus dem eigenen Verein
            'messages' => StaffMessage::query()
                ->when(auth()->user()?->club_id, fn ($query, $clubId) => $query->whereHas('sender', fn ($sender) => $sender->where('club_id', $clubId)))
                ->with(['sender', 'devices', 'reads.device', 'reads.user'])
                ->latest()
                ->latest('id')
                ->limit(30)
                ->get(),
            'areaLabels' => StaffMessage::areaLabels(),
        ])->layout('components.layouts.app');
    }
}
