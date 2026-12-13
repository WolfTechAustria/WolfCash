<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    private function appSession(): array
    {
        $device = Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => 'iPhone',
            'platform' => 'ios',
            'status' => DeviceStatus::Approved,
        ]);

        return ['mobile_device_id' => $device->id];
    }

    public function test_custom_installation_name_is_shown_next_to_wolfcash(): void
    {
        config(['discovery.server_name' => 'Gasthaus Huber']);

        $this->withSession($this->appSession())
            ->get('/pos')
            ->assertOk()
            ->assertSee('<title>Gasthaus Huber · WolfCash</title>', false)
            ->assertSeeInOrder(['Gasthaus Huber', 'WolfCash']);
    }

    public function test_default_name_shows_wolfcash_only_once(): void
    {
        config(['discovery.server_name' => 'WolfCash']);

        $this->assertFalse(Branding::hasCustomName());
        $this->assertSame('WolfCash', Branding::title());
        $this->assertSame('Login · WolfCash', Branding::title('Login'));
    }

    public function test_empty_name_falls_back_to_wolfcash(): void
    {
        config(['discovery.server_name' => '  ']);

        $this->assertSame('WolfCash', Branding::name());
    }

    public function test_backoffice_and_login_show_installation_name(): void
    {
        config(['discovery.server_name' => 'Gasthaus Huber']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('<title>Login · Gasthaus Huber · WolfCash</title>', false)
            ->assertSee('Gasthaus Huber');

        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Gasthaus Huber');
    }

    public function test_local_connection_is_marked(): void
    {
        $this->withSession($this->appSession())
            ->get('http://192.168.1.20/pos')
            ->assertOk()
            ->assertSee('Verbunden über das lokale Netz');
    }

    public function test_public_connection_is_not_marked_local(): void
    {
        $this->withSession($this->appSession())
            ->get('https://kasse.example.com/pos')
            ->assertOk()
            ->assertDontSee('Verbunden über das lokale Netz');
    }
}
