<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings\Index as Settings;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tabs der Einstellungen: Auswahl über die Adresse, gemeinsames
 * Speichern und Sprung zum Tab mit einem Fehler.
 */
class SettingsTabsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
    }

    public function test_tab_comes_from_the_address(): void
    {
        Livewire::test(Settings::class)->assertSet('tab', 'allgemein')->assertSeeInOrder(Settings::TABS);
        Livewire::withQueryParams(['tab' => 'email'])->test(Settings::class)->assertSet('tab', 'email');
        Livewire::withQueryParams(['tab' => 'gibtsnicht'])->test(Settings::class)->assertSet('tab', 'allgemein');
    }

    public function test_save_stores_all_tabs_and_keeps_the_open_one(): void
    {
        Livewire::test(Settings::class)
            ->set('cardPaymentEnabled', false)
            ->set('selfOrderingEnabled', true)
            ->set('receiptTitle', 'FF Musterdorf')
            ->set('pickupReadyMinutes', 25)
            ->set('tab', 'kassieren')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('tab', 'kassieren');

        $this->assertFalse(Setting::cardPaymentEnabled());
        $this->assertTrue(Setting::selfOrderingEnabled());
        $this->assertSame('FF Musterdorf', Setting::receiptTitle());
        $this->assertSame(25, Setting::pickupReadyMinutes());
    }

    public function test_error_in_another_tab_opens_that_tab(): void
    {
        Livewire::test(Settings::class)
            ->set('pickupReadyMinutes', 999)
            ->call('save')
            ->assertHasErrors('pickupReadyMinutes')
            ->assertSee('Minuten: höchstens 240.')
            ->assertSet('tab', 'bestellen');

        Livewire::test(Settings::class)
            ->set('terminalTipRates', '5, 5')
            ->call('save')
            ->assertHasErrors('terminalTipRates')
            ->assertSet('tab', 'kassieren');
    }

    public function test_open_tab_stays_when_it_has_an_error_itself(): void
    {
        Livewire::test(Settings::class)
            ->set('selfOrderingTitle', '')
            ->set('receiptTitle', str_repeat('x', 40))
            ->set('tab', 'bons')
            ->call('save')
            ->assertHasErrors(['selfOrderingTitle', 'receiptTitle'])
            ->assertSet('tab', 'bons');
    }
}
