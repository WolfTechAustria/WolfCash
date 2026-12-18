<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tag/Nacht-Umschaltung: Cookie "wolfcash_theme" steuert die Klasse am
 * <html>-Element, der Umschalter steht auch im Admin-Bereich.
 */
class ThemeToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
    }

    public function test_admin_defaults_to_night_and_shows_toggle(): void
    {
        $this->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('<html lang="de" class="dark">', false)
            ->assertSee('<meta name="theme-color" content="#17140f">', false)
            ->assertSee('data-theme-toggle-label', false)
            ->assertSee('Nachtansicht');
    }

    public function test_admin_renders_day_view_from_cookie(): void
    {
        $this->withUnencryptedCookie('wolfcash_theme', 'light')
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertSee('<html lang="de" class="">', false)
            ->assertSee('<meta name="theme-color" content="#faf7f0">', false);
    }

    public function test_without_choice_page_follows_device_setting(): void
    {
        $html = $this->get(route('admin.settings'))->assertOk()->getContent();

        // Wird im <head> vor dem ersten Zeichnen ausgeführt.
        $head = substr($html, 0, strpos($html, '</head>'));
        $this->assertStringContainsString("prefers-color-scheme: light", $head);
        $this->assertStringContainsString('wolfcash_theme=(light|dark)', $head);

        // Umschalter geht zur Geräteeinstellung zurück und geht mit ihr mit.
        $this->assertStringContainsString("wolfcash_theme=; max-age=0", $html);
        $this->assertStringContainsString("addEventListener?.('change'", $html);
    }

    public function test_device_gate_follows_device_setting(): void
    {
        auth()->logout();

        $this->get(route('pos.index'))
            ->assertForbidden()
            ->assertSee('prefers-color-scheme: light', false);
    }

    public function test_toggle_is_on_every_admin_page(): void
    {
        foreach (['admin.dashboard', 'admin.orders', 'admin.updates', 'admin.users'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('data-theme-toggle', false);
        }
    }
}
