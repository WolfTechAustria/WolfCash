<?php

namespace Tests\Feature;

use App\Livewire\Admin\Backups\Index as BackupsPage;
use App\Mail\BackupMail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\BackupService;
use App\Services\MailSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

/**
 * Datensicherung: Befehl, Rotation, Admin-Seite und Badge.
 */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcash-backup-test-'.uniqid();
        File::ensureDirectoryExists($this->tempDir.'/backups');

        // Die Tests laufen mit SQLite im Speicher – gesichert wird eine echte Datei.
        $source = $this->tempDir.'/source.sqlite';
        (new PDO('sqlite:'.$source))->exec('create table demo (id integer primary key, name text); insert into demo (name) values (\'Schnitzel\');');

        config([
            'backup.directory' => $this->tempDir.'/backups',
            'database.connections.backup_source' => ['driver' => 'sqlite', 'database' => $source, 'prefix' => ''],
        ]);

        $this->app->instance(BackupService::class, new BackupService('backup_source'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_command_creates_backup_and_records_success(): void
    {
        $this->artisan('wolfcash:backup')->assertSuccessful();

        $backups = app(BackupService::class)->all();

        $this->assertCount(1, $backups);
        $this->assertMatchesRegularExpression('/^wolfcash-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite$/', $backups[0]['name']);
        $this->assertStringStartsWith('SQLite format 3', (string) file_get_contents(app(BackupService::class)->path($backups[0]['name'])));

        $status = app(BackupService::class)->status();
        $this->assertNotNull($status['last_success_at']);
        $this->assertNull($status['last_error']);
        $this->assertSame(1, ActivityLog::where('event', ActivityLog::BACKUP_CREATED)->count());
    }

    public function test_only_the_newest_backups_are_kept(): void
    {
        for ($day = 1; $day <= BackupService::KEEP + 2; $day++) {
            File::put(sprintf('%s/backups/wolfcash-2020-01-%02d-120000.sqlite', $this->tempDir, $day), 'alt');
        }

        // Fremde Dateien im Ordner werden nicht angefasst.
        File::put($this->tempDir.'/backups/notiz.txt', 'bleibt');

        $name = app(BackupService::class)->create();
        $names = array_column(app(BackupService::class)->all(), 'name');

        $this->assertCount(BackupService::KEEP, $names);
        $this->assertSame($name, $names[0]);
        $this->assertNotContains('wolfcash-2020-01-01-120000.sqlite', $names);
        $this->assertNotContains('wolfcash-2020-01-03-120000.sqlite', $names);
        $this->assertContains('wolfcash-2020-01-16-120000.sqlite', $names);
        $this->assertFileExists($this->tempDir.'/backups/notiz.txt');
    }

    public function test_failure_is_recorded_and_shown(): void
    {
        // Standardverbindung der Tests ist :memory: – nicht sicherbar.
        $this->app->instance(BackupService::class, new BackupService());

        $this->artisan('wolfcash:backup')->assertFailed();

        $this->assertStringContainsString('SQLite', (string) app(BackupService::class)->status()['last_error']);

        $this->actingAs($this->admin());
        $this->get(route('admin.dashboard'))->assertSee('Datensicherung')->assertSee('fehlgeschlagen');
        $this->get(route('admin.backups'))->assertSee('Letzte Sicherung fehlgeschlagen');
    }

    public function test_admin_creates_downloads_and_deletes_backups(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.backups'))->assertOk()->assertSee('Noch keine Sicherung vorhanden.');

        $page = Livewire::test(BackupsPage::class)->call('create')->assertHasNoErrors();
        $name = app(BackupService::class)->all()[0]['name'];

        $page->assertSee($name)
            ->call('download', $name)
            ->assertFileDownloaded($name);

        // Nur echte Sicherungsdateien – keine Pfade.
        $page->call('download', '../source.sqlite')->assertHasErrors('backups');
        $page->call('delete', '../source.sqlite')->assertHasErrors('backups');
        $this->assertFileExists($this->tempDir.'/source.sqlite');

        $page->call('delete', $name);
        $this->assertSame([], app(BackupService::class)->all());
    }

    public function test_backup_can_be_sent_by_mail(): void
    {
        Mail::fake();
        app(MailSettings::class)->update([
            'host' => 'smtp.example.test',
            'port' => 587,
            'encryption' => 'tls',
            'username' => '',
            'from_address' => 'kasse@example.test',
            'from_name' => 'Kasse',
            'recipients' => 'kassier@example.test',
        ]);
        $name = app(BackupService::class)->create();
        $this->actingAs($this->admin());

        Livewire::test(BackupsPage::class)
            ->assertSet('recipients', 'kassier@example.test')
            ->call('toggleMail', $name)
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('gesendet');

        Mail::assertSent(BackupMail::class, fn (BackupMail $mail) => $mail->hasTo('kassier@example.test')
            && $mail->filename === $name
            && $mail->hasAttachment(\Illuminate\Mail\Mailables\Attachment::fromPath(app(BackupService::class)->path($name))->as($name)->withMime('application/octet-stream')));
    }

    public function test_backups_page_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        $this->get(route('admin.backups'))->assertForbidden();
    }

    public function test_backup_and_heartbeat_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events());

        $backup = $events->first(fn ($event) => str_contains((string) $event->command, 'wolfcash:backup'));
        $this->assertNotNull($backup);
        $this->assertSame('0 4 * * *', $backup->expression);

        $this->assertNotNull($events->first(fn ($event) => $event->description === 'heartbeat:scheduler'));
    }
}
