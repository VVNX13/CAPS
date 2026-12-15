<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Light / dark mode: every page gets the early theme script (no white flash)
 * and a toggle button, and the stylesheet carries a dark palette.
 */
class ThemeToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_pages_have_the_theme_script_and_toggle(): void
    {
        foreach (['/', '/riwayat', '/login'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee("localStorage.getItem('theme')", false)
                ->assertSee('onclick="toggleTheme()"', false);
        }
    }

    public function test_owner_and_kitchen_navbars_have_the_toggle(): void
    {
        $admin = User::create([
            'name' => 'Admin', 'username' => 'admin_t', 'email' => 'a@t.id',
            'password' => Hash::make('secret123'), 'role' => 'admin',
        ]);
        $kitchen = User::create([
            'name' => 'Dapur', 'username' => 'dapur_t', 'email' => 'd@t.id',
            'password' => Hash::make('secret123'), 'role' => 'dapur',
        ]);

        $this->actingAs($admin)->get(route('owner.dashboard'))
            ->assertOk()->assertSee('onclick="toggleTheme()"', false);

        $this->actingAs($kitchen)->get(route('dapur.dashboard'))
            ->assertOk()->assertSee('onclick="toggleTheme()"', false);
    }

    public function test_stylesheet_defines_a_dark_palette(): void
    {
        $css = file_get_contents(public_path('assets/css/style.css'));

        $this->assertStringContainsString('[data-theme="dark"]', $css);
        $this->assertMatchesRegularExpression('/\[data-theme="dark"\]\s*\{[^}]*--bg-main:/', $css);
        $this->assertMatchesRegularExpression('/\[data-theme="dark"\]\s*\{[^}]*--card-bg:/', $css);
    }
}
