<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Die Seiten der Verwaltung stehen im Menü „Einstellungen“ unten links.
 */
class SettingsMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_finds_administration_below_general_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                'System zurücksetzen',
                'Allgemeine Einstellungen',
                'Verwaltung',
                route('admin.clubs'),
                route('admin.users'),
                route('admin.activity-log'),
                route('admin.backups'),
                route('admin.updates'),
                'Kasse öffnen',
                'Ausloggen',
            ], false);
    }

    public function test_staff_sees_no_administration(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]))
            ->get(route('admin.orders'))
            ->assertOk()
            ->assertSee('Kasse öffnen')
            ->assertDontSee('Verwaltung')
            ->assertDontSee(route('admin.users'), false);
    }
}
