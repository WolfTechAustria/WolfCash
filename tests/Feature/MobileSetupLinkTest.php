<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MobileSetupLink;
use App\Services\ServerIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Einrichtungs-QR-Code für die Mobile-App im Admin (Geräte).
 */
class MobileSetupLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_setup_link_contains_server_address_and_identity(): void
    {
        $keys = $this->configureIdentity();

        $url = app(MobileSetupLink::class)->url();

        $this->assertStringStartsWith('wolfcash://setup?', $url);

        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame([
            'v' => '1',
            'url' => 'https://kasse.example.at/api',
            'id' => 'srv-test',
            'key' => $keys['public_key'],
            'name' => 'Gasthaus Test',
        ], $query);
    }

    public function test_devices_page_shows_setup_qr_code(): void
    {
        $this->configureIdentity();

        $this->actingAs(User::factory()->create())
            ->get('/admin/devices')
            ->assertOk()
            ->assertSee('WolfCash-App einrichten')
            ->assertSee('Gasthaus Test')
            ->assertSee('https://kasse.example.at/api')
            ->assertSee('QR-Code mit der Kamera')
            ->assertSee('<rect', false);
    }

    public function test_devices_page_explains_missing_identity(): void
    {
        config([
            'discovery.server_id' => null,
            'discovery.secret_key' => null,
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/admin/devices')
            ->assertOk()
            ->assertSee('wolfcash:server-identity')
            ->assertDontSee('QR-Code mit der Kamera');
    }

    /**
     * @return array{secret_key: string, public_key: string}
     */
    private function configureIdentity(): array
    {
        $keys = ServerIdentity::generateKeyPair();

        config([
            'app.url' => 'https://kasse.example.at/',
            'discovery.server_id' => 'srv-test',
            'discovery.server_name' => 'Gasthaus Test',
            'discovery.secret_key' => $keys['secret_key'],
        ]);

        return $keys;
    }
}
