<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Livewire\Admin\CardReaders\Index as CardReaders;
use App\Livewire\Pos\Checkout;
use App\Models\ActivityLog;
use App\Models\CardPayment;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\SumUpConnection;
use App\Models\Table;
use App\Models\User;
use App\Services\CardPaymentService;
use App\Services\SumUp\SumUpOAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fakes\FakeSumUp;
use Tests\TestCase;

/**
 * Tap to Pay: SumUp-Konto per OAuth verbinden, Tokens an Geräte
 * ausgeben, Zahlung über das SDK in der App, Prüfung am Server.
 */
class TapToPayTest extends TestCase
{
    use RefreshDatabase;

    private FakeSumUp $sumUp;

    private Table $table;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $this->sumUp = (new FakeSumUp)->install();

        $this->table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $group = ProductGroup::create(['name' => 'Getränke']);
        $category = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Getränke']);

        $beer = Product::create([
            'name' => 'Bier',
            'price' => 5,
            'available_quantity' => -1,
            'is_active' => true,
            'product_category_id' => $category->id,
        ]);

        $this->order = Order::create(['table_id' => $this->table->id, 'status' => Order::STATUS_OPEN]);

        OrderItem::create([
            'order_id' => $this->order->id,
            'product_id' => $beer->id,
            'quantity' => 2,
            'price' => 5,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Hilfen
    |--------------------------------------------------------------------------
    */

    private function connect(?string $expiresIn = '+1 hour'): SumUpConnection
    {
        return SumUpConnection::create([
            'merchant_code' => 'MTEST',
            'access_token' => 'at_stored',
            'refresh_token' => 'rt_stored',
            'access_token_expires_at' => now()->modify($expiresIn),
        ]);
    }

    private function device(DeviceStatus $status = DeviceStatus::Approved): Device
    {
        return Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => 'Handy 1',
            'platform' => 'android',
            'status' => $status,
            'api_token' => 'device-token',
        ]);
    }

    private function credentials()
    {
        return $this->withToken('device-token')->postJson('/api/sumup/tap-to-pay/credentials');
    }

    private function checkout()
    {
        return Livewire::test(Checkout::class, ['table' => $this->table]);
    }

    private function startTapToPay()
    {
        return $this->checkout()
            ->call('nativeTapToPayStatus', true)
            ->call('startRemainingCardPayment', 'tap_to_pay');
    }

    /*
    |--------------------------------------------------------------------------
    | OAuth-Verbindung
    |--------------------------------------------------------------------------
    */

    public function test_admin_connects_sumup_account_via_oauth(): void
    {
        $admin = User::factory()->create();

        $location = $this->actingAs($admin)
            ->get(route('admin.sumup.connect'))
            ->assertRedirect()
            ->headers->get('Location');

        $this->assertStringStartsWith('https://api.sumup.test/authorize?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('code', $query['response_type']);
        $this->assertSame('cc_test', $query['client_id']);
        $this->assertSame('https://kassa.example.com/sumup/oauth/callback', $query['redirect_uri']);
        $this->assertSame('payments transactions.history user.profile_readonly', $query['scope']);

        // Rücksprung ohne Anmeldung (öffentliche Adresse)
        auth()->logout();

        $this->get('/sumup/oauth/callback?code=abc&state='.$query['state'])
            ->assertRedirect(route('admin.card-readers'))
            ->assertSessionHas('success');

        $connection = SumUpConnection::sole();

        $this->assertSame('MTEST', $connection->merchant_code);
        $this->assertSame('at_1', $connection->access_token);
        $this->assertSame('rt_1', $connection->refresh_token);
        $this->assertSame($admin->id, $connection->connected_by);
        $this->assertSame('authorization_code', $this->sumUp->tokenRequests[0]['grant_type']);
        $this->assertSame('abc', $this->sumUp->tokenRequests[0]['code']);

        // Tokens verschlüsselt gespeichert
        $this->assertNotSame('at_1', DB::table('sumup_connections')->value('access_token'));

        $this->assertDatabaseHas('activity_logs', ['event' => ActivityLog::SUMUP_CONNECTED, 'user_id' => $admin->id]);

        // state ist nur einmal gültig
        $this->get('/sumup/oauth/callback?code=abc&state='.$query['state'])
            ->assertSessionHas('error');
    }

    public function test_callback_rejects_unknown_state(): void
    {
        $this->get('/sumup/oauth/callback?code=abc&state=forged')
            ->assertRedirect(route('admin.card-readers'))
            ->assertSessionHas('error');

        $this->assertSame(0, SumUpConnection::count());
        $this->assertSame([], $this->sumUp->tokenRequests);
    }

    public function test_callback_rejects_other_merchant_account(): void
    {
        $this->sumUp->oauthMerchantCode = 'MOTHER';

        $url = app(SumUpOAuth::class)->authorizationUrl(User::factory()->create());
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->get('/sumup/oauth/callback?code=abc&state='.$query['state'])
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'MOTHER'));

        $this->assertSame(0, SumUpConnection::count());
    }

    public function test_redirect_uri_is_absolute_without_webhook_base_url(): void
    {
        config([
            'app.url' => 'https://kasse.example.at',
            'services.sumup.webhook_base_url' => '',
            'services.sumup.oauth_redirect_uri' => null,
        ]);

        $this->assertSame(
            'https://kasse.example.at/sumup/oauth/callback',
            app(SumUpOAuth::class)->redirectUri()
        );
    }

    public function test_admin_page_shows_connection_and_disconnects(): void
    {
        $this->actingAs(User::factory()->create());
        $this->connect();

        Livewire::test(CardReaders::class)
            ->assertSee('Verbunden')
            ->assertSee('MTEST')
            ->call('disconnectSumUp')
            ->assertSee('Mit SumUp verbinden');

        $this->assertSame(0, SumUpConnection::count());
    }

    /*
    |--------------------------------------------------------------------------
    | Zugangsdaten für die App
    |--------------------------------------------------------------------------
    */

    public function test_approved_device_gets_short_lived_token(): void
    {
        $this->device();
        $this->connect();

        $this->credentials()
            ->assertOk()
            ->assertJson([
                'access_token' => 'at_stored',
                'merchant_code' => 'MTEST',
                'affiliate_key' => 'aff_test',
            ])
            ->assertJsonMissingPath('refresh_token');

        $this->assertSame([], $this->sumUp->tokenRequests);
    }

    public function test_token_is_refreshed_shortly_before_expiry(): void
    {
        $this->device();
        $this->connect('+5 minutes');

        $this->credentials()
            ->assertOk()
            ->assertJson(['access_token' => 'at_1']);

        $this->assertSame('refresh_token', $this->sumUp->tokenRequests[0]['grant_type']);
        $this->assertSame('rt_stored', $this->sumUp->tokenRequests[0]['refresh_token']);
        $this->assertSame('rt_1', SumUpConnection::sole()->refresh_token);
    }

    public function test_expired_connection_asks_admin_to_reconnect(): void
    {
        $this->device();
        $this->connect('-1 minute');
        $this->sumUp->failTokenRefresh = true;

        $this->credentials()
            ->assertStatus(503)
            ->assertJson(['message' => 'Die SumUp-Verbindung ist abgelaufen. Bitte im Admin neu verbinden.']);
    }

    public function test_no_token_without_connection_disabled_cards_or_approval(): void
    {
        $device = $this->device();

        $this->credentials()->assertStatus(503);

        $this->connect();
        Setting::putValue(Setting::CARD_PAYMENT_ENABLED, false);
        $this->credentials()->assertStatus(503);

        Setting::putValue(Setting::CARD_PAYMENT_ENABLED, true);
        $device->update(['status' => DeviceStatus::Blocked]);
        $this->credentials()->assertStatus(403);

        $this->withToken('wrong')->postJson('/api/sumup/tap-to-pay/credentials')->assertStatus(401);
    }

    /*
    |--------------------------------------------------------------------------
    | Zahlung an der Kasse
    |--------------------------------------------------------------------------
    */

    public function test_buttons_appear_only_when_app_reports_tap_to_pay(): void
    {
        $this->connect();

        $this->checkout()
            ->assertDontSee('Rest · Tap to Pay')
            ->call('nativeTapToPayStatus', true)
            ->assertSee('Rest · Tap to Pay')
            ->assertSee('Auswahl · Tap to Pay');
    }

    public function test_reason_from_app_is_shown_when_tap_to_pay_is_unavailable(): void
    {
        $this->connect();

        $this->checkout()
            ->call('nativeTapToPayStatus', false, 'SumUp-Anmeldung fehlgeschlagen.')
            ->assertSee('Tap to Pay nicht verfügbar: SumUp-Anmeldung fehlgeschlagen.')
            ->assertSee('Erneut prüfen')
            ->call('nativeTapToPayStatus', true)
            ->assertDontSee('Tap to Pay nicht verfügbar')
            ->assertSee('Rest · Tap to Pay');
    }

    public function test_iphone_button_stays_on_top_when_tap_to_pay_is_not_ready(): void
    {
        $this->connect();

        // Apple: auf dem iPhone nie ausgeblendet, Grund per Popup.
        $component = $this->checkout()
            ->call('nativeTapToPayStatus', false, 'Bitte iOS aktualisieren.', true, true);

        $html = $component->html();
        $this->assertLessThan(strpos($html, 'Auswahl · Bar'), strpos($html, 'Rest · Tap to Pay'));

        $component
            ->assertSeeHtml('wire:click="tapToPayUnavailable"')
            ->call('tapToPayUnavailable')
            ->assertSet('paymentErrorMessage', 'Tap to Pay nicht verfügbar: Bitte iOS aktualisieren.')
            ->assertDispatched('tap-to-pay-recheck')
            ->assertSet('cardPaymentCanceled', false);

        $this->assertSame(0, CardPayment::count());
    }

    public function test_unavailable_without_reason_does_not_mention_iphone(): void
    {
        $this->connect();

        $this->checkout()
            ->call('nativeTapToPayStatus', false, null, true, true)
            ->call('tapToPayUnavailable')
            ->assertSet('paymentErrorMessage', 'Tap to Pay nicht verfügbar: Tap to Pay ist auf diesem Gerät gerade nicht bereit.');
    }

    public function test_button_starts_activation_until_terms_are_accepted(): void
    {
        $this->connect();

        $this->checkout()
            ->call('nativeTapToPayStatus', true, null, true, false)
            ->assertSee('Rest · Tap to Pay')
            ->assertSee('noch nicht aktiviert')
            ->assertSeeHtml('window.__wolfcashTapToPayActivate?.()')
            ->assertDontSeeHtml("startRemainingCardPayment('tap_to_pay')")
            ->call('nativeTapToPayStatus', true, null, true, true)
            ->assertDontSee('noch nicht aktiviert')
            ->assertSeeHtml("startRemainingCardPayment('tap_to_pay')");
    }

    public function test_no_tap_to_pay_button_without_server_setup_or_on_android(): void
    {
        $this->checkout()
            ->call('nativeTapToPayStatus', false, 'Tap to Pay ist am Server nicht eingerichtet.', true, false)
            ->assertDontSee('Rest · Tap to Pay')
            ->assertDontSee('Tap to Pay nicht verfügbar');

        $this->connect();

        $this->checkout()
            ->call('nativeTapToPayStatus', false, null, false, false)
            ->assertDontSee('Rest · Tap to Pay')
            ->assertSee('Rest · Karte');
    }

    public function test_admin_grants_activation_from_the_app(): void
    {
        $device = $this->device();
        $admin = User::factory()->create(['name' => 'Chefin', 'email' => 'chefin@example.com', 'role' => User::ROLE_ADMIN]);
        User::factory()->create(['email' => 'kellner@example.com', 'role' => User::ROLE_STAFF]);

        $grant = fn (string $email, string $password) => $this->withToken('device-token')
            ->postJson('/api/sumup/tap-to-pay/activation-grant', ['email' => $email, 'password' => $password]);

        $grant('chefin@example.com', 'falsch')
            ->assertStatus(422)
            ->assertJson(['message' => 'E-Mail oder Passwort ist falsch.']);

        $grant('kellner@example.com', 'password')
            ->assertStatus(403)
            ->assertJson(['message' => 'Tap to Pay kann nur ein Admin aktivieren.']);

        $grant('chefin@example.com', 'password')
            ->assertOk()
            ->assertJson(['granted' => true, 'name' => 'Chefin']);

        $log = ActivityLog::query()
            ->where('event', ActivityLog::TAP_TO_PAY_ACTIVATION)
            ->latest('id')
            ->first();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($device->id, $log->subject_id);
        $this->assertTrue($log->properties['granted']);
        $this->assertSame(3, ActivityLog::query()->where('event', ActivityLog::TAP_TO_PAY_ACTIVATION)->count());

        $this->withToken('wrong')
            ->postJson('/api/sumup/tap-to-pay/activation-grant', ['email' => 'chefin@example.com', 'password' => 'password'])
            ->assertStatus(401);
    }

    public function test_start_sends_server_side_amount_to_app(): void
    {
        $this->connect();

        $component = $this->startTapToPay()->assertHasNoErrors();

        $cardPayment = CardPayment::sole();

        $this->assertSame(CardPayment::CHANNEL_TAP_TO_PAY, $cardPayment->channel);
        $this->assertNull($cardPayment->card_reader_id);
        $this->assertSame(CardPayment::STATUS_PENDING, $cardPayment->status);

        $component
            ->assertSet('pendingCardPaymentId', $cardPayment->id)
            ->assertSee('Tap to Pay: Karte oder Handy des Gastes')
            ->assertDispatched('tap-to-pay-start', payment: [
                'requestId' => (string) $cardPayment->id,
                'amountCents' => 1000,
                'currency' => 'EUR',
                'foreignTransactionId' => $cardPayment->foreign_transaction_id,
            ]);
    }

    public function test_start_without_connection_keeps_cash_possible(): void
    {
        $this->startTapToPay()
            ->assertHasErrors('payment')
            ->assertSet('pendingCardPaymentId', null);

        $this->assertSame(0, CardPayment::count());

        $this->checkout()->call('payOpen', 'cash')->assertSet('paymentFinished', true);
    }

    public function test_paid_with_tap_to_pay_is_booked_after_server_check(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        // App meldet Erfolg, SumUp kennt die Transaktion noch nicht: bleibt offen.
        $component
            ->call('tapToPayFinished', $cardPayment->id, 'success', null, 'TTPCODE')
            ->assertSet('pendingCardPaymentId', $cardPayment->id);

        $this->assertSame(0, Payment::count());

        $this->sumUp->payWithTapToPay($cardPayment->foreign_transaction_id, 1000);

        $component
            ->call('pollCardPayment')
            ->assertHasNoErrors()
            ->assertSet('paymentFinished', true);

        $cardPayment->refresh();

        $this->assertSame(CardPayment::STATUS_COMPLETED, $cardPayment->status);
        $this->assertSame('TTPCODE', $cardPayment->sumup_transaction_code);
        $this->assertSame(Payment::CARD, Payment::sole()->payment_method);
        $this->assertSame(Order::STATUS_PAID, $this->order->fresh()->status);
        $this->assertContains(['foreign_transaction_id' => $cardPayment->foreign_transaction_id], $this->sumUp->transactionQueries);
    }

    public function test_app_success_alone_never_books(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        // Code einer Transaktion, die es bei SumUp nicht gibt
        $component->call('tapToPayFinished', $cardPayment->id, 'success', null, 'FAKE');

        $this->assertSame(0, Payment::count());
        $this->assertTrue($cardPayment->fresh()->isPending());
    }

    public function test_canceled_in_app_leaves_items_open_for_cash(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        $component
            ->call('tapToPayFinished', $cardPayment->id, 'canceled', null, null)
            ->assertSet('pendingCardPaymentId', null)
            ->assertHasErrors('payment')
            ->assertSee('Zahlung am Handy abgebrochen. Es wurde nichts abgebucht.')
            // Weitere Anfragen (Nachfragen, Rückkehr aus dem SumUp-Fenster) dürfen das Popup nicht schließen.
            ->call('$refresh')
            ->call('pollCardPayment')
            ->call('nativeTapToPayStatus', true)
            ->assertSet('cardPaymentCanceled', true)
            ->assertSee('Zahlung abgebrochen')
            ->assertSee('Zahlung am Handy abgebrochen. Es wurde nichts abgebucht.')
            ->call('dismissPaymentError')
            ->assertSet('paymentErrorMessage', null)
            ->assertDontSee('Zahlung abgebrochen');

        $this->assertSame(CardPayment::STATUS_CANCELED, $cardPayment->fresh()->status);

        $component->call('payOpen', 'cash')->assertSet('paymentFinished', true);
    }

    public function test_reported_failure_is_ignored_if_sumup_charged(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        $this->sumUp->payWithTapToPay($cardPayment->foreign_transaction_id, 1000);

        $component
            ->call('tapToPayFinished', $cardPayment->id, 'failed', 'Timeout', null)
            ->assertSet('paymentFinished', true);

        $this->assertSame(CardPayment::STATUS_COMPLETED, $cardPayment->fresh()->status);
    }

    public function test_transaction_code_fallback_requires_matching_transaction(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        // Fremde Transaktion (andere foreign_transaction_id) wird nicht übernommen
        $this->sumUp->payWithTapToPay('other-payment', 1000, 'FOREIGN');

        $component->call('tapToPayFinished', $cardPayment->id, 'success', null, 'FOREIGN');

        $this->assertTrue($cardPayment->fresh()->isPending());
        $this->assertSame(0, Payment::count());
    }

    public function test_transaction_code_fallback_when_sumup_lacks_our_id(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        $this->sumUp->payWithTapToPay(null, 1000, 'OWNCODE');

        $component
            ->call('tapToPayFinished', $cardPayment->id, 'success', null, 'OWNCODE')
            ->assertSet('paymentFinished', true);

        $this->assertSame(CardPayment::STATUS_COMPLETED, $cardPayment->fresh()->status);
    }

    public function test_charged_after_cancel_is_refunded_by_scheduler(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        $component->call('cancelCardPayment');

        $this->assertSame(CardPayment::STATUS_CANCELED, $cardPayment->fresh()->status);

        // Karte wurde genau beim Abbrechen doch belastet
        $this->sumUp->payWithTapToPay($cardPayment->foreign_transaction_id, 1000);

        app(CardPaymentService::class)->syncPending();

        $this->assertSame(CardPayment::STATUS_REFUNDED, $cardPayment->fresh()->status);
        $this->assertCount(1, $this->sumUp->refunded);
        $this->assertSame(0, Payment::count());
    }

    public function test_unfinished_tap_to_pay_expires(): void
    {
        $this->connect();

        $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        $this->travel(CardPaymentService::EXPIRES_AFTER_MINUTES + 1)->minutes();

        app(CardPaymentService::class)->syncPending();

        $this->assertSame(CardPayment::STATUS_CANCELED, $cardPayment->fresh()->status);
    }

    public function test_amount_mismatch_is_refunded(): void
    {
        $this->connect();

        $component = $this->startTapToPay();
        $cardPayment = CardPayment::sole();

        // Inzwischen bar bezahlt
        $this->checkout()->call('payOpen', 'cash');

        $this->sumUp->payWithTapToPay($cardPayment->foreign_transaction_id, 1000);

        $component->call('pollCardPayment')->assertHasErrors('payment');

        $this->assertSame(CardPayment::STATUS_REFUNDED, $cardPayment->fresh()->status);
        $this->assertSame(1, Payment::count());
    }
}
