<?php

namespace Tests\Feature;

use App\Livewire\Admin\Updates\Index as UpdatesPage;
use App\Models\User;
use App\Services\Changelog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class ChangelogTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = storage_path('framework/testing/changelog-'.uniqid());
        File::ensureDirectoryExists($this->base.'/updates');

        config([
            'updates.directory' => $this->base.'/updates',
            'updates.helper' => $this->base.'/wolfcash-update',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    private function changelog(string $content): Changelog
    {
        File::put($this->base.'/CHANGELOG.md', $content);

        return new Changelog($this->base.'/CHANGELOG.md');
    }

    public function test_parses_versions_newest_first(): void
    {
        $entries = $this->changelog(<<<'MD'
            # Änderungsprotokoll

            Einleitung, wird ignoriert.

            - auch ignoriert

            ## v2.4.1 (2026-12-18)

            QR-Codes bleiben gültig;
            Self-Order mit Filter „Alle“

            - Self-Order: Filter "Alle"
            - Reset: QR-Codes behalten
            - Release v2.4.1

            ## v2.4.0 (2026-12-16)

            Warenkorb aufteilen

            - Warenkorb aufteilen

            ## v2.0.0
            Erste Version
            MD)->entries();

        $this->assertSame(['v2.4.1', 'v2.4.0', 'v2.0.0'], array_column($entries, 'version'));
        $this->assertSame('2026-12-18', $entries[0]['date']);
        $this->assertSame('QR-Codes bleiben gültig; Self-Order mit Filter „Alle“', $entries[0]['summary']);
        $this->assertSame(['Self-Order: Filter "Alle"', 'Reset: QR-Codes behalten'], $entries[0]['changes']);
        // Änderung, die nur die Kurzbeschreibung wiederholt, fällt weg.
        $this->assertSame([], $entries[1]['changes']);
        $this->assertNull($entries[2]['date']);
        $this->assertSame('Erste Version', $entries[2]['summary']);
    }

    public function test_missing_file_gives_empty_list(): void
    {
        $this->assertSame([], (new Changelog($this->base.'/fehlt.md'))->entries());
    }

    public function test_project_changelog_is_valid(): void
    {
        $entries = app(Changelog::class)->entries();

        $this->assertNotEmpty($entries, 'CHANGELOG.md fehlt oder enthält keine Version.');

        $versions = array_column($entries, 'version');
        $sorted = $versions;
        usort($sorted, fn ($a, $b) => version_compare(ltrim($b, 'v'), ltrim($a, 'v')));
        $this->assertSame($sorted, $versions, 'CHANGELOG.md muss absteigend sortiert sein.');

        foreach ($entries as $entry) {
            $this->assertNotSame('', $entry['summary'], $entry['version'].' ohne Kurzbeschreibung.');
        }
    }

    public function test_updates_page_shows_history_and_marks_installed_version(): void
    {
        $this->app->instance(Changelog::class, $this->changelog(implode("\n", array_map(
            fn (int $patch) => "## v2.0.$patch (2026-12-1$patch)\n\nVersion $patch\n\n- Änderung $patch\n",
            range(7, 0),
        ))));

        File::put($this->base.'/updates/status.json', json_encode([
            'state' => 'idle',
            'result' => 'up_to_date',
            'current_version' => 'v2.0.7',
            'latest_version' => 'v2.0.7',
            'updated_at' => now()->toIso8601String(),
        ]));

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(UpdatesPage::class)
            ->assertSee('Versionsverlauf')
            ->assertSeeInOrder(['v2.0.7', '17.12.2026', 'installiert', 'Version 7', 'Änderung 7', 'v2.0.6'])
            ->assertSeeInOrder(['v2.0.3', 'Ältere Versionen (3)', 'v2.0.2', 'v2.0.0']);
    }
}
