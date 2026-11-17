<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Livewire\Admin\CardReaders\Index as CardReaders;
use App\Models\CardReader;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fakes\FakeSumUp;
use Tests\TestCase;

class CardReaderAdminTest extends TestCase
{
    use RefreshDatabase;

    private FakeSumUp $sumUp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sumUp = (new FakeSumUp)->install();

        $this->actingAs(User::factory()->create());
    }

    private function device(string $name): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => $name,
            'platform' => 'android',
            'status' => DeviceStatus::Approved,
        ]);
    }

    public function test_pairs_reader_with_pairing_code(): void
    {
        Livewire::test(CardReaders::class)
            ->set('pairingCode', 'ab12cd34')
            ->set('name', 'Bar')
            ->call('pair')
            ->assertHasNoErrors()
            ->assertSee('Bar');

        $this->assertSame([['pairing_code' => 'AB12CD34', 'name' => 'Bar']], $this->sumUp->paired);

        $reader = CardReader::sole();
        $this->assertSame('SN123', $reader->serial_number);
        $this->assertSame('virtual-solo', $reader->model);
    }

    public function test_device_has_at_most_one_reader(): void
    {
        $tablet = $this->device('Tablet 1');
        $bar = CardReader::create(['sumup_reader_id' => 'rdr_bar', 'name' => 'Bar']);
        $terrace = CardReader::create(['sumup_reader_id' => 'rdr_terrace', 'name' => 'Terrasse']);

        Livewire::test(CardReaders::class)
            ->call('assign', $bar->id, (string) $tablet->id)
            ->call('assign', $terrace->id, (string) $tablet->id);

        $this->assertNull($bar->fresh()->device_id);
        $this->assertSame($tablet->id, $terrace->fresh()->device_id);
        $this->assertSame($terrace->id, CardReader::forDevice($tablet)->id);
    }

    public function test_single_reader_is_used_by_every_device(): void
    {
        $reader = CardReader::create(['sumup_reader_id' => 'rdr_bar', 'name' => 'Bar']);

        $this->assertSame($reader->id, CardReader::forDevice($this->device('Tablet'))->id);
        $this->assertSame($reader->id, CardReader::forDevice(null)->id);
    }

    public function test_checks_status_and_removes_reader(): void
    {
        $reader = CardReader::create(['sumup_reader_id' => 'rdr_bar', 'name' => 'Bar']);

        Livewire::test(CardReaders::class)
            ->call('checkStatus', $reader->id)
            ->assertSee('Online · Akku 80 %')
            ->call('remove', $reader->id);

        $this->assertSame(['rdr_bar'], $this->sumUp->deletedReaders);
        $this->assertSame(0, CardReader::count());
    }
}
