<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\Devices\Index as Devices;
use App\Models\ActivityLog;
use App\Models\CardReader;
use App\Models\Club;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Table;
use App\Models\Order;
use App\Models\User;
use App\Services\SystemResetService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Geräte löschen, Löschsperre für Stammgeräte und Geräteverwaltung für
 * Vereins-Admins.
 */
class DeviceManagementTest extends TestCase
{
    use RefreshDatabase;

    private function device(string $name, DeviceStatus $status = DeviceStatus::Approved, ?Club $club = null): Device
    {
        return Device::create([
            'name' => $name,
            'fingerprint' => (string) Str::uuid(),
            'platform' => 'android',
            'status' => $status,
            'club_id' => $club?->id,
            'api_token' => $status === DeviceStatus::Approved ? Str::random(80) : null,
        ]);
    }

    private function payment(Device $device): Payment
    {
        $table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_PAID]);

        return Payment::create([
            'order_id' => $order->id,
            'device_id' => $device->id,
            'amount' => 12,
            'payment_method' => Payment::CASH,
            'status' => 'completed',
        ]);
    }

    private function clubAdmin(Club $club): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $club->id]);
    }

    public function test_deleted_device_loses_access_and_can_register_again(): void
    {
        $device = $this->device('Kellner-Handy');
        $fingerprint = $device->fingerprint;
        $token = $device->api_token;
        $reader = CardReader::create(['name' => 'Solo', 'sumup_reader_id' => 'rdr_1', 'device_id' => $device->id]);

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $fingerprint)->get('/pos')->assertOk();

        Livewire::actingAs(User::factory()->create())->test(Devices::class)
            ->assertSee('Kellner-Handy')
            ->call('delete', $device->id)
            ->assertHasNoErrors()
            ->assertDontSee('Kellner-Handy');

        auth()->logout();

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $fingerprint)->get('/pos')->assertForbidden();
        $this->withToken($token)->postJson('/api/mobile/session')->assertStatus(401);
        $this->postJson('/api/device/status', ['fingerprint' => $fingerprint])->assertJson(['status' => 'unknown']);
        $this->assertNull($reader->fresh()->device_id);
        $this->assertDatabaseHas('activity_logs', ['event' => ActivityLog::DEVICE_DELETED]);

        // Browser senden dieselbe Kennung als uuid und fingerprint
        $this->postJson('/api/device/register', ['uuid' => $fingerprint, 'fingerprint' => $fingerprint, 'name' => 'Neu'])
            ->assertOk()
            ->assertJson(['status' => 'pending']);
        $this->assertSame(1, Device::count());
    }

    public function test_reports_keep_the_name_of_a_deleted_device(): void
    {
        $device = $this->device('Kellner Anna');
        $payment = $this->payment($device);

        Livewire::actingAs(User::factory()->create())->test(Devices::class)->call('delete', $device->id)->assertHasNoErrors();

        $this->assertSame('Kellner Anna', $payment->fresh()->device->name);
        $this->get('/admin/daily-summary')->assertOk()->assertSee('Kellner Anna');
        $this->get('/admin/waiter-reports')->assertOk()->assertSee('Kellner Anna');
        $this->get('/admin/cash-counts')->assertOk()->assertSee('Kellner Anna');
    }

    public function test_protected_device_cannot_be_deleted_and_survives_system_reset(): void
    {
        $fixed = $this->device('Stammkasse');
        $guest = $this->device('Leihgerät');
        $token = $fixed->api_token;

        $page = Livewire::actingAs(User::factory()->create())->test(Devices::class)
            ->call('toggleProtection', $fixed->id)
            ->assertSee('Löschsperre aufheben')
            ->call('delete', $fixed->id)
            ->assertHasErrors('device');

        $this->assertSame(
            ['Geräte' => 1, 'Bleiben (Löschsperre)' => 1],
            app(SystemResetService::class)->counts(['devices'])['devices']
        );

        app(SystemResetService::class)->reset(['sales', 'tables', 'products', 'printing', 'devices', 'settings', 'activity_log']);

        $this->assertSame(['Stammkasse'], Device::pluck('name')->all());
        $this->assertSame($token, $fixed->fresh()->api_token);
        $this->assertSame(DeviceStatus::Approved, $fixed->fresh()->status);
        $this->assertDatabaseMissing('devices', ['id' => $guest->id]);

        $page->call('toggleProtection', $fixed->id)->call('delete', $fixed->id);
        $this->assertSame(0, Device::count());
    }

    public function test_sales_reset_removes_leftovers_of_deleted_devices(): void
    {
        $device = $this->device('Alt');
        $active = $this->device('Aktiv');
        $this->payment($device);

        Livewire::actingAs(User::factory()->create())->test(Devices::class)->call('delete', $device->id);
        $this->assertSame(2, DB::table('devices')->count());

        app(SystemResetService::class)->reset(['sales']);

        $this->assertSame([$active->id], DB::table('devices')->pluck('id')->all());
    }

    public function test_club_admin_manages_only_own_and_waiting_devices(): void
    {
        $music = Club::create(['name' => 'Musikverein', 'short_name' => 'MV']);
        $own = $this->device('MV-Handy', club: $music);
        $foreign = $this->device('FF-Handy');
        $waiting = $this->device('Neues Handy', DeviceStatus::Pending);

        $this->actingAs($this->clubAdmin($music));
        $this->get('/admin')->assertSee(route('admin.devices'), false);
        $this->get('/admin/devices')->assertOk()->assertSee('WolfCash-App einrichten');

        $page = Livewire::test(Devices::class)
            ->assertSee('MV-Handy')
            ->assertSee('Neues Handy')
            ->assertDontSee('FF-Handy')
            ->assertDontSee('Löschsperre setzen')
            ->call('approve', $waiting->id)
            ->assertHasNoErrors();

        $this->assertSame(DeviceStatus::Approved, $waiting->fresh()->status);
        $this->assertSame($music->id, $waiting->fresh()->club_id);

        $page->call('delete', $own->id)->assertHasNoErrors();
        $this->assertSoftDeleted($own);

        foreach (['delete', 'block', 'startEditing', 'approve'] as $action) {
            try {
                Livewire::test(Devices::class)->call($action, $foreign->id);
                $this->fail("{$action} auf fremdes Gerät möglich");
            } catch (ModelNotFoundException) {
                $this->assertSame(DeviceStatus::Approved, $foreign->fresh()->status);
            }
        }

        Livewire::test(Devices::class)->call('toggleProtection', $waiting->id)->assertForbidden();
        Livewire::test(Devices::class)->call('assignClub', $waiting->id, '')->assertForbidden();
    }

    public function test_paused_club_admin_cannot_approve_devices(): void
    {
        $music = Club::create(['name' => 'Musikverein', 'is_active' => false]);
        $blocked = $this->device('MV-Handy', DeviceStatus::Blocked, $music);
        $this->device('Neues Handy', DeviceStatus::Pending);

        Livewire::actingAs($this->clubAdmin($music))->test(Devices::class)
            ->assertSee('Dein Verein ist gerade pausiert')
            ->assertSee('MV-Handy')
            ->assertDontSee('Neues Handy')
            ->call('approve', $blocked->id)
            ->assertHasErrors('device');

        $this->assertSame(DeviceStatus::Blocked, $blocked->fresh()->status);
    }

    public function test_staff_cannot_open_devices(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->get('/admin/devices')->assertForbidden();
        $this->get('/admin/orders')->assertDontSee(route('admin.devices'), false);
        Livewire::test(Devices::class)->assertForbidden();
    }
}
