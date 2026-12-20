<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\User;
use App\Services\ServerMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Kacheln unter "Dienste" in der Übersicht: Zeitplaner, Queue-Worker,
 * Drucker, Code-Stand.
 */
class ServiceBadgesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_scheduler_heartbeat_fresh_old_and_missing(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.dashboard'))
            ->assertSee('Zeitplaner')
            ->assertSee('noch kein Lebenszeichen');

        Cache::forever(ServerMetrics::SCHEDULER_HEARTBEAT, now()->subSeconds(20)->timestamp);
        $this->get(route('admin.dashboard'))->assertSee('läuft');

        Cache::forever(ServerMetrics::SCHEDULER_HEARTBEAT, now()->subMinutes(10)->timestamp);
        $this->get(route('admin.dashboard'))
            ->assertSee('steht')
            ->assertSee('Druck-Fallback, SumUp-Abgleich und Sicherung laufen nicht');
    }

    public function test_worker_heartbeat_is_written_by_queue_loop(): void
    {
        config(['queue.default' => 'database']);

        event(new \Illuminate\Queue\Events\Looping('database', 'default'));

        $age = app(ServerMetrics::class)->collect()['worker']['age_seconds'];
        $this->assertNotNull($age);
        $this->assertLessThan(5, $age);

        Cache::forever(ServerMetrics::WORKER_HEARTBEAT, now()->subMinutes(5)->timestamp);
        $this->actingAs($this->admin());
        $this->get(route('admin.dashboard'))
            ->assertSee('Queue-Worker')
            ->assertSee('Druckjobs bleiben liegen');
    }

    public function test_printer_reachability(): void
    {
        // Ein echter, lauschender Port als "Drucker".
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($server, $errstr);
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);

        // Ein Port, auf dem nichts läuft.
        $closed = stream_socket_server('tcp://127.0.0.1:0');
        $closedPort = (int) substr(strrchr(stream_socket_get_name($closed, false), ':'), 1);
        fclose($closed);

        Printer::create(['name' => 'Schank', 'is_active' => true, 'connection_type' => Printer::CONNECTION_NETWORK, 'ip_address' => '127.0.0.1', 'port' => $port]);
        Printer::create(['name' => 'Küche', 'is_active' => true, 'connection_type' => Printer::CONNECTION_NETWORK, 'ip_address' => '127.0.0.1', 'port' => $closedPort]);
        Printer::create(['name' => 'Cloud', 'is_active' => true, 'connection_type' => Printer::CONNECTION_CLOUDPRNT, 'last_seen_at' => now()->subSeconds(10)]);
        Printer::create(['name' => 'Alt', 'is_active' => false, 'connection_type' => Printer::CONNECTION_NETWORK, 'ip_address' => '127.0.0.1', 'port' => $closedPort]);

        $printers = app(ServerMetrics::class)->collect()['printers'];
        fclose($server);

        $this->assertSame(3, $printers['total']);
        $this->assertSame(2, $printers['reachable']);
        $this->assertSame(['Küche'], $printers['offline']);

        $this->actingAs($this->admin());
        $this->get(route('admin.dashboard'))
            ->assertSee('2/3 erreichbar')
            ->assertSee('nicht erreichbar: Küche');
    }

    public function test_stale_scripts_are_detected(): void
    {
        $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wolfcash-opcache-'.uniqid();
        File::ensureDirectoryExists($base.'/app');
        File::ensureDirectoryExists($base.'/storage/framework/views');
        File::put($base.'/app/Neu.php', '<?php');
        File::put($base.'/app/Alt.php', '<?php');
        File::put($base.'/storage/framework/views/x.php', '<?php');

        $now = time();
        touch($base.'/app/Neu.php', $now);
        touch($base.'/app/Alt.php', $now - 100);
        touch($base.'/storage/framework/views/x.php', $now);

        $scripts = [
            $base.'/app/Neu.php' => ['timestamp' => $now - 50],                 // nach dem Cachen geändert
            $base.'/app/Alt.php' => ['timestamp' => $now - 100],                // unverändert
            $base.'/storage/framework/views/x.php' => ['timestamp' => $now - 50], // kompilierte View: ignorieren
            '/anderswo/vendor.php' => ['timestamp' => 1],                       // außerhalb der App
        ];

        $this->assertSame(1, ServerMetrics::staleScripts($scripts, $base));

        File::deleteDirectory($base);
    }

    public function test_staff_sees_badges_without_admin_links(): void
    {
        Printer::create(['name' => 'Schank', 'is_active' => true, 'connection_type' => Printer::CONNECTION_NETWORK, 'ip_address' => '']);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('0/1 erreichbar')
            ->assertDontSee(route('admin.printers').'" class="flex items-start', false)
            ->assertDontSee(route('admin.backups'), false);
    }

    public function test_log_errors_badge_counts_recent_errors_and_shows_details(): void
    {
        $now = now();
        $log = implode("\n", [
            '['.$now->copy()->subDays(2)->format('Y-m-d H:i:s').'] testing.ERROR: Alter Fehler',
            '['.$now->copy()->subHour()->format('Y-m-d H:i:s').'] testing.ERROR: Drucker nicht erreichbar {"exception":"x"}',
            '#0 stacktrace line',
            '['.$now->copy()->subMinutes(5)->format('Y-m-d H:i:s').'] testing.INFO: Nur Info',
            '['.$now->copy()->subMinutes(2)->format('Y-m-d H:i:s').'] testing.CRITICAL: Datenbank weg',
        ]);

        $entries = ServerMetrics::parseLogErrors($log, $now->copy()->subDay());

        $this->assertCount(2, $entries);
        $this->assertSame('CRITICAL', $entries[1]['level']);
        $this->assertStringStartsWith('Drucker nicht erreichbar', $entries[0]['message']);

        Cache::put('metrics:log-errors', ['count' => 2, 'latest' => array_reverse($entries)], 60);

        $this->actingAs($this->admin());

        $this->get(route('admin.dashboard'))
            ->assertSee('Log-Fehler (24 h)')
            ->assertSee('2 Fehler');

        \Livewire\Livewire::test(\App\Livewire\Admin\Dashboard\Index::class)
            ->call('openLogErrors')
            ->assertSee('Log-Fehler der letzten 24 Stunden (2)')
            ->assertSee('Datenbank weg');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));
        \Livewire\Livewire::test(\App\Livewire\Admin\Dashboard\Index::class)
            ->call('openLogErrors')
            ->assertForbidden();
    }

    public function test_tail_reads_only_end_of_large_file(): void
    {
        $path = storage_path('framework/testing-tail.log');
        File::put($path, str_repeat("alte Zeile\n", 2000)."letzte Zeile\n");

        $tail = ServerMetrics::tail($path, 100);

        $this->assertStringEndsWith("letzte Zeile\n", $tail);
        $this->assertLessThanOrEqual(100, strlen($tail));

        File::delete($path);
    }

    public function test_mail_badge_states(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.dashboard'))->assertSee('E-Mail')->assertSee('nicht eingerichtet');

        app(\App\Services\MailSettings::class)->update([
            'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls',
            'username' => 'kasse@example.test', 'from_address' => 'kasse@example.test',
            'from_name' => 'Fest', 'recipients' => 'chef@example.test',
        ], 'geheim');

        $this->get(route('admin.dashboard'))->assertSee('noch nichts gesendet');

        \Illuminate\Support\Facades\Mail::fake();
        app(\App\Services\MailSettings::class)->send(['chef@example.test'], new \App\Mail\TestMail);

        $this->assertNotNull(app(\App\Services\MailSettings::class)->status()['last_success_at']);

        Cache::forever(\App\Services\MailSettings::STATUS_CACHE, [
            'last_success_at' => now()->subDay()->toIso8601String(),
            'last_error' => 'Connection refused',
            'last_error_at' => now()->toIso8601String(),
        ]);

        $this->get(route('admin.dashboard'))->assertSee('Connection refused');
    }

    public function test_clock_offset_and_badge(): void
    {
        $this->assertSame(0, ServerMetrics::clockOffset('Fri, 18 Dec 2026 10:00:00 GMT', strtotime('2026-12-18 10:00:00 UTC') + 0.3));
        $this->assertSame(90, ServerMetrics::clockOffset('Fri, 18 Dec 2026 10:00:00 GMT', strtotime('2026-12-18 10:01:30 UTC')));
        $this->assertNull(ServerMetrics::clockOffset('kein Datum', microtime(true)));

        config(['services.clock_check.enabled' => true]);
        \Illuminate\Support\Facades\Http::fake([
            'github.com*' => \Illuminate\Support\Facades\Http::response('', 200, ['Date' => now()->subMinutes(2)->toRfc7231String()]),
        ]);

        $clock = app(ServerMetrics::class)->collect()['clock'];
        $this->assertEqualsWithDelta(120, $clock['offset_seconds'], 2);

        $this->actingAs($this->admin());
        $this->get(route('admin.dashboard'))->assertSee('Systemzeit')->assertSee('Min vor');
    }

    public function test_ssl_badge_only_for_public_https_url(): void
    {
        config(['app.url' => 'http://kassa.example.com']);
        $this->assertNull(app(ServerMetrics::class)->collect()['ssl']);

        config(['app.url' => 'https://192.168.1.10']);
        $this->assertNull(app(ServerMetrics::class)->collect()['ssl']);

        config(['app.url' => 'https://kassa.example.com']);
        Cache::put('metrics:ssl:kassa.example.com', ['valid_until' => now()->addDays(10)->timestamp, 'error' => null], 60);

        $ssl = app(ServerMetrics::class)->collect()['ssl'];
        $this->assertSame('kassa.example.com', $ssl['host']);
        $this->assertContains($ssl['days_left'], [9, 10]);

        $this->actingAs($this->admin());
        $this->get(route('admin.dashboard'))->assertSee('SSL-Zertifikat')->assertSee('kassa.example.com · bis');
    }
}
