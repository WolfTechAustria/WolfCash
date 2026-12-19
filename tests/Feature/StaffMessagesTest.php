<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Events\StaffMessageSent;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\StaffMessages\Index as StaffMessagesIndex;
use App\Livewire\Floor\StaffMessages;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\StaffMessage;
use App\Models\StaffMessageRead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class StaffMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function device(string $name, DeviceStatus $status = DeviceStatus::Approved): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => $name,
            'platform' => 'android',
            'status' => $status,
        ]);
    }

    private function floor(Device $device, string $area = StaffMessage::AREA_SERVICE)
    {
        return Livewire::withCookies([EnsureFloorDevice::COOKIE => $device->fingerprint])
            ->test(StaffMessages::class, ['area' => $area]);
    }

    private function message(string $body, string $audience = StaffMessage::AUDIENCE_ALL, ?string $area = null): StaffMessage
    {
        return StaffMessage::create([
            'body' => $body,
            'audience' => $audience,
            'area' => $area,
        ]);
    }

    public function test_staff_member_sends_message_to_all(): void
    {
        Event::fake([StaffMessageSent::class]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(StaffMessagesIndex::class)
            ->set('body', '  Tisch 12 wartet auf die Rechnung  ')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Tisch 12 wartet auf die Rechnung');

        $message = StaffMessage::sole();

        $this->assertSame('Tisch 12 wartet auf die Rechnung', $message->body);
        $this->assertSame(StaffMessage::AUDIENCE_ALL, $message->audience);
        Event::assertDispatched(StaffMessageSent::class);
        $this->assertSame(1, ActivityLog::where('event', ActivityLog::STAFF_MESSAGE_SENT)->count());
    }

    public function test_admin_page_is_reachable_for_staff(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]))
            ->get(route('admin.messages'))
            ->assertOk()
            ->assertSee('Nachrichten');
    }

    public function test_validation_requires_body_and_devices(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(StaffMessagesIndex::class)
            ->set('body', '')
            ->call('send')
            ->assertHasErrors(['body' => 'required']);

        Livewire::test(StaffMessagesIndex::class)
            ->set('body', 'Hallo')
            ->set('audience', StaffMessage::AUDIENCE_DEVICES)
            ->set('deviceIds', [])
            ->call('send')
            ->assertHasErrors(['deviceIds']);

        $blocked = $this->device('Gesperrt', DeviceStatus::Blocked);

        Livewire::test(StaffMessagesIndex::class)
            ->set('body', 'Hallo')
            ->set('audience', StaffMessage::AUDIENCE_DEVICES)
            ->set('deviceIds', [$blocked->id])
            ->call('send')
            ->assertHasErrors(['deviceIds.0']);

        $this->assertSame(0, StaffMessage::count());
    }

    public function test_device_sees_message_until_marked_read(): void
    {
        $device = $this->device('Kellner Anna');
        $first = $this->message('Erste Nachricht');
        $second = $this->message('Zweite Nachricht');

        $component = $this->floor($device)
            ->assertSee('Erste Nachricht')
            ->assertDontSee('Zweite Nachricht')
            ->assertSee('nächste Nachricht (1)');

        $component->call('markRead', $first->id)
            ->assertSee('Zweite Nachricht')
            ->call('markRead', $second->id)
            ->assertDontSee('Zweite Nachricht');

        $this->assertSame(2, StaffMessageRead::where('device_id', $device->id)->count());

        // Andere Geräte sehen die Nachricht weiterhin.
        $this->floor($this->device('Kellner Ben'))->assertSee('Erste Nachricht');
    }

    public function test_area_and_device_targeting(): void
    {
        $anna = $this->device('Kellner Anna');
        $ben = $this->device('Kellner Ben');
        $kitchen = $this->device('Küche');

        $this->message('Nur Küche', StaffMessage::AUDIENCE_AREA, StaffMessage::AREA_KITCHEN);

        $personal = $this->message('Nur Anna', StaffMessage::AUDIENCE_DEVICES);
        $personal->devices()->attach($anna);

        $this->floor($anna)->assertSee('Nur Anna')->assertDontSee('Nur Küche');
        $this->floor($ben)->assertDontSee('Nur Anna')->assertDontSee('Nur Küche');
        $this->floor($kitchen, StaffMessage::AREA_KITCHEN)->assertSee('Nur Küche')->assertDontSee('Nur Anna');
    }

    public function test_cannot_mark_foreign_message_as_read(): void
    {
        $anna = $this->device('Kellner Anna');
        $ben = $this->device('Kellner Ben');

        $personal = $this->message('Nur Anna', StaffMessage::AUDIENCE_DEVICES);
        $personal->devices()->attach($anna);

        $this->floor($ben)->call('markRead', $personal->id);

        $this->assertSame(0, StaffMessageRead::count());
    }

    public function test_old_messages_are_not_shown(): void
    {
        $message = $this->message('Von gestern');
        $message->forceFill(['created_at' => now()->subHours(StaffMessage::VISIBLE_HOURS + 1)])->save();

        $this->floor($this->device('Kellner Anna'))->assertDontSee('Von gestern');
    }

    public function test_blocked_device_sees_nothing(): void
    {
        $this->message('Geheim');

        $this->floor($this->device('Alt', DeviceStatus::Blocked))->assertDontSee('Geheim');
    }

    public function test_logged_in_user_without_device_reads_as_user(): void
    {
        $user = User::factory()->create();
        $message = $this->message('An alle');

        $this->actingAs($user);

        Livewire::test(StaffMessages::class)
            ->assertSee('An alle')
            ->call('markRead', $message->id)
            ->assertDontSee('An alle');

        $this->assertSame($user->id, StaffMessageRead::sole()->user_id);
    }

    public function test_pos_page_contains_message_popup_and_connection_monitor(): void
    {
        $device = $this->device('Kellner Anna');
        $this->message('Bitte Tisch 4 abräumen');

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('Bitte Tisch 4 abräumen')
            ->assertSee('data-connection-monitor', false);
    }

    public function test_app_session_sees_message_on_pos_page(): void
    {
        $device = $this->device('iPhone');
        $this->message('Nachricht für die App');

        $this->withSession(['mobile_device_id' => $device->id, 'mobile_device_uuid' => $device->uuid])
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('Nachricht für die App');
    }

    public function test_admin_list_shows_readers(): void
    {
        $this->actingAs(User::factory()->create());

        $device = $this->device('Kellner Anna');
        $message = $this->message('Schon gelesen');

        StaffMessageRead::create([
            'staff_message_id' => $message->id,
            'device_id' => $device->id,
            'read_at' => now(),
        ]);

        Livewire::test(StaffMessagesIndex::class)
            ->assertSee('gelesen: Kellner Anna');
    }
}
