<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\User;
use App\Services\ServerIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Demo-Modus (WOLFCASH_DEMO_MODE) für die Store-Prüfung.
 */
class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_device_stays_pending_without_demo_mode(): void
    {
        config(['demo.enabled' => false]);

        $this->register('fp-1')->assertJson(['status' => 'pending']);

        $this->postJson('/api/device/status', ['fingerprint' => 'fp-1'])
            ->assertJson(['status' => 'pending'])
            ->assertJsonMissingPath('token');
    }

    public function test_demo_mode_approves_new_device_and_issues_token(): void
    {
        config(['demo.enabled' => true]);

        $this->register('fp-1')->assertJson(['status' => 'approved']);

        $device = Device::where('fingerprint', 'fp-1')->sole();
        $this->assertNotNull($device->approved_at);
        $this->assertSame(80, strlen($device->api_token));

        $this->postJson('/api/device/status', ['fingerprint' => 'fp-1'])
            ->assertJson(['status' => 'approved', 'token' => $device->api_token]);

        $this->assertDatabaseHas('activity_logs', [
            'event' => ActivityLog::DEVICE_APPROVED,
            'subject_id' => $device->id,
        ]);
    }

    public function test_demo_mode_keeps_blocked_device_blocked(): void
    {
        config(['demo.enabled' => true]);

        Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => 'fp-blocked',
            'name' => 'Gesperrt',
            'status' => DeviceStatus::Blocked,
        ]);

        $this->register('fp-blocked')->assertJson(['status' => 'blocked']);
    }

    public function test_demo_page_is_hidden_without_demo_mode(): void
    {
        $this->configureIdentity();
        config(['demo.enabled' => false]);

        $this->get('/demo')->assertNotFound();
    }

    public function test_demo_page_shows_setup_qr_code(): void
    {
        $this->configureIdentity();
        config(['demo.enabled' => true]);

        $this->get('/demo')
            ->assertOk()
            ->assertSee('Demo-Kassensystem')
            ->assertSee('<rect', false)
            ->assertSee('noindex', false);
    }

    public function test_devices_page_warns_about_demo_mode(): void
    {
        $this->configureIdentity();

        config(['demo.enabled' => true]);
        $this->actingAs(User::factory()->create())
            ->get('/admin/devices')
            ->assertSee('Demo-Modus aktiv');

        config(['demo.enabled' => false]);
        $this->actingAs(User::factory()->create())
            ->get('/admin/devices')
            ->assertDontSee('Demo-Modus aktiv');
    }

    private function register(string $fingerprint): TestResponse
    {
        return $this->postJson('/api/device/register', [
            'uuid' => (string) Str::uuid(),
            'fingerprint' => $fingerprint,
            'name' => 'Pixel Prüfgerät',
            'platform' => 'android',
            'app_version' => '1.1.0',
        ])->assertOk();
    }

    private function configureIdentity(): void
    {
        $keys = ServerIdentity::generateKeyPair();

        config([
            'app.url' => 'https://kasse.example.at/',
            'discovery.server_id' => 'srv-test',
            'discovery.server_name' => 'Demo-Lokal',
            'discovery.secret_key' => $keys['secret_key'],
        ]);
    }
}
