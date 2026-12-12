<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The "Dapur / KDS" quick-access button on the login page signs in as
 * dapur / password123 and must land on the kitchen display, not the
 * owner dashboard.
 */
class DapurQuickLoginTest extends TestCase
{
    use RefreshDatabase;

    private function kitchenUser(): User
    {
        return User::create([
            'name'     => 'Tim Dapur',
            'username' => 'dapur',
            'email'    => 'dapur@resto.id',
            'password' => Hash::make('password123'),
            'role'     => 'dapur',
        ]);
    }

    public function test_the_dapur_role_can_be_stored(): void
    {
        $this->assertSame('dapur', $this->kitchenUser()->fresh()->role);
    }

    public function test_quick_login_form_post_lands_on_the_kds(): void
    {
        $this->kitchenUser();

        $this->post('/login', ['username' => 'dapur', 'password' => 'password123'])
            ->assertRedirect(route('dapur.dashboard'));

        $this->assertAuthenticated();
    }

    public function test_json_login_returns_the_kds_redirect(): void
    {
        $this->kitchenUser();

        $this->postJson('/login', ['username' => 'dapur', 'password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('data.redirect', route('dapur.dashboard'));
    }

    public function test_kds_page_renders_for_the_kitchen(): void
    {
        $this->actingAs($this->kitchenUser())
            ->get(route('dapur.dashboard'))
            ->assertOk();
    }

    public function test_logged_in_kitchen_visiting_login_goes_back_to_kds(): void
    {
        $this->actingAs($this->kitchenUser())
            ->get('/login')
            ->assertRedirect(route('dapur.dashboard'));
    }

    public function test_kitchen_is_kept_out_of_the_owner_area(): void
    {
        $this->actingAs($this->kitchenUser())
            ->get(route('owner.dashboard'))
            ->assertRedirect(route('dapur.dashboard'));
    }
}
