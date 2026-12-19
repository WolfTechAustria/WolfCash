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
}
