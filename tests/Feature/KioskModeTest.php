<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Controllers\KioskStartController;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\Device;
use App\Models\ProductionStation;
use App\Support\LocalNetwork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/**
 * All-in-One-Kasse: Chromium im Vollbild auf dem Gerät selbst
 * (deploy/install.sh --kiosk).
 */
class KioskModeTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'kiosk-0123456789abcdefghijklmnopqrstuvwxyzABCDEF';

    private function cookies($response): array
    {
        return collect($response->headers->getCookies())
            ->mapWithKeys(fn (Cookie $cookie) => [$cookie->getName() => $cookie])
            ->all();
    }

    public function test_command_creates_approved_kiosk_device(): void
    {
        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY, '--name' => 'Theke'])
            ->assertSuccessful();

        $device = Device::where('fingerprint', self::KEY)->firstOrFail();

        $this->assertSame('Theke', $device->name);
        $this->assertSame('kiosk', $device->platform);
        $this->assertSame(DeviceStatus::Approved, $device->status);
        $this->assertNotNull($device->approved_at);
    }

    public function test_command_is_repeatable_and_keeps_name(): void
    {
        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertSuccessful();
        Device::where('fingerprint', self::KEY)->update(['name' => 'Im Admin umbenannt']);

        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertSuccessful();

        $this->assertSame(1, Device::count());
        $this->assertSame('Im Admin umbenannt', Device::first()->name);
    }

    public function test_command_keeps_block_unless_approve(): void
    {
        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertSuccessful();
        Device::where('fingerprint', self::KEY)->update(['status' => DeviceStatus::Blocked]);

        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertSuccessful();
        $this->assertSame(DeviceStatus::Blocked, Device::first()->status);

        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY, '--approve' => true])->assertSuccessful();
        $this->assertSame(DeviceStatus::Approved, Device::first()->status);
    }

    public function test_command_rejects_short_key_and_foreign_device(): void
    {
        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => 'kurz'])->assertFailed();

        $browser = Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => self::KEY,
            'name' => 'Browser',
            'platform' => 'web',
            'status' => DeviceStatus::Pending,
        ]);

        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertFailed();
        $this->assertSame(DeviceStatus::Pending, $browser->fresh()->status);
    }

    public function test_start_sets_device_and_kiosk_cookie(): void
    {
        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertSuccessful();

        $response = $this->get('http://127.0.0.1/kiosk/start?device='.self::KEY)
            ->assertRedirect('/');

        $cookies = $this->cookies($response);

        $this->assertSame(self::KEY, $cookies[EnsureFloorDevice::COOKIE]->getValue());
        $this->assertSame('1', $cookies[KioskStartController::COOKIE]->getValue());
        $this->assertFalse($cookies[EnsureFloorDevice::COOKIE]->isSecure());
        $this->assertFalse($cookies[EnsureFloorDevice::COOKIE]->isHttpOnly());
    }

    public function test_kiosk_browser_reaches_pos_without_gate(): void
    {
        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertSuccessful();

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, self::KEY)
            ->get('http://127.0.0.1/pos')
            ->assertOk()
            ->assertDontSee('Gerät wartet auf Freigabe');
    }

    public function test_start_ignores_unknown_or_foreign_keys(): void
    {
        Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => self::KEY,
            'name' => 'Browser',
            'platform' => 'web',
            'status' => DeviceStatus::Approved,
        ]);

        foreach (['', 'unbekannt', self::KEY] as $key) {
            $cookies = $this->cookies(
                $this->get('http://127.0.0.1/kiosk/start?device='.$key)->assertRedirect('/')
            );

            $this->assertArrayNotHasKey(EnsureFloorDevice::COOKIE, $cookies);
            $this->assertArrayNotHasKey(KioskStartController::COOKIE, $cookies);
        }
    }

    public function test_start_ignores_blocked_kiosk_device(): void
    {
        $this->artisan('wolfcash:kiosk-device', ['fingerprint' => self::KEY])->assertSuccessful();
        Device::where('fingerprint', self::KEY)->update(['status' => DeviceStatus::Blocked]);

        $response = $this->get('http://127.0.0.1/kiosk/start?device='.self::KEY)->assertRedirect('/');

        $this->assertArrayNotHasKey(EnsureFloorDevice::COOKIE, $this->cookies($response));
    }

    /**
     * Küchenmonitor (deploy/install-kuechenmonitor.sh): registriert sich
     * über die Geräte-API, ein Admin gibt ihn frei.
     */
    private function kitchenMonitor(DeviceStatus $status = DeviceStatus::Approved): Device
    {
        $this->postJson('/api/device/register', [
            'uuid' => $uuid = (string) Str::uuid(),
            'fingerprint' => $uuid,
            'name' => 'Küchenmonitor kds-grill',
            'platform' => KioskStartController::PLATFORM_KDS,
        ])->assertOk();

        $device = Device::where('fingerprint', $uuid)->firstOrFail();
        $device->update(['status' => $status]);

        return $device;
    }

    public function test_kitchen_monitor_device_can_start_the_pickup_display(): void
    {
        $device = $this->kitchenMonitor();
        $station = ProductionStation::create(['name' => 'Grill']);

        $this->get("http://192.168.1.50/kiosk/start?device={$device->fingerprint}&station={$station->id}&view=pickup")
            ->assertRedirect(route('pickup.display', ['station' => $station->id]));
    }

    public function test_kitchen_monitor_starts_on_its_station_without_kiosk_cookie(): void
    {
        $device = $this->kitchenMonitor();
        $station = ProductionStation::create(['name' => 'Grill']);

        $response = $this->get("http://192.168.1.50/kiosk/start?device={$device->fingerprint}&station={$station->id}")
            ->assertRedirect(route('production.index', ['station' => $station->id]));

        $cookies = $this->cookies($response);

        $this->assertSame($device->fingerprint, $cookies[EnsureFloorDevice::COOKIE]->getValue());
        $this->assertArrayNotHasKey(KioskStartController::COOKIE, $cookies);
    }

    public function test_kitchen_monitor_falls_back_to_all_stations(): void
    {
        $device = $this->kitchenMonitor();

        foreach (['', '999', 'abc', '-1'] as $station) {
            $this->get("http://192.168.1.50/kiosk/start?device={$device->fingerprint}&station={$station}")
                ->assertRedirect(route('production.index'));
        }
    }

    public function test_pending_kitchen_monitor_gets_no_cookie(): void
    {
        $device = $this->kitchenMonitor(DeviceStatus::Pending);

        $response = $this->get("http://192.168.1.50/kiosk/start?device={$device->fingerprint}")
            ->assertRedirect('/');

        $this->assertArrayNotHasKey(EnsureFloorDevice::COOKIE, $this->cookies($response));
    }

    public function test_station_list_needs_approved_device(): void
    {
        ProductionStation::create(['name' => 'Schank']);
        ProductionStation::create(['name' => 'Grill']);

        $this->getJson('http://192.168.1.50/production/stations')->assertForbidden();

        $device = $this->kitchenMonitor();

        $this->withCredentials()
            ->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
            ->getJson('http://192.168.1.50/production/stations')
            ->assertOk()
            ->assertExactJson([
                ['id' => ProductionStation::where('name', 'Grill')->value('id'), 'name' => 'Grill'],
                ['id' => ProductionStation::where('name', 'Schank')->value('id'), 'name' => 'Schank'],
            ]);
    }

    public function test_loopback_counts_as_local_network(): void
    {
        $this->assertTrue(LocalNetwork::isPrivateHost('127.0.0.1'));
        $this->assertTrue(LocalNetwork::isPrivateHost('192.168.1.20'));
        $this->assertFalse(LocalNetwork::isPrivateHost('8.8.8.8'));
        $this->assertFalse(LocalNetwork::isPrivateHost('kassa.example.com'));
    }

    public function test_kiosk_script_is_loaded_with_app_js(): void
    {
        $this->assertStringContainsString(
            "import './kiosk';",
            file_get_contents(resource_path('js/app.js')),
        );
    }
}
