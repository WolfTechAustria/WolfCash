<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserManual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManualTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_the_manual_from_the_markdown_file(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.manual'))
            ->assertOk()
            ->assertSee('WolfCash – Anleitung')
            ->assertSee('Anleitung durchsuchen')
            ->assertSee(route('admin.manual.image', '01-login.png', false), false);
    }

    public function test_staff_can_open_the_manual_and_find_it_in_the_menu(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.manual'), false);

        $this->get(route('admin.manual'))->assertOk();
    }

    public function test_requires_a_login_for_the_manual_and_its_images(): void
    {
        $this->get(route('admin.manual'))->assertRedirect(route('login'));
        $this->get(route('admin.manual.image', '01-login.png'))->assertRedirect(route('login'));
    }

    public function test_serves_the_manual_screenshots(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.manual.image', '01-login.png'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_returns_404_for_unknown_screenshots(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.manual.image', 'gibt-es-nicht.png'))
            ->assertNotFound();
    }

    public function test_every_screenshot_referenced_in_the_manual_exists(): void
    {
        $manual = app(UserManual::class);

        preg_match_all('/\]\(screenshots\/([^)]+)\)/', file_get_contents($manual->markdownPath()), $matches);

        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $image) {
            $this->assertFileExists($manual->imagePath($image), "Bild fehlt: {$image}");
        }
    }

    /**
     * Wächter für die automatische Erweiterung: Kommt eine neue Seite dazu,
     * schlägt dieser Test fehl, bis sie in docs/admin/ADMIN-ANLEITUNG.md
     * beschrieben und per <!-- seite: routenname --> verknüpft ist.
     */
    public function test_every_page_of_the_app_is_documented_in_the_manual(): void
    {
        $manual = app(UserManual::class);

        $missing = array_diff($manual->documentableRoutes(), $manual->linkedRoutes());

        $this->assertSame([], array_values($missing),
            'Diese Seiten fehlen in der Anleitung (docs/admin/ADMIN-ANLEITUNG.md, '
            .'Abschnitt ergänzen und mit <!-- seite: routenname --> verknüpfen): '.implode(', ', $missing));
    }

    public function test_page_links_in_the_manual_point_to_existing_routes(): void
    {
        $manual = app(UserManual::class);

        foreach ($manual->linkedRoutes() as $routeName) {
            $this->assertTrue(app('router')->has($routeName), "Unbekannte Route in der Anleitung: {$routeName}");
        }
    }

    public function test_internal_links_in_the_manual_point_to_existing_sections(): void
    {
        $contents = app(UserManual::class)->contents();

        $ids = [];
        $html = '';

        foreach ($contents['chapters'] as $chapter) {
            $ids[] = $chapter['id'];
            $html .= $chapter['html'];

            foreach ($chapter['sections'] as $section) {
                $ids[] = $section['id'];
                $html .= $section['html'];
            }
        }

        preg_match_all('/href="#([^"]+)"/', $html, $matches);

        $this->assertNotEmpty($matches[1]);

        foreach (array_unique($matches[1]) as $anchor) {
            $this->assertContains(rawurldecode($anchor), $ids, "Interner Link ohne Ziel in der Anleitung: #{$anchor}");
        }
    }

    public function test_page_markers_become_links_and_are_not_shown_as_text(): void
    {
        $contents = app(UserManual::class)->parse("# H\n\n## 1. A\n\n<!-- seite: admin.orders -->\n\nText\n");

        $this->assertStringContainsString(
            '<p class="manual-page-link"><a href="'.route('admin.orders', [], false).'">',
            $contents['chapters'][0]['html']
        );
        $this->assertStringNotContainsString('seite:', $contents['chapters'][0]['html']);
        $this->assertSame(['admin.orders'], $contents['chapters'][0]['routes']);
    }

    public function test_versions_screenshot_urls_by_content(): void
    {
        $manual = app(UserManual::class);
        $version = substr(md5_file($manual->imagePath('01-login.png')), 0, 8);

        $contents = $manual->parse("# H\n\n## 1. A\n\n![Login](screenshots/01-login.png)\n");

        $this->assertStringContainsString(
            route('admin.manual.image', '01-login.png', false).'?v='.$version,
            $contents['chapters'][0]['html']
        );
    }

    public function test_gives_repeated_headings_unique_anchors(): void
    {
        $contents = app(UserManual::class)->parse("# H\n\n## 1. A\n\n### Tipps\n\nx\n\n## 2. B\n\n### Tipps\n\ny\n");

        $this->assertSame('tipps', $contents['chapters'][0]['sections'][0]['id']);
        $this->assertSame('tipps-2', $contents['chapters'][1]['sections'][0]['id']);
    }

    public function test_splits_markdown_into_chapters_sections_figures_and_notes(): void
    {
        $contents = app(UserManual::class)->parse(<<<'MD'
            # Handbuch

            ## Inhalt

            1. [Start](#1-start)

            > **Hinweis:** Demodaten.

            ## 1. Start

            Einleitung.

            ### 1.1 Erster Schritt

            ![Ein Bild](screenshots/01-login.png)

            > **Achtung:** Vorsicht.

            *[Abbildung folgt: Kasse]*

            <script>alert(1)</script>
            MD);

        $this->assertSame('Handbuch', $contents['title']);
        $this->assertCount(1, $contents['notes']);
        $this->assertCount(1, $contents['chapters']);

        $chapter = $contents['chapters'][0];
        $section = $chapter['sections'][0];

        $this->assertSame('1. Start', $chapter['title']);
        $this->assertStringContainsString('einleitung', $chapter['text']);
        $this->assertSame('11-erster-schritt', $section['id']);
        $this->assertStringContainsString('<figure class="manual-figure">', $section['html']);
        $this->assertStringContainsString('<figcaption>Ein Bild</figcaption>', $section['html']);
        $this->assertStringContainsString('manual-note manual-note-warning', $section['html']);
        $this->assertStringContainsString('<div class="manual-figure-placeholder">Abbildung folgt: Kasse</div>', $section['html']);
        $this->assertStringNotContainsString('<script>', $section['html']);
    }
}
