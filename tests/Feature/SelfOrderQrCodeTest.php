<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings\Index as Settings;
use App\Livewire\Admin\Tables\Index as Tables;
use App\Models\Setting;
use App\Models\Table;
use App\Models\TableOrderSession;
use App\Models\User;
use App\Services\TableOrderSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mit aktivierter Selbstbestellung bekommt jeder Tisch automatisch
 * einen QR-Code, bestehende QR-Codes bleiben unverändert.
 */
class SelfOrderQrCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_enabling_self_ordering_creates_missing_qr_codes_only(): void
    {
        $withQr = Table::create(['number' => '1', 'self_order_enabled' => true]);
        $withoutQr = Table::create(['number' => '2', 'self_order_enabled' => true]);
        $alsoWithoutQr = Table::create(['number' => '3', 'self_order_enabled' => true]);
        $disabled = Table::create(['number' => '4', 'self_order_enabled' => false]);

        app(TableOrderSessionService::class)->regenerate($withQr);
        $existingSessionId = $this->activeSession($withQr)->id;

        Livewire::test(Settings::class)
            ->set('selfOrderingEnabled', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Für 2 Tische wurden QR-Codes erzeugt.');

        $this->assertSame($existingSessionId, $this->activeSession($withQr)->id);
        $this->assertNotNull($this->activeSession($withoutQr));
        $this->assertNotNull($this->activeSession($alsoWithoutQr));
        $this->assertNull($this->activeSession($disabled));
    }

    public function test_saving_again_creates_no_new_qr_codes(): void
    {
        $table = Table::create(['number' => '1', 'self_order_enabled' => true]);

        Livewire::test(Settings::class)
            ->set('selfOrderingEnabled', true)
            ->call('save');

        $sessionId = $this->activeSession($table)->id;

        Livewire::test(Settings::class)
            ->call('save')
            ->assertSee('Die Einstellungen wurden gespeichert.')
            ->assertDontSee('wurden QR-Codes erzeugt')
            ->assertDontSee('wurde ein QR-Code erzeugt');
        $this->assertSame($sessionId, $this->activeSession($table)->id);
        $this->assertSame(1, TableOrderSession::query()->where('table_id', $table->id)->count());
    }

    public function test_disabled_self_ordering_creates_no_qr_codes(): void
    {
        $table = Table::create(['number' => '1', 'self_order_enabled' => true]);

        Livewire::test(Settings::class)
            ->set('selfOrderingEnabled', false)
            ->call('save');

        $this->assertNull($this->activeSession($table));
    }

    public function test_new_table_gets_qr_code_when_self_ordering_is_enabled(): void
    {
        Setting::putValue(Setting::SELF_ORDERING_ENABLED, true);

        Livewire::test(Tables::class)
            ->set('number', '12')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNotNull($this->activeSession(Table::where('number', '12')->firstOrFail()));
    }

    public function test_new_table_gets_no_qr_code_when_self_ordering_is_disabled(): void
    {
        Livewire::test(Tables::class)
            ->set('number', '12')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($this->activeSession(Table::where('number', '12')->firstOrFail()));
    }

    public function test_switching_table_self_order_on_creates_qr_code(): void
    {
        Setting::putValue(Setting::SELF_ORDERING_ENABLED, true);
        $table = Table::create(['number' => '5', 'self_order_enabled' => false]);

        Livewire::test(Tables::class)
            ->call('toggleSelfOrder', $table->id);

        $this->assertTrue($table->fresh()->self_order_enabled);
        $this->assertNotNull($this->activeSession($table));
    }

    private function activeSession(Table $table): ?TableOrderSession
    {
        return TableOrderSession::query()
            ->where('table_id', $table->id)
            ->where('active', true)
            ->whereNotNull('token')
            ->first();
    }
}
