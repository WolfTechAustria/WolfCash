<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings\Index as Settings;
use App\Models\CashRegister;
use App\Models\Setting;
use App\Models\User;
use App\Services\Rksv\RksvService;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Zuschaltbare Funktionen: Menü, Seiten und Einstellungen.
 */
class FeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($this->admin);
    }

    public function test_defaults_show_everything_except_rksv(): void
    {
        $this->assertTrue(Features::enabled(Features::HELPERS));
        $this->assertTrue(Features::enabled(Features::PRICE_PROMOTIONS));
        $this->assertFalse(Features::enabled(Features::RKSV));

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.helpers'))
            ->assertSee(route('admin.events'))
            ->assertDontSee(route('admin.rksv'));

        $this->get(route('admin.rksv'))->assertForbidden();
    }

    public function test_switched_off_features_disappear_from_menu_and_are_blocked(): void
    {
        Livewire::test(Settings::class)
            ->set('features.helpers', false)
            ->set('features.events', false)
            ->set('features.cash_counts', false)
            ->set('features.price_promotions', false)
            ->set('features.rksv', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.helpers'))
            ->assertDontSee(route('admin.events'))
            ->assertDontSee(route('admin.cash-counts'))
            ->assertDontSee(route('admin.price-promotions'))
            ->assertSee(route('admin.rksv'));

        $this->get(route('admin.helpers'))->assertForbidden();
        $this->get(route('admin.events'))->assertForbidden();
        $this->get(route('admin.cash-counts'))->assertForbidden();
        $this->get(route('admin.price-promotions'))->assertForbidden();
        $this->get(route('admin.rksv'))->assertOk();
    }

    public function test_card_payment_switch_hides_card_readers(): void
    {
        Setting::putValue(Setting::CARD_PAYMENT_ENABLED, false);

        $this->get(route('admin.dashboard'))->assertDontSee(route('admin.card-readers'));
        $this->get(route('admin.card-readers'))->assertForbidden();
    }

    public function test_rksv_stays_on_once_a_register_exists(): void
    {
        app(RksvService::class)->create(null, 'KASSE-1', CashRegister::ENV_TEST, 'u', 'p');

        $this->assertTrue(Features::enabled(Features::RKSV));

        Livewire::test(Settings::class)
            ->set('features.rksv', false)
            ->call('save')
            ->assertSet('features.rksv', true)
            ->assertSee('Immer an');

        $this->assertTrue(Features::enabled(Features::RKSV));
    }
}
