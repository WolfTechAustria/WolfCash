<?php

namespace Tests\Feature;

use App\Livewire\Admin\DailyClosings\Actions as ClosingActions;
use App\Livewire\Admin\Settings\MailSettingsForm;
use App\Mail\DailyClosingMail;
use App\Mail\TestMail;
use App\Models\ActivityLog;
use App\Models\DailyClosing;
use App\Models\Setting;
use App\Models\User;
use App\Services\DailyClosingPdf;
use App\Services\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tagesabschluss als PDF herunterladen und per E-Mail senden,
 * Mailserver unter Admin → Einstellungen → E-Mail.
 */
class DailyClosingMailTest extends TestCase
{
    use RefreshDatabase;

    private function closing(): DailyClosing
    {
        return DailyClosing::create([
            'business_date' => '2026-12-18',
            'closed_at' => '2026-12-18 23:10:00',
            'closed_by' => null,
            'orders_total' => 2,
            'orders_paid' => 2,
            'orders_cancelled' => 0,
            'gross_amount' => 24,
            'cancelled_amount' => 4,
            'payable_amount' => 20,
            'paid_amount' => 20,
            'cash_amount' => 15,
            'card_amount' => 5,
            'payments_count' => 2,
            'cancellations_count' => 1,
            'cancelled_quantity' => 1,
            'snapshot' => [
                'summary' => ['payable_amount' => 20, 'paid_amount' => 20, 'cash_amount' => 15, 'card_amount' => 5],
                'orders' => [[
                    'id' => 1,
                    'table_number' => '4',
                    'items' => [
                        ['product_name' => 'Schnitzel', 'quantity' => 2, 'cancelled_quantity' => 1, 'price' => 4],
                        ['product_name' => 'Bier', 'quantity' => 4, 'cancelled_quantity' => 0, 'price' => 4],
                    ],
                ]],
                'payments' => [
                    ['order_id' => 1, 'table_number' => '4', 'payment_method' => 'cash', 'amount' => 15, 'created_at' => '2026-12-18T20:00:00+01:00'],
                    ['order_id' => 1, 'table_number' => '4', 'payment_method' => 'card', 'amount' => 5, 'created_at' => '2026-12-18T20:05:00+01:00'],
                ],
                'cancellations' => [
                    ['product_name' => 'Schnitzel', 'table_number' => '4', 'quantity' => 1, 'price' => 4, 'reason' => 'Falsch boniert'],
                ],
            ],
        ]);
    }

    private function configureMail(): void
    {
        app(MailSettings::class)->update([
            'host' => 'smtp.example.test',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'kasse@example.test',
            'from_address' => 'kasse@example.test',
            'from_name' => 'Gasthaus Test',
            'recipients' => 'chef@example.test, buero@example.test',
        ], 'geheim');
    }

    public function test_pdf_is_built_from_snapshot(): void
    {
        $closing = $this->closing();
        $pdf = app(DailyClosingPdf::class);

        $this->assertStringStartsWith('%PDF', $pdf->render($closing));
        $this->assertSame('tagesabschluss-2026-12-18.pdf', $pdf->filename($closing));
    }

    public function test_staff_can_download_pdf(): void
    {
        $closing = $this->closing();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(ClosingActions::class, ['dailyClosingId' => $closing->id])
            ->call('downloadPdf')
            ->assertFileDownloaded('tagesabschluss-2026-12-18.pdf');
    }

    public function test_send_mail_to_prefilled_recipients(): void
    {
        Mail::fake();
        $this->configureMail();
        $closing = $this->closing();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(ClosingActions::class, ['dailyClosingId' => $closing->id])
            ->assertSet('recipients', 'chef@example.test, buero@example.test')
            ->call('toggleMailForm')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Tagesabschluss wurde an chef@example.test, buero@example.test gesendet.');

        Mail::assertSent(DailyClosingMail::class, function (DailyClosingMail $mail) use ($closing) {
            return $mail->closing->is($closing)
                && $mail->hasTo('chef@example.test')
                && $mail->hasTo('buero@example.test')
                && ($mail->from[0]['address'] ?? null) === 'kasse@example.test'
                && ($mail->from[0]['name'] ?? null) === 'Gasthaus Test';
        });

        $this->assertSame(1, ActivityLog::where('event', ActivityLog::DAILY_CLOSING_SENT)->count());
    }

    public function test_mail_has_pdf_attachment_and_summary(): void
    {
        $mail = new DailyClosingMail($this->closing());

        $attachments = $mail->attachments();
        $this->assertCount(1, $attachments);
        $this->assertSame('tagesabschluss-2026-12-18.pdf', $attachments[0]->as);
        $this->assertSame('application/pdf', $attachments[0]->mime);

        $mail->assertHasSubject('Tagesabschluss 18.12.2026 – '.\App\Support\Branding::name())
            ->assertSeeInText('Tagesabschluss 18.12.2026')
            ->assertSeeInText('20,00 €');
    }

    public function test_invalid_recipient_is_rejected(): void
    {
        Mail::fake();
        $this->configureMail();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(ClosingActions::class, ['dailyClosingId' => $this->closing()->id])
            ->set('recipients', 'chef@example.test, kein-mail')
            ->call('send')
            ->assertHasErrors('recipients');

        Mail::assertNothingSent();
    }

    public function test_without_mail_server_a_hint_is_shown(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(ClosingActions::class, ['dailyClosingId' => $this->closing()->id])
            ->call('toggleMailForm')
            ->assertSee('E-Mail ist noch nicht eingerichtet')
            ->set('recipients', 'chef@example.test')
            ->call('send')
            ->assertHasErrors('recipients');

        Mail::assertNothingSent();
    }

    public function test_actions_are_shown_on_closing_details(): void
    {
        $closing = $this->closing();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        $this->get(route('admin.daily-closings.show', $closing))
            ->assertOk()
            ->assertSee('PDF herunterladen')
            ->assertSee('Per E-Mail senden');
    }

    public function test_admin_saves_mail_settings_and_password_stays_secret(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(MailSettingsForm::class)
            ->assertSee('Nicht eingerichtet')
            ->set('host', 'smtp.example.test')
            ->set('encryption', 'ssl')
            ->assertSet('port', 465)
            ->set('username', 'kasse@example.test')
            ->set('password', 'geheim')
            ->set('fromAddress', 'kasse@example.test')
            ->set('recipients', 'chef@example.test; buero@example.test')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('password', '')
            ->assertSet('hasPassword', true)
            ->assertSet('recipients', 'chef@example.test, buero@example.test')
            ->assertSee('Eingerichtet')
            ->set('testRecipient', 'chef@example.test')
            ->call('sendTest')
            ->assertHasNoErrors()
            ->assertSee('Test-Mail an chef@example.test gesendet.');

        // Verschlüsselt gespeichert, nicht im Klartext und nicht im Protokoll.
        $this->assertNotSame('geheim', Setting::valueOf(MailSettings::PASSWORD));
        $this->assertStringNotContainsString('geheim', (string) ActivityLog::query()->pluck('properties')->toJson());
        $this->assertTrue(app(MailSettings::class)->hasPassword());

        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('chef@example.test'));

        // Leeres Passwortfeld behält das gespeicherte, "entfernen" löscht es.
        Livewire::test(MailSettingsForm::class)->call('save');
        $this->assertTrue(app(MailSettings::class)->hasPassword());

        Livewire::test(MailSettingsForm::class)->set('removePassword', true)->call('save');
        $this->assertFalse(app(MailSettings::class)->hasPassword());
    }

    public function test_sender_address_is_required_with_server(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(MailSettingsForm::class)
            ->set('host', 'smtp.example.test')
            ->call('save')
            ->assertHasErrors('fromAddress');
    }

    public function test_mail_settings_are_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(MailSettingsForm::class)->assertForbidden();
    }
}
