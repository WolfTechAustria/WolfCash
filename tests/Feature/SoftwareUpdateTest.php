<?php

namespace Tests\Feature;

use App\Events\SoftwareUpdateStarted;
use App\Livewire\Admin\Updates\Index as UpdatesPage;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Event;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\UpdateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class SoftwareUpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private string $helper;

    protected function setUp(): void
    {
        parent::setUp();

        $base = storage_path('framework/testing/updates-'.uniqid());
        $this->directory = $base.'/updates';
        $this->helper = $base.'/wolfcash-update';

        File::ensureDirectoryExists($base);
        File::put($this->helper, "#!/bin/sh\n");

        config([
            'updates.directory' => $this->directory,
            'updates.helper' => $this->helper,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->directory));

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    private function writeStatus(array $status): void
    {
        File::ensureDirectoryExists($this->directory);
        File::put($this->directory.'/status.json', json_encode($status));
    }

    private function requestFile(): ?array
    {
        $path = $this->directory.'/request.json';

        return is_file($path) ? json_decode(File::get($path), true) : null;
    }

    public function test_defaults_check_on_and_auto_install_off(): void
    {
        $this->assertTrue(Setting::updateCheckEnabled());
        $this->assertFalse(Setting::updateAutoInstall());
    }

    public function test_auto_install_requires_nightly_check(): void
    {
        Setting::putValue(Setting::UPDATE_AUTO_INSTALL, true);
        $this->assertTrue(Setting::updateAutoInstall());

        Setting::putValue(Setting::UPDATE_CHECK_ENABLED, false);
        $this->assertFalse(Setting::updateAutoInstall());
    }

    public function test_settings_command_reports_admin_choice(): void
    {
        Setting::putValue(Setting::UPDATE_AUTO_INSTALL, true);

        $this->artisan('wolfcash:update-settings')
            ->expectsOutput('check_enabled=1')
            ->expectsOutput('auto_install=1')
            ->assertSuccessful();

        Setting::putValue(Setting::UPDATE_CHECK_ENABLED, false);

        $this->artisan('wolfcash:update-settings')
            ->expectsOutput('check_enabled=0')
            ->expectsOutput('auto_install=0')
            ->assertSuccessful();
    }

    public function test_admin_toggles_are_saved_and_logged(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(UpdatesPage::class)
            ->assertSet('checkEnabled', true)
            ->assertSet('autoInstall', false)
            ->set('autoInstall', true)
            ->assertSet('autoInstall', true);

        $this->assertTrue(Setting::updateAutoInstall());
        $this->assertTrue(ActivityLog::where('event', ActivityLog::SETTINGS_UPDATED)->exists());
    }

    public function test_disabling_check_also_disables_auto_install(): void
    {
        $this->actingAs($this->admin());
        Setting::putValue(Setting::UPDATE_AUTO_INSTALL, true);

        Livewire::test(UpdatesPage::class)
            ->assertSet('autoInstall', true)
            ->set('checkEnabled', false)
            ->assertSet('autoInstall', false)
            ->set('autoInstall', true)
            ->assertSet('autoInstall', false);

        $this->assertFalse(Setting::updateCheckEnabled());
        $this->assertFalse(Setting::boolean(Setting::UPDATE_AUTO_INSTALL));
    }

    public function test_check_now_writes_request_for_helper(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(UpdatesPage::class)
            ->call('checkNow')
            ->assertHasNoErrors()
            ->assertSee('Prüfung')
            ->assertSee('angefordert');

        $request = $this->requestFile();
        $this->assertSame(UpdateManager::ACTION_CHECK, $request['action']);
        $this->assertSame($admin->name, $request['requested_by']);
        $this->assertTrue(ActivityLog::where('event', ActivityLog::UPDATE_REQUESTED)->exists());
    }

    public function test_install_is_offered_when_update_available(): void
    {
        $this->actingAs($this->admin());
        $this->writeStatus([
            'state' => 'idle',
            'result' => 'update_available',
            'branch' => null,
            'current_version' => 'v2.0.0',
            'current_ahead' => 0,
            'latest_version' => 'v2.1.0',
            'versions' => [
                ['version' => 'v2.0.1', 'date' => now()->subDay()->toIso8601String(), 'subject' => 'Druckfehler behoben'],
                ['version' => 'v2.1.0', 'date' => now()->toIso8601String(), 'subject' => 'Tischplan schneller laden'],
                ['version' => 'nicht-gültig', 'subject' => 'wird verworfen'],
            ],
            'current' => ['sha' => 'aaaaaaa1111', 'date' => now()->subDay()->toIso8601String(), 'subject' => 'Alt'],
            'remote' => ['sha' => 'bbbbbbb2222', 'date' => now()->toIso8601String(), 'subject' => 'Neu'],
            'pending_commits' => [
                ['sha' => 'bbbbbbb2222', 'date' => now()->toIso8601String(), 'subject' => 'Add table plan cache'],
            ],
            'checked_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ]);

        $this->assertSame(['v2.0.1', 'v2.1.0'], array_column(app(UpdateManager::class)->status()['versions'], 'version'));

        Livewire::test(UpdatesPage::class)
            ->assertSee('Neue Version verfügbar: v2.1.0')
            ->assertSee('2 neue Versionen')
            ->assertSeeInOrder(['v2.1.0', 'Tischplan schneller laden', 'v2.0.1', 'Druckfehler behoben'])
            ->assertSee('Add table plan cache')
            ->assertSee('v2.1.0 installieren')
            ->assertDontSee('wird verworfen')
            ->call('installNow')
            ->assertHasNoErrors();

        $this->assertSame(UpdateManager::ACTION_INSTALL, $this->requestFile()['action']);
    }

    public function test_development_server_shows_changes_after_release(): void
    {
        $this->actingAs($this->admin());
        $this->writeStatus([
            'state' => 'idle',
            'result' => 'up_to_date',
            'branch' => 'main',
            'current_version' => 'v2.0.0',
            'current_ahead' => 3,
            'latest_version' => 'v2.0.0',
            'current' => ['sha' => 'ccccccc3333', 'date' => now()->toIso8601String(), 'subject' => 'Neu'],
            'updated_at' => now()->toIso8601String(),
        ]);

        Livewire::test(UpdatesPage::class)
            ->assertSee('WolfCash ist aktuell')
            ->assertSee('+ 3 Änderungen danach')
            ->assertSee('Branch main')
            ->assertDontSeeHtml('wire:click="installNow"');
    }

    public function test_install_starts_loading_overlay(): void
    {
        $this->actingAs($this->admin());
        $this->writeStatus([
            'state' => 'idle',
            'result' => 'update_available',
            'latest_version' => 'v2.0.1',
            'updated_at' => now()->toIso8601String(),
        ]);

        Event::fake([SoftwareUpdateStarted::class]);

        Livewire::test(UpdatesPage::class)
            ->assertDontSeeHtml('data-update-installing')
            ->call('installNow')
            ->assertDispatched('update-install-started')
            // Seite pollt nicht mehr über Livewire, das Overlay ist aktiv.
            ->assertDontSeeHtml('wire:poll')
            ->assertSeeHtml('data-update-installing');

        // Alle anderen offenen Geräte bekommen das Signal über Reverb.
        Event::assertDispatched(SoftwareUpdateStarted::class);
    }

    public function test_update_started_is_broadcast_immediately_on_public_channel(): void
    {
        $event = new SoftwareUpdateStarted;

        $this->assertInstanceOf(ShouldBroadcastNow::class, $event);
        $this->assertSame('system', $event->broadcastOn()->name);
        $this->assertSame('update.started', $event->broadcastAs());
    }

    public function test_install_still_works_when_reverb_is_unreachable(): void
    {
        $this->actingAs($this->admin());
        $this->writeStatus([
            'state' => 'idle',
            'result' => 'update_available',
            'updated_at' => now()->subHour()->toIso8601String(),
        ]);
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.options.host' => '127.0.0.1', 'broadcasting.connections.reverb.options.port' => 1]);

        Livewire::test(UpdatesPage::class)
            ->call('installNow')
            ->assertHasNoErrors()
            ->assertDispatched('update-install-started');

        $this->assertSame('install', $this->requestFile()['action'] ?? null);
    }

    public function test_public_status_needs_no_login_and_hides_details(): void
    {
        $this->writeStatus(['state' => 'installing', 'latest_version' => 'v9.9.9', 'updated_at' => now()->toIso8601String()]);

        $response = $this->getJson(route('system.update-status'))
            ->assertOk()
            ->assertExactJson(['busy' => true]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->writeStatus(['state' => 'idle', 'result' => 'installed', 'updated_at' => now()->toIso8601String()]);

        $this->getJson(route('system.update-status'))->assertExactJson(['busy' => false]);
    }

    public function test_public_status_bridges_gap_between_check_and_install(): void
    {
        // Ältere wolfcash-update-Versionen melden zwischen Prüfung und
        // Installation kurz "idle / update_available".
        $this->writeStatus(['state' => 'idle', 'result' => 'update_available', 'updated_at' => now()->toIso8601String()]);
        $this->getJson(route('system.update-status'))->assertExactJson(['busy' => true]);

        // Ein altes Prüfergebnis (nächtliche Prüfung) blockiert nicht.
        $this->writeStatus(['state' => 'idle', 'result' => 'update_available', 'updated_at' => now()->subMinutes(5)->toIso8601String()]);
        $this->getJson(route('system.update-status'))->assertExactJson(['busy' => false]);
    }

    public function test_maintenance_page_reloads_itself(): void
    {
        $this->artisan('down')->assertSuccessful();

        try {
            $this->get('/')
                ->assertStatus(503)
                ->assertSee('Update wird installiert')
                ->assertSee('window.location.reload()', false)
                ->assertDontSee('/build/assets/', false);

            $this->getJson(route('system.update-status'))->assertStatus(503);
        } finally {
            $this->artisan('up');
        }
    }

    public function test_update_overlay_is_loaded_on_every_page(): void
    {
        $this->assertStringContainsString(
            "import './update-overlay';",
            File::get(resource_path('js/app.js')),
        );
    }

    public function test_failed_install_request_does_not_start_overlay(): void
    {
        $this->actingAs($this->admin());
        File::delete(config('updates.helper'));

        Livewire::test(UpdatesPage::class)
            ->call('installNow')
            ->assertNotDispatched('update-install-started')
            ->assertHasErrors('update');
    }

    public function test_status_endpoint_reports_progress(): void
    {
        $this->actingAs($this->admin());
        $this->writeStatus(['state' => 'installing', 'updated_at' => now()->toIso8601String()]);

        $this->getJson(route('admin.updates.status'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['busy' => true, 'state' => 'installing']);

        $this->writeStatus(['state' => 'idle', 'result' => 'installed', 'updated_at' => now()->toIso8601String()]);

        $this->getJson(route('admin.updates.status'))
            ->assertOk()
            ->assertJson(['busy' => false, 'state' => 'idle', 'result' => 'installed']);
    }

    public function test_status_endpoint_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        $this->getJson(route('admin.updates.status'))->assertForbidden();
    }

    public function test_second_request_is_refused_while_busy(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(UpdatesPage::class)
            ->call('checkNow')
            ->call('installNow')
            ->assertHasErrors('update');

        $this->assertSame(UpdateManager::ACTION_CHECK, $this->requestFile()['action']);
    }

    public function test_running_state_blocks_and_stale_state_does_not(): void
    {
        $manager = app(UpdateManager::class);

        $this->writeStatus(['state' => 'installing', 'updated_at' => now()->toIso8601String()]);
        $this->assertTrue($manager->isBusy());

        $this->writeStatus(['state' => 'installing', 'updated_at' => now()->subHours(2)->toIso8601String()]);
        $this->assertFalse($manager->isBusy());
        $this->assertSame(UpdateManager::STATE_IDLE, $manager->status()['state']);
    }

    public function test_request_refused_when_helper_missing(): void
    {
        File::delete($this->helper);
        $this->actingAs($this->admin());

        Livewire::test(UpdatesPage::class)
            ->assertSee('nicht eingerichtet')
            ->call('checkNow')
            ->assertHasErrors('update');

        $this->assertNull($this->requestFile());
    }

    public function test_page_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        $this->get(route('admin.updates'))->assertForbidden();
    }

    public function test_admin_can_open_page(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.updates'))
            ->assertOk()
            ->assertSee('Software-Updates')
            ->assertSee('Noch nicht geprüft');
    }
}
