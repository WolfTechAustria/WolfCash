<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings\StartLogoForm;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\SystemResetService;
use App\Support\StartLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Vereinslogo auf der Startseite, hochgeladen unter Einstellungen.
 */
class StartLogoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_start_page_without_logo(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('zum Administrationsbereich')
            ->assertDontSee(route('start-logo'), false);

        $this->get(route('login'))->assertOk()->assertDontSee(route('start-logo'), false);
        $this->get(route('start-logo'))->assertNotFound();
    }

    /**
     * upload/removeUpload sind eingebaute JS-Methoden von $wire: ein
     * wire:click="upload" erreicht den Server nie (Knopf ohne Wirkung).
     */
    public function test_buttons_do_not_call_livewire_magic_upload_methods(): void
    {
        $this->actingAs($this->admin());

        $html = Livewire::test(StartLogoForm::class)->html();

        $this->assertStringContainsString('wire:click="saveLogo"', $html);
        $this->assertDoesNotMatchRegularExpression('/wire:click="(upload|uploadMultiple|removeUpload|cancelUpload)\b/', $html);
    }

    public function test_admin_uploads_logo_and_it_appears_on_start_page(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.settings'))->assertOk()->assertSee('Logo hochladen');

        Livewire::test(StartLogoForm::class)
            ->set('logo', UploadedFile::fake()->image('verein.png', 400, 200))
            ->call('saveLogo')
            ->assertHasNoErrors()
            ->assertSee('Das Logo wurde gespeichert');

        Storage::disk('local')->assertExists('branding/logo.png');
        $this->assertSame(1, ActivityLog::where('description', 'Logo der Startseite hochgeladen')->count());

        auth()->logout();

        $this->get('/')->assertOk()->assertSee(route('start-logo'), false);
        foreach ([route('login'), route('password.request'), route('password.reset', ['token' => 'abc'])] as $page) {
            $this->get($page)->assertOk()->assertSee(route('start-logo'), false);
        }
        $this->get(route('start-logo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_storage_failure_shows_message_instead_of_error_500(): void
    {
        $this->actingAs($this->admin());

        // Ordner nicht anlegbar: an seiner Stelle liegt eine Datei
        Storage::disk('local')->put('branding', 'x');

        Livewire::test(StartLogoForm::class)
            ->set('logo', UploadedFile::fake()->image('verein.png', 400, 200))
            ->call('saveLogo')
            ->assertHasErrors('logo')
            ->assertSee('Das Logo konnte nicht gespeichert werden');

        $this->assertNull(StartLogo::path());
    }

    public function test_new_upload_replaces_old_logo_and_remove_deletes_it(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(StartLogoForm::class)
            ->set('logo', UploadedFile::fake()->image('alt.png'))
            ->call('saveLogo');

        Livewire::test(StartLogoForm::class)
            ->set('logo', UploadedFile::fake()->image('neu.jpg'))
            ->call('saveLogo');

        Storage::disk('local')->assertMissing('branding/logo.png');
        Storage::disk('local')->assertExists('branding/logo.jpg');

        Livewire::test(StartLogoForm::class)
            ->call('removeLogo')
            ->assertSee('Das Logo wurde entfernt.');

        $this->assertFalse(StartLogo::exists());
        Storage::disk('local')->assertMissing('branding/logo.jpg');
    }

    public function test_only_images_up_to_two_megabytes(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(StartLogoForm::class)
            ->set('logo', UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'))
            ->call('saveLogo')
            ->assertHasErrors('logo');

        Livewire::test(StartLogoForm::class)
            ->set('logo', UploadedFile::fake()->image('riesig.png')->size(3000))
            ->call('saveLogo')
            ->assertHasErrors('logo');

        Livewire::test(StartLogoForm::class)
            ->call('saveLogo')
            ->assertHasErrors('logo');

        $this->assertFalse(StartLogo::exists());
    }

    public function test_staff_cannot_upload(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(StartLogoForm::class)->assertForbidden();
    }

    public function test_settings_reset_removes_logo(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(StartLogoForm::class)
            ->set('logo', UploadedFile::fake()->image('verein.png'))
            ->call('saveLogo');

        app(SystemResetService::class)->reset([SystemResetService::CATEGORY_SETTINGS]);

        $this->assertFalse(StartLogo::exists());
        Storage::disk('local')->assertMissing('branding/logo.png');
    }

    public function test_upload_works_behind_https_proxy_that_forwards_plain_http(): void
    {
        config(['app.url' => 'https://kassa.example.com']);
        Storage::fake('tmp-for-tests');
        $this->actingAs($this->admin());

        // Livewire signiert die Upload-Adresse mit https …
        \Illuminate\Support\Facades\URL::forceRootUrl('https://kassa.example.com');
        $signed = \Illuminate\Support\Facades\URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5));
        \Illuminate\Support\Facades\URL::forceRootUrl(null);

        // … der Tunnel liefert die Anfrage aber als http mit Port 443 ab.
        $this->withHeaders(['X-Forwarded-Port' => '443'])
            ->post(str_replace('https://', 'http://', $signed), [
                'files' => [UploadedFile::fake()->image('verein.png')],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'paths');
    }

    public function test_failed_transfer_shows_german_hint(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(StartLogoForm::class)
            ->call('_uploadErrored', 'logo', null, false)
            ->assertHasErrors('logo')
            ->assertSee('Das Bild konnte nicht zum Server übertragen werden.');
    }
}
