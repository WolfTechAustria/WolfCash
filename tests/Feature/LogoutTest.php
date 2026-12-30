<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ausloggen-Knopf in der Seitenleiste des Admins.
 */
class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_staff_see_the_button_and_log_out(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_STAFF] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Ausloggen')
                ->assertSee('action="'.route('logout').'"', false);

            $this->post(route('logout'))->assertRedirect(route('login'));

            $this->assertGuest();
            $this->get(route('dashboard'))->assertRedirect(route('login'));
            $this->assertSame(1, ActivityLog::where('event', ActivityLog::LOGOUT)->where('user_id', $user->id)->count());
        }
    }

    public function test_session_is_cleared_but_app_device_stays(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->withSession(['mobile_device_id' => 42, 'geheim' => 'x'])
            ->post(route('logout'))
            ->assertSessionHas('mobile_device_id', 42)
            ->assertSessionMissing('geheim');
    }

    public function test_without_login_it_leads_to_the_login_page(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get('/logout')->assertStatus(405);
    }
}
