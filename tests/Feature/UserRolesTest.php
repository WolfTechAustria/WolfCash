<?php

namespace Tests\Feature;

use App\Livewire\Admin\CardReaders\Index as CardReaders;
use App\Livewire\Admin\Settings\Index as Settings;
use App\Livewire\Admin\Users\Index as Users;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Rollen: Admins dürfen alles, Mitarbeiter nur den Betrieb.
 */
class UserRolesTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF_PAGES = [
        '/dashboard',
        '/admin',
        '/admin/orders',
        '/admin/cancellations',
        '/admin/daily-summary',
        '/admin/daily-closings',
        '/admin/product-reports',
        '/admin/print-jobs',
        '/pos',
    ];

    private const ADMIN_PAGES = [
        '/admin/devices',
        '/admin/card-readers',
        '/admin/sumup/connect',
        '/admin/tables',
        '/admin/products',
        '/admin/product-groups',
        '/admin/product-categories',
        '/admin/printers',
        '/admin/production-stations',
        '/admin/settings',
        '/admin/users',
        '/admin/activity-log',
        '/admin/system-reset',
    ];

    public function test_staff_sees_operations_but_not_configuration(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        foreach (self::STAFF_PAGES as $page) {
            $this->get($page)->assertOk();
        }

        foreach (self::ADMIN_PAGES as $page) {
            $this->get($page)->assertForbidden();
        }

        $table = Table::create(['number' => '1', 'name' => 'Tisch 1']);
        $this->get(route('admin.tables.qr.png', $table))->assertForbidden();
    }

    public function test_admin_sees_configuration(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/admin/users', '/admin/settings', '/admin/card-readers', '/admin/devices'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_navigation_hides_configuration_for_staff(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->get('/admin/orders')
            ->assertSee('Bestellungen')
            ->assertDontSee(route('admin.users'), false)
            ->assertDontSee(route('admin.card-readers'), false)
            ->assertDontSee('Allgemeine Einstellungen');

        $this->actingAs(User::factory()->create())
            ->get('/admin/orders')
            ->assertSee(route('admin.users'), false)
            ->assertSee('Allgemeine Einstellungen');
    }

    public function test_staff_cannot_call_admin_components_directly(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        Livewire::test(Settings::class)->assertForbidden();
        Livewire::test(Users::class)->assertForbidden();
        Livewire::test(CardReaders::class)->assertForbidden();
    }

    public function test_new_users_are_staff_by_default_and_role_can_be_set(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Users::class)
            ->call('create')
            ->set('name', 'Kellner')
            ->set('email', 'kellner@example.com')
            ->set('password', 'geheim123')
            ->set('password_confirmation', 'geheim123')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Mitarbeiter');

        $waiter = User::where('email', 'kellner@example.com')->sole();
        $this->assertFalse($waiter->isAdmin());

        Livewire::test(Users::class)
            ->call('edit', $waiter->id)
            ->set('role', User::ROLE_ADMIN)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($waiter->fresh()->isAdmin());
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $waiter->id, 'event' => 'user.updated']);
    }

    public function test_admin_cannot_demote_self(): void
    {
        $admin = User::factory()->create();
        User::factory()->create();

        $this->actingAs($admin);

        Livewire::test(Users::class)
            ->call('edit', $admin->id)
            ->set('role', User::ROLE_STAFF)
            ->call('save')
            ->assertHasErrors('role');

        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_other_admins_can_be_demoted_and_deleted_while_one_remains(): void
    {
        $admin = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();

        $this->actingAs($admin);

        Livewire::test(Users::class)
            ->call('edit', $second->id)
            ->set('role', User::ROLE_STAFF)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($second->fresh()->isAdmin());

        Livewire::test(Users::class)->call('delete', $third->id)->assertHasNoErrors();
        $this->assertModelMissing($third);

        $this->assertSame(1, User::where('role', User::ROLE_ADMIN)->count());
    }

    public function test_admin_cannot_delete_self(): void
    {
        $admin = User::factory()->create();
        User::factory()->staff()->create();

        $this->actingAs($admin);

        Livewire::test(Users::class)->call('delete', $admin->id)->assertHasErrors('delete');

        $this->assertModelExists($admin);
    }
}
