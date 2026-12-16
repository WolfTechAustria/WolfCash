<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Pos\Index as PosIndex;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductReservation;
use App\Models\Table;
use App\Printing\ProductionTicketRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PosCartQuantityTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $available = -1): Product
    {
        $group = ProductGroup::create(['name' => 'Speisen']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Hauptspeisen']);

        return Product::create([
            'name' => 'Schnitzel',
            'price' => 12.5,
            'available_quantity' => $available,
            'is_active' => true,
            'product_category_id' => $category->id,
        ]);
    }

    private function pos(): Testable
    {
        $device = Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => 'Kellner',
            'platform' => 'android',
            'status' => DeviceStatus::Approved,
        ]);

        return Livewire::withCookies([EnsureFloorDevice::COOKIE => $device->fingerprint])
            ->test(PosIndex::class);
    }

    private function lineKey(Testable $component, int $index = 0): string
    {
        return (string) array_keys($component->get('cart'))[$index];
    }

    private function reserved(Product $product): int
    {
        return (int) ProductReservation::query()->where('product_id', $product->id)->sum('quantity');
    }

    public function test_quantity_can_be_entered_directly(): void
    {
        $product = $this->product();

        $component = $this->pos()->call('addProduct', $product->id);
        $key = $this->lineKey($component);

        $component
            ->call('setProductQuantity', $key, '7')
            ->assertSet("cart.{$key}.quantity", 7)
            ->assertHasNoErrors()
            ->call('increaseProduct', $key)
            ->assertSet("cart.{$key}.quantity", 8)
            ->call('removeProduct', $key)
            ->assertSet("cart.{$key}.quantity", 7);
    }

    public function test_zero_empty_or_invalid_input_removes_the_position(): void
    {
        $product = $this->product(10);

        foreach (['0', '', 'abc', '-3'] as $input) {
            $component = $this->pos()->call('addProduct', $product->id);

            $component
                ->call('setProductQuantity', $this->lineKey($component), $input)
                ->assertSet('cart', []);
        }

        $this->assertSame(0, $this->reserved($product));
    }

    public function test_quantity_is_capped_at_the_available_stock(): void
    {
        $product = $this->product(5);

        $component = $this->pos()->call('addProduct', $product->id);
        $key = $this->lineKey($component);

        $component
            ->call('setProductQuantity', $key, '10')
            ->assertSet("cart.{$key}.quantity", 5)
            ->assertHasErrors('cart');

        $this->assertSame(5, $this->reserved($product));
    }

    public function test_unknown_lines_are_ignored(): void
    {
        $product = $this->product();

        $this->pos()
            ->call('setProductQuantity', 'lunknown', '3')
            ->call('splitLine', 'lunknown')
            ->call('increaseProduct', 'lunknown')
            ->assertSet('cart', []);
    }

    public function test_split_line_gets_its_own_note_and_becomes_a_separate_order_item(): void
    {
        Queue::fake();

        $product = $this->product(20);
        $table = Table::create(['number' => '4']);

        $component = $this->pos()
            ->call('selectTable', $table->id)
            ->call('addProduct', $product->id);

        $main = $this->lineKey($component);

        $component
            ->call('setProductQuantity', $main, '12')
            ->call('splitLine', $main);

        $split = $this->lineKey($component, 1);

        $component
            ->assertSet("cart.{$main}.quantity", 11)
            ->assertSet("cart.{$split}.quantity", 1)
            ->set("cart.{$split}.note", 'ohne Ketchup');

        // Splitting keeps the total reservation.
        $this->assertSame(12, $this->reserved($product));

        // Further taps go to the line without a note.
        $component
            ->call('addProduct', $product->id)
            ->assertSet("cart.{$main}.quantity", 12)
            ->assertSet("cart.{$split}.quantity", 1)
            ->call('removeProduct', $main)
            ->call('bonieren');

        $items = OrderItem::query()->orderBy('id')->get(['quantity', 'note']);

        $this->assertSame([11, 1], $items->pluck('quantity')->all());
        $this->assertEmpty($items[0]->note);
        $this->assertSame('ohne Ketchup', $items[1]->note);
        $this->assertSame(8, (int) $product->fresh()->available_quantity);
    }

    public function test_split_lines_share_the_available_stock(): void
    {
        $product = $this->product(5);

        $component = $this->pos()->call('addProduct', $product->id);
        $main = $this->lineKey($component);

        $component
            ->call('setProductQuantity', $main, '4')
            ->call('splitLine', $main);

        $split = $this->lineKey($component, 1);

        $component
            ->call('setProductQuantity', $split, '9')
            ->assertSet("cart.{$main}.quantity", 3)
            ->assertSet("cart.{$split}.quantity", 2)
            ->assertHasErrors('cart');

        $this->assertSame(5, $this->reserved($product));
    }

    public function test_a_single_piece_cannot_be_split(): void
    {
        $product = $this->product();

        $component = $this->pos()->call('addProduct', $product->id);

        $component->call('splitLine', $this->lineKey($component));

        $this->assertCount(1, $component->get('cart'));
    }

    public function test_stationary_ticket_shows_the_quantity_of_each_note(): void
    {
        $order = Order::create(['table_id' => Table::create(['number' => 'S'])->id, 'status' => Order::STATUS_OPEN]);

        $job = PrintJob::create([
            'order_id' => $order->id,
            'printer_id' => Printer::create(['name' => 'Ausgabe'])->id,
            'type' => PrintJob::TYPE_STATIONARY_ORDER,
            'payload' => ['items' => [
                ['product_id' => 1, 'name' => 'Schnitzel', 'quantity' => 11],
                ['product_id' => 1, 'name' => 'Schnitzel', 'quantity' => 1, 'note' => 'ohne Ketchup'],
            ]],
        ]);

        $lines = array_map('strval', app(ProductionTicketRenderer::class)->render($job)[0]->lines);

        $this->assertContains('12x Schnitzel', $lines);
        $this->assertContains('  > 1x ohne Ketchup', $lines);
    }
}
