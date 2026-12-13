<?php

namespace Tests\Feature;

use App\Livewire\Pos\Checkout;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\PrintOutput;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Services\PaymentReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Automatischer Belegdruck ohne (aktiven) Belegdrucker: Die Zahlung
 * wird trotzdem gebucht, der Beleg kann später nachgedruckt werden.
 */
class ReceiptPrinterMissingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, true);
    }

    private function tableWithOpenOrder(): Table
    {
        $table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bier']);
        $product = Product::create([
            'name' => 'Bier',
            'price' => 5,
            'available_quantity' => -1,
            'is_active' => true,
            'product_category_id' => $category->id,
        ]);

        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_OPEN]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 2, 'price' => 5]);

        return $table;
    }

    public function test_cash_payment_succeeds_without_receipt_printer(): void
    {
        Livewire::test(Checkout::class, ['table' => $this->tableWithOpenOrder()])
            ->call('payOpen', 'cash')
            ->assertSet('paymentFinished', true)
            ->assertHasErrors('receiptPrint')
            ->assertSee('Zahlung gebucht, aber der Beleg wurde nicht gedruckt');

        $payment = Payment::sole();
        $this->assertSame(10.0, (float) $payment->amount);
        $this->assertSame(Order::STATUS_PAID, Order::sole()->status);

        $job = PrintJob::where('payment_id', $payment->id)->sole();
        $this->assertNull($job->printer_id);
        $this->assertFalse((bool) $job->ready_to_print);
        $this->assertSame(PaymentReceiptService::PRINTER_MISSING, $job->payload['automatic_print_failed']);
        $this->assertSame(0, PrintOutput::count());
    }

    public function test_inactive_receipt_printer_does_not_block_payment(): void
    {
        $printer = Printer::create(['name' => 'Bon', 'is_active' => false]);
        Setting::putValue(Setting::RECEIPT_PRINTER_ID, $printer->id);

        Livewire::test(Checkout::class, ['table' => $this->tableWithOpenOrder()])
            ->call('payOpen', 'cash')
            ->assertSet('paymentFinished', true)
            ->assertHasErrors('receiptPrint');

        $this->assertNull(PrintJob::sole()->printer_id);
    }

    public function test_receipt_can_be_reprinted_once_printer_is_configured(): void
    {
        $component = Livewire::test(Checkout::class, ['table' => $this->tableWithOpenOrder()])
            ->call('payOpen', 'cash');

        $printer = Printer::create(['name' => 'Bon', 'is_active' => true]);
        Setting::putValue(Setting::RECEIPT_PRINTER_ID, $printer->id);

        $component->call('printReceipt', Payment::sole()->id)
            ->assertHasNoErrors('receiptPrint');

        $this->assertSame($printer->id, PrintJob::sole()->printer_id);
        $this->assertSame($printer->id, PrintOutput::sole()->printer_id);
    }

    public function test_checkout_shows_amounts_with_decimal_comma(): void
    {
        Livewire::test(Checkout::class, ['table' => $this->tableWithOpenOrder()])
            ->assertSee('10,00 €')
            ->assertDontSee('10.00 €')
            ->call('payOpen', 'cash')
            ->assertSee('10,00 €');
    }

    public function test_configured_printer_prints_automatically_without_warning(): void
    {
        $printer = Printer::create(['name' => 'Bon', 'is_active' => true]);
        Setting::putValue(Setting::RECEIPT_PRINTER_ID, $printer->id);

        Livewire::test(Checkout::class, ['table' => $this->tableWithOpenOrder()])
            ->call('payOpen', 'cash')
            ->assertSet('paymentFinished', true)
            ->assertHasNoErrors('receiptPrint');

        $job = PrintJob::sole();
        $this->assertSame($printer->id, $job->printer_id);
        $this->assertNull($job->payload['automatic_print_failed']);
        $this->assertSame(1, PrintOutput::count());
    }
}
