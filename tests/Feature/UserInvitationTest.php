<?php

namespace Tests\Feature;

use App\Livewire\Admin\Users\Index as UsersIndex;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Mail\PasswordResetMail;
use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://kassa.example.test']);

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    private function configureMail(): void
    {
        app(MailSettings::class)->update([
            'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls',
            'username' => 'kasse@example.test', 'from_address' => 'kasse@example.test',
            'from_name' => 'Fest', 'recipients' => '',
        ], 'geheim');
    }

    private function createUser(string $password = '', string $confirmation = ''): Testable
    {
        return Livewire::actingAs($this->admin)
            ->test(UsersIndex::class)
            ->call('create')
            ->set('name', 'Clara Kellner')
            ->set('email', 'clara@example.test')
            ->set('password', $password)
            ->set('password_confirmation', $confirmation)
            ->call('save');
    }

    private function lastInvitation(): UserInvitationMail
    {
        return Mail::sent(UserInvitationMail::class)->last();
    }

    private function setPassword(string $url, string $password, bool $invitation = true): Testable
    {
        auth()->logout();

        return Livewire::withQueryParams(['email' => 'clara@example.test'])
            ->test(ResetPassword::class, [
                'token' => basename(parse_url($url, PHP_URL_PATH)),
                'invitation' => $invitation,
            ])
            ->set('password', $password)
            ->set('password_confirmation', $password)
            ->call('resetPassword');
    }

    public function test_user_without_password_is_invited_and_sets_it(): void
    {
        Mail::fake();
        $this->configureMail();

        $this->createUser()
            ->assertHasNoErrors()
            ->assertSee('Die Einladung ist an clara@example.test unterwegs')
            ->assertSee('Einladung offen')
            ->assertSee('Einladung erneut senden');

        $mail = $this->lastInvitation();
        $this->assertTrue($mail->hasTo('clara@example.test'));
        $this->assertStringStartsWith('https://kassa.example.test/einladung/', $mail->url);
        $this->assertStringContainsString('gültig 7 Tage', $mail->render());

        $this->get($mail->url)->assertOk()->assertSee('Lege dein Passwort fest');

        // Auch nach Tagen noch gültig, anders als der Link zum Zurücksetzen
        $this->travel(6)->days();

        $this->setPassword($mail->url, 'mein-passwort-1')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $user = User::where('email', 'clara@example.test')->sole();
        $this->assertTrue(Hash::check('mein-passwort-1', $user->password));
        $this->assertFalse($user->hasPendingInvitation());

        Livewire::test(Login::class)
            ->set('email', 'clara@example.test')
            ->set('password', 'mein-passwort-1')
            ->call('login')
            ->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);

        // Nur einmal verwendbar
        $this->setPassword($mail->url, 'noch-ein-passwort')->assertHasErrors('email');
        $this->assertSame(1, ActivityLog::where('event', ActivityLog::PASSWORD_RESET)->count());
    }

    public function test_invitation_expires_and_can_be_sent_again(): void
    {
        Mail::fake();
        $this->configureMail();
        $this->createUser();
        $old = $this->lastInvitation()->url;

        $this->travel(8)->days();
        $this->setPassword($old, 'mein-passwort-1')->assertHasErrors('email')->assertSee('neue');

        Livewire::actingAs($this->admin)
            ->test(UsersIndex::class)
            ->call('sendResetLink', User::where('email', 'clara@example.test')->value('id'))
            ->assertSee('Einladung an clara@example.test gesendet');

        $new = $this->lastInvitation()->url;
        $this->assertNotSame($old, $new);
        $this->setPassword($old, 'mein-passwort-1')->assertHasErrors('email');
        $this->setPassword($new, 'mein-passwort-1')->assertHasNoErrors();
    }

    public function test_invitation_ends_when_admin_sets_password(): void
    {
        Mail::fake();
        $this->configureMail();
        $this->createUser();
        $user = User::where('email', 'clara@example.test')->sole();

        Livewire::actingAs($this->admin)
            ->test(UsersIndex::class)
            ->call('edit', $user->id)
            ->set('password', 'vom-admin-1')
            ->set('password_confirmation', 'vom-admin-1')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDontSee('Einladung offen');

        $this->setPassword($this->lastInvitation()->url, 'mein-passwort-1')->assertHasErrors('email');
        $this->assertTrue(Hash::check('vom-admin-1', $user->fresh()->password));
    }

    public function test_reset_link_does_not_work_as_longer_valid_invitation(): void
    {
        Mail::fake();
        $this->configureMail();
        $this->createUser();

        Livewire::test(ForgotPassword::class)->set('email', 'clara@example.test')->call('sendLink');
        $url = Mail::sent(PasswordResetMail::class)->last()->url;
        $this->assertStringStartsWith('https://kassa.example.test/passwort-zuruecksetzen/', $url);

        $this->setPassword($url, 'mein-passwort-1', invitation: true)->assertHasErrors('email');

        // Als normaler Link schon, damit ist auch die Einladung erledigt
        $this->setPassword($url, 'mein-passwort-1', invitation: false)->assertHasNoErrors();
        $this->assertFalse(User::where('email', 'clara@example.test')->sole()->hasPendingInvitation());
    }

    public function test_password_is_required_without_mail_server(): void
    {
        $this->createUser()->assertHasErrors(['password' => 'required'])->assertSee('Bitte ein Passwort vergeben');

        $this->assertDatabaseMissing('users', ['email' => 'clara@example.test']);
    }

    public function test_no_invitation_when_password_is_given_or_incomplete(): void
    {
        Mail::fake();
        $this->configureMail();

        $this->createUser('', 'geheim1234')->assertHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'clara@example.test']);

        $this->createUser('geheim1234', 'geheim1234')->assertHasNoErrors()->assertDontSee('Einladung offen');
        Mail::assertNothingSent();
    }

    public function test_failed_mail_keeps_user_and_tells_admin(): void
    {
        $this->configureMail();
        $this->mock(\App\Services\MailSettings::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('send')->andThrow(new \RuntimeException('SMTP nicht erreichbar'));
        });

        $this->createUser()
            ->assertSet('showForm', false)
            ->assertSee('konnte aber nicht gesendet werden')
            ->assertSee('Einladung offen');

        $this->assertDatabaseHas('users', ['email' => 'clara@example.test']);
    }

    public function test_link_ignores_forged_host(): void
    {
        Mail::fake();
        $this->configureMail();
        \Illuminate\Support\Facades\URL::forceRootUrl('http://evil.example');

        $this->createUser();

        $this->assertStringStartsWith('https://kassa.example.test/einladung/', $this->lastInvitation()->url);
    }
}
