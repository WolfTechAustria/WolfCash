<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\Device;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FloorDeviceGateTest extends TestCase
{
    use RefreshDatabase;

    private function device(DeviceStatus $status): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => 'Browser Test',
            'platform' => 'web',
            'status' => $status,
        ]);
    }

    public function test_unknown_browser_sees_gate(): void
    {
        $this->get('/pos')
            ->assertForbidden()
            ->assertSee('Gerät wartet auf Freigabe');
    }

    public function test_pending_browser_sees_gate(): void
    {
        $device = $this->device(DeviceStatus::Pending);

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
            ->get('/pos')
            ->assertForbidden()
            ->assertSee('Gerät wartet auf Freigabe');
    }

    public function test_blocked_browser_sees_blocked_page(): void
    {
        $device = $this->device(DeviceStatus::Blocked);

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
            ->get('/production')
            ->assertForbidden()
            ->assertSee('Zugriff gesperrt');
    }

    public function test_approved_browser_gets_access(): void
    {
        $device = $this->device(DeviceStatus::Approved);
        $stationary = Table::create(['number' => 'ST-1', 'name' => 'Kasse 1', 'is_stationary' => true]);

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
            ->get('/pos')
            ->assertOk();

        $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
            ->get('/pos/stationary/'.$stationary->id)
            ->assertOk();

        $this->assertNotNull($device->fresh()->last_seen_at);
    }

    public function test_kitchen_pages_use_floor_layout_without_sidebar(): void
    {
        $device = $this->device(DeviceStatus::Approved);

        foreach (['/production', '/production/articles'] as $url) {
            $this->withUnencryptedCookie(EnsureFloorDevice::COOKIE, $device->fingerprint)
                ->get($url)
                ->assertOk()
                ->assertSee('Verlassen')
                ->assertSee('data-connection-monitor', false)
                ->assertDontSee('Menü öffnen');
        }
    }

    public function test_mobile_app_session_gets_access_until_blocked(): void
    {
        $device = $this->device(DeviceStatus::Approved);

        $this->withSession(['mobile_device_id' => $device->id])
            ->get('/pos')
            ->assertOk();

        $device->update(['status' => DeviceStatus::Blocked]);

        $this->withSession(['mobile_device_id' => $device->id])
            ->get('/pos')
            ->assertForbidden()
            ->assertSee('Zugriff gesperrt')
            ->assertDontSee('/api/device/register');
    }

    public function test_logged_in_admin_bypasses_device_check(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/pos')
            ->assertOk()
            ->assertSee('Verlassen')
            ->assertDontSee('Kassensystem wechseln')
            ->assertDontSee('user-scalable=no');
    }

    public function test_tap_to_pay_menu_item_depends_on_platform(): void
    {
        $device = $this->device(DeviceStatus::Approved);
        $open = "JSON.stringify({ type: 'OPEN_TAP_TO_PAY' })";
        $page = fn () => $this->withSession(['mobile_device_id' => $device->id])->get('/pos')->assertOk();

        $page()->assertDontSee($open, false);

        // iPhone: immer sichtbar.
        $device->update(['platform' => 'ios']);
        $page()
            ->assertSee($open, false)
            ->assertDontSee('data-tap-to-pay-menu', false);

        // Android: ausgeblendet, bis die App das Gerät als geeignet meldet.
        $device->update(['platform' => 'android']);
        $page()
            ->assertSee($open, false)
            ->assertSeeInOrder(['style="display: none;"', 'data-tap-to-pay-menu='], false)
            ->assertSee("type: 'TAP_TO_PAY_STATUS_REQUEST'", false);

        Setting::putValue(Setting::CARD_PAYMENT_ENABLED, false);
        $page()->assertDontSee($open, false);
    }

    public function test_mobile_app_has_no_leave_button_and_no_zoom(): void
    {
        $device = $this->device(DeviceStatus::Approved);

        $this->withSession(['mobile_device_id' => $device->id])
            ->get('/pos')
            ->assertOk()
            ->assertDontSee('Verlassen')
            ->assertSee('Kassensystem wechseln')
            ->assertSee("onclick=\"window.ReactNativeWebView?.postMessage(JSON.stringify({ type: 'OPEN_SERVER_SETUP' }))\"", false)
            ->assertDontSee('x-on:click="window.ReactNativeWebView', false)
            ->assertSee('maximum-scale=1, user-scalable=no', false);
    }

    public function test_tap_to_pay_menu_only_in_iphone_app(): void
    {
        $device = $this->device(DeviceStatus::Approved);

        $this->withSession(['mobile_device_id' => $device->id])
            ->get('/pos')
            ->assertDontSee('OPEN_TAP_TO_PAY', false);

        $device->update(['platform' => 'ios']);

        $this->withSession(['mobile_device_id' => $device->id])
            ->get('/pos')
            ->assertSee("onclick=\"window.ReactNativeWebView?.postMessage(JSON.stringify({ type: 'OPEN_TAP_TO_PAY' }))\"", false);

        Setting::putValue(Setting::CARD_PAYMENT_ENABLED, false);

        $this->withSession(['mobile_device_id' => $device->id])
            ->get('/pos')
            ->assertDontSee('OPEN_TAP_TO_PAY', false);
    }

    public function test_livewire_requests_are_rejected_with_locked_status(): void
    {
        $this->withHeader('X-Livewire', 'true')
            ->get('/pos')
            ->assertStatus(EnsureFloorDevice::LIVEWIRE_STATUS)
            ->assertJson(['status' => 'unknown']);
    }

    public function test_self_order_stays_public(): void
    {
        $this->get('/o/unbekannt')->assertNotFound();
    }
}
