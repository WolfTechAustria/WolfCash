<?php

namespace Tests\Feature;

use App\Livewire\Admin\Dashboard\Index as Dashboard;
use App\Livewire\Admin\FailedJobs\Index as FailedJobsPage;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fehlgeschlagene Jobs ansehen, erneut versuchen und löschen
 * (Badge "Fehlgeschlagene Jobs" in der Übersicht).
 */
class FailedJobsPageTest extends TestCase
{
    use RefreshDatabase;

    private function failedJob(string $job = 'App\\Jobs\\ProcessPrintOutput', string $message = 'Drucker 10.0.0.5 nicht erreichbar'): string
    {
        $uuid = (string) Str::uuid();

        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'printing',
            'payload' => json_encode([
                'uuid' => $uuid,
                'displayName' => $job,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'attempts' => 3,
                'data' => ['commandName' => $job],
            ]),
            'exception' => "RuntimeException: {$message} in /var/www/app/Jobs/X.php:42\nStack trace:\n#0 {main}",
            'failed_at' => now(),
        ]);

        return $uuid;
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_admin_sees_failed_jobs_with_details(): void
    {
        $uuid = $this->failedJob();
        $this->actingAs($this->admin());

        $this->get(route('admin.failed-jobs'))->assertOk()->assertSee('Fehlgeschlagene Jobs');

        Livewire::test(FailedJobsPage::class)
            ->assertSee('ProcessPrintOutput')
            ->assertSee('printing')
            ->assertSee('Drucker 10.0.0.5 nicht erreichbar')
            ->assertDontSee('Stack trace')
            ->call('toggle', $uuid)
            ->assertSee('Stack trace');
    }

    public function test_empty_list(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(FailedJobsPage::class)
            ->assertSee('Keine fehlgeschlagenen Jobs.')
            ->assertDontSee('Alle löschen');
    }

    public function test_delete_single_and_all(): void
    {
        $first = $this->failedJob();
        $this->failedJob('App\\Events\\StockChanged', 'Reverb nicht erreichbar');
        $this->failedJob('App\\Events\\StockChanged', 'Reverb nicht erreichbar');
        $this->actingAs($this->admin());

        $component = Livewire::test(FailedJobsPage::class)->call('forget', $first);

        $this->assertSame(2, DB::table('failed_jobs')->count());
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $first]);

        $component->call('flush')->assertSee('2 fehlgeschlagene Jobs gelöscht.');

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(2, ActivityLog::where('event', ActivityLog::FAILED_JOBS_HANDLED)->count());
    }

    public function test_retry_puts_job_back_on_its_queue(): void
    {
        $uuid = $this->failedJob();
        $this->actingAs($this->admin());

        Livewire::test(FailedJobsPage::class)
            ->call('retry', $uuid)
            ->assertHasNoErrors()
            ->assertSee('erneut in die Warteschlange gestellt');

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'printing')->count());
        $this->assertSame(1, ActivityLog::where('event', ActivityLog::FAILED_JOBS_HANDLED)->count());
    }

    public function test_page_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        $this->get(route('admin.failed-jobs'))->assertForbidden();
    }

    public function test_dashboard_badge_links_admins_to_the_list(): void
    {
        $this->failedJob();

        $this->actingAs($this->admin());
        Livewire::test(Dashboard::class)
            ->assertSeeHtml('href="'.route('admin.failed-jobs').'"')
            ->assertSee('Antippen für Details');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));
        Livewire::test(Dashboard::class)
            ->assertDontSeeHtml('href="'.route('admin.failed-jobs').'"');
    }
}
