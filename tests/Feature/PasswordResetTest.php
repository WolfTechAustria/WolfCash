<?php

namespace Tests\Feature;

use App\Livewire\Admin\Users\Index as UsersIndex;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\ResetPassword;
use App\Mail\PasswordResetMail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function configureMail(): void
    {
        app(MailSettings::class)->update([
            'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls',
            'username' => 'kasse@example.test', 'from_address' => 'kasse@example.test',
            'from_name' => 'Fest', 'recipients' => '',
        ], 'geheim');
    }

    /**
     * Link aus der gesendeten Mail.
     */
    private function sentLink(): string
    {
        $url = null;

        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$url) {
            $url = $mail->url;

            return true;
        });

        return $url;
    }

    public function test_login_page_links_to_forgot_password(): void
    {
        $this->get('/login')->assertOk()->assertSee('Passwort vergessen?');
        $this->get(route('password.request'))->assertOk()->assertSee('Link senden');
    }

    public function test_user_resets_password_with_link_from_mail(): void
    {
        Mail::fake();
        $this->configureMail();
        $user = User::factory()->create(['email' => 'kellner@example.test', 'password' => 'altes-passwort']);

        Livewire::test(ForgotPassword::class)
            ->set('email', 'kellner@example.test')
            ->call('sendLink')
            ->assertHasNoErrors()
            ->assertSee('Falls es ein Konto mit dieser Adresse gibt');

        $url = $this->sentLink();
        Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo('kellner@example.test'));

        $this->get($url)->assertOk()->assertSee('Neues Passwort festlegen');

        $token = basename(parse_url($url, PHP_URL_PATH));

        Livewire::withQueryParams(['email' => 'kellner@example.test'])
            ->test(ResetPassword::class, ['token' => $token])
            ->assertSet('email', 'kellner@example.test')
            ->set('password', 'neues-passwort-1')
            ->set('password_confirmation', 'neues-passwort-1')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('neues-passwort-1', $user->fresh()->password));
        $this->assertSame(1, ActivityLog::where('event', ActivityLog::PASSWORD_RESET)->count());

        // Link gilt nur einmal
        Livewire::test(ResetPassword::class, ['token' => $token])
            ->set('email', 'kellner@example.test')
            ->set('password', 'noch-ein-passwort')
            ->set('password_confirmation', 'noch-ein-passwort')
            ->call('resetPassword')
            ->assertHasErrors('email');
    }

    public function test_unknown_address_gets_same_answer_and_no_mail(): void
    {
        Mail::fake();
        $this->configureMail();

        Livewire::test(ForgotPassword::class)
            ->set('email', 'niemand@example.test')
            ->call('sendLink')
            ->assertHasNoErrors()
            ->assertSee('Falls es ein Konto mit dieser Adresse gibt');

        Mail::assertNothingSent();
    }

    public function test_invalid_token_and_mismatched_passwords_are_rejected(): void
    {
        $user = User::factory()->create(['email' => 'kellner@example.test', 'password' => 'altes-passwort']);

        Livewire::test(ResetPassword::class, ['token' => 'falsch'])
            ->set('email', 'kellner@example.test')
            ->set('password', 'neues-passwort-1')
            ->set('password_confirmation', 'anders-passwort')
            ->call('resetPassword')
            ->assertHasErrors(['password' => 'confirmed']);

        Livewire::test(ResetPassword::class, ['token' => 'falsch'])
            ->set('email', 'kellner@example.test')
            ->set('password', 'neues-passwort-1')
            ->set('password_confirmation', 'neues-passwort-1')
            ->call('resetPassword')
            ->assertHasErrors('email');

        $this->assertTrue(Hash::check('altes-passwort', $user->fresh()->password));
    }

    public function test_without_mail_server_the_user_is_sent_to_an_admin(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'kellner@example.test']);

        Livewire::test(ForgotPassword::class)
            ->set('email', 'kellner@example.test')
            ->call('sendLink')
            ->assertHasErrors('email')
            ->assertSee('nicht eingerichtet');

        Mail::assertNothingSent();
    }

    public function test_requests_are_throttled(): void
    {
        Mail::fake();
        $this->configureMail();
        User::factory()->create(['email' => 'kellner@example.test']);

        $component = Livewire::test(ForgotPassword::class);

        foreach (range(1, 3) as $attempt) {
            $component->set('email', 'kellner@example.test')->call('sendLink')->assertHasNoErrors();
        }

        $component->set('email', 'kellner@example.test')->call('sendLink')->assertHasErrors('email');

        Mail::assertSentCount(3);
    }

    public function test_admin_sends_reset_link_from_users_page(): void
    {
        Mail::fake();
        $this->configureMail();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create(['email' => 'kellner@example.test']);

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->assertSee('Passwort-Link senden')
            ->call('sendResetLink', $user->id)
            ->assertHasNoErrors()
            ->assertSee('Link zum Zurücksetzen des Passworts an kellner@example.test gesendet');

        Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo('kellner@example.test'));
        $this->assertSame($admin->id, ActivityLog::where('event', ActivityLog::PASSWORD_RESET_REQUESTED)->value('user_id'));
    }
}
