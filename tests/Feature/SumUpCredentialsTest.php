<?php

namespace Tests\Feature;

use App\Livewire\Admin\CardReaders\Index as CardReaders;
use App\Models\ActivityLog;
use App\Models\SumUpConnection;
use App\Models\User;
use App\Services\SumUp\SumUpClient;
use App\Services\SumUp\SumUpSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fakes\FakeSumUp;
use Tests\TestCase;

/**
 * SumUp-Zugangsdaten im Admin statt nur in der .env.
 */
class SumUpCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private FakeSumUp $sumUp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sumUp = (new FakeSumUp)->install();

        // Ausgangslage: nichts in der .env
        config([
            'services.sumup.api_key' => null,
            'services.sumup.merchant_code' => null,
            'services.sumup.affiliate_key' => null,
        ]);

        $this->actingAs(User::factory()->create());
    }

    private function settings(): SumUpSettings
    {
        // Pro Request neu geladen; im Test explizit frisch holen
        app()->forgetScopedInstances();

        return app(SumUpSettings::class);
    }

    public function test_admin_saves_verified_credentials(): void
    {
        $this->assertFalse(app(SumUpClient::class)->isConfigured());

        Livewire::test(CardReaders::class)
            ->set('credentials.merchant_code', 'mtest')
            ->set('credentials.api_key', 'sup_sk_test')
            ->set('credentials.affiliate_key', 'aff_from_admin')
            ->call('saveCredentials')
            ->assertHasNoErrors()
            ->assertSee('SumUp-Zugangsdaten gespeichert.')
            ->assertSet('credentials.api_key', '');

        $settings = $this->settings();

        $this->assertSame('MTEST', $settings->get('merchant_code'));
        $this->assertSame('sup_sk_test', $settings->get('api_key'));
        $this->assertSame('admin', $settings->source('api_key'));
        $this->assertTrue(app(SumUpClient::class)->isConfigured());

        // verschlüsselt gespeichert, nie im Klartext
        $this->assertFalse(DB::table('sumup_credentials')->where('value', 'sup_sk_test')->exists());

        // Protokoll nennt Felder, aber keine Werte
        $log = ActivityLog::where('event', ActivityLog::SETTINGS_UPDATED)->sole();
        $this->assertStringContainsString('API-Key', $log->description);
        $this->assertStringNotContainsString('sup_sk_test', json_encode($log->toArray()));
    }

    public function test_secret_is_never_shown_in_full(): void
    {
        $this->settings()->update(['api_key' => 'sup_sk_live_abcdefghijklmnop1234']);

        Livewire::test(CardReaders::class)
            ->assertSee('sup_sk_…1234')
            ->assertDontSee('sup_sk_live_abcdefghijklmnop1234')
            ->assertSet('credentials.api_key', '');
    }

    public function test_invalid_api_key_is_rejected(): void
    {
        Livewire::test(CardReaders::class)
            ->set('credentials.merchant_code', 'MTEST')
            ->set('credentials.api_key', 'sup_sk_wrong')
            ->call('saveCredentials')
            ->assertHasErrors('credentials.api_key');

        $this->assertSame(0, DB::table('sumup_credentials')->count());
    }

    public function test_api_key_of_other_merchant_is_rejected(): void
    {
        Livewire::test(CardReaders::class)
            ->set('credentials.merchant_code', 'MTEST')
            ->set('credentials.api_key', 'sup_sk_other')
            ->call('saveCredentials')
            ->assertHasErrors('credentials.api_key')
            ->assertSee('MOTHER');

        $this->assertSame(0, DB::table('sumup_credentials')->count());
    }

    public function test_blank_secret_keeps_current_value(): void
    {
        $this->settings()->update(['merchant_code' => 'MTEST', 'api_key' => 'sup_sk_test']);

        Livewire::test(CardReaders::class)
            ->set('credentials.affiliate_app_id', 'at.wolftech.wolfcash')
            ->call('saveCredentials')
            ->assertHasNoErrors();

        $this->assertSame('sup_sk_test', $this->settings()->get('api_key'));
    }

    public function test_reset_falls_back_to_env(): void
    {
        config(['services.sumup.affiliate_key' => 'aff_from_env']);
        $this->settings()->update(['affiliate_key' => 'aff_from_admin']);

        $this->assertSame('aff_from_admin', $this->settings()->get('affiliate_key'));

        Livewire::test(CardReaders::class)->call('resetCredential', 'affiliate_key');

        $this->assertSame('aff_from_env', $this->settings()->get('affiliate_key'));
        $this->assertSame('env', $this->settings()->source('affiliate_key'));
    }

    public function test_changing_merchant_disconnects_tap_to_pay(): void
    {
        $this->settings()->update(['merchant_code' => 'MTEST', 'api_key' => 'sup_sk_test']);

        SumUpConnection::create([
            'merchant_code' => 'MTEST',
            'access_token' => 'at_x',
            'refresh_token' => 'rt_x',
            'access_token_expires_at' => now()->addHour(),
        ]);

        Livewire::test(CardReaders::class)
            ->set('credentials.merchant_code', 'MOTHER')
            ->set('credentials.api_key', 'sup_sk_other')
            ->call('saveCredentials')
            ->assertHasNoErrors();

        $this->assertSame(0, SumUpConnection::count());
        $this->assertDatabaseHas('activity_logs', ['event' => ActivityLog::SUMUP_DISCONNECTED]);
    }

    public function test_staff_cannot_change_credentials(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        Livewire::test(CardReaders::class)->assertForbidden();

        $this->assertSame(0, DB::table('sumup_credentials')->count());
    }
}
