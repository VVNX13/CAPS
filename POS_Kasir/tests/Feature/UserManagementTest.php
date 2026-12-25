<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $username = 'admin_utama'): User
    {
        return User::factory()->create([
            'username' => $username,
            'email' => $username.'@tamankafe.id',
            'role' => 'admin',
            'password' => Hash::make('secret123'),
        ]);
    }

    public function test_admin_can_view_users_page_and_list_without_exposing_passwords(): void
    {
        $admin = $this->createAdmin();
        $staff = User::factory()->ownerMakanan()->create([
            'username' => 'owner_makan',
            'email' => 'makan@tamankafe.id',
        ]);

        $this->actingAs($admin)
            ->get('/owner/users')
            ->assertOk()
            ->assertSee('Manajemen Pengguna')
            ->assertSee('id="userTableBody"', false)
            ->assertSee('id="userModal"', false)
            ->assertSee('value="admin"', false)
            ->assertSee('value="owner_makanan"', false)
            ->assertSee('value="owner_minuman"', false)
            ->assertSee('value="dapur"', false);

        $response = $this->actingAs($admin)
            ->getJson('/owner/users/list')
            ->assertOk()
            ->assertJsonPath('success', true);

        $users = $response->json('data.users');
        $this->assertCount(2, $users);

        foreach ($users as $u) {
            $this->assertArrayNotHasKey('password', $u);
            $this->assertArrayNotHasKey('remember_token', $u);
        }

        $this->assertStringNotContainsString($admin->password, $response->getContent());
        $this->assertStringNotContainsString($staff->password, $response->getContent());
    }

    public function test_admin_can_create_user_with_hashed_password_and_supported_roles(): void
    {
        $admin = $this->createAdmin();

        $roles = ['admin', 'owner_makanan', 'owner_minuman', 'dapur'];

        foreach ($roles as $i => $role) {
            $response = $this->actingAs($admin)
                ->postJson('/owner/users', [
                    'username' => "user_{$role}",
                    'name' => "User {$i}",
                    'email' => "user_{$role}@tamankafe.id",
                    'password' => 'password123',
                    'role' => $role,
                ])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.user.role', $role);

            $this->assertArrayNotHasKey('password', $response->json('data.user'));
            $this->assertStringNotContainsString('password123', $response->getContent());

            $created = User::where('username', "user_{$role}")->firstOrFail();
            $this->assertNotSame('password123', $created->password);
            $this->assertTrue(Hash::check('password123', $created->password));
        }

        // Role 'kasir' tidak boleh diterima.
        $this->actingAs($admin)
            ->postJson('/owner/users', [
                'username' => 'user_kasir',
                'name' => 'Kasir Baru',
                'email' => 'kasir@tamankafe.id',
                'password' => 'password123',
                'role' => 'kasir',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_duplicate_username_and_email_validation_returns_422(): void
    {
        $admin = $this->createAdmin('admin_dup');
        User::factory()->ownerMakanan()->create([
            'username' => 'staf_lama',
            'email' => 'staf@tamankafe.id',
        ]);

        $dupUsername = $this->actingAs($admin)
            ->postJson('/owner/users', [
                'username' => 'staf_lama',
                'name' => 'Baru',
                'email' => 'baru@tamankafe.id',
                'password' => 'password123',
                'role' => 'owner_minuman',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertArrayHasKey('username', $dupUsername->json('errors'));

        $dupEmail = $this->actingAs($admin)
            ->postJson('/owner/users', [
                'username' => 'staf_baru',
                'name' => 'Baru',
                'email' => 'staf@tamankafe.id',
                'password' => 'password123',
                'role' => 'owner_minuman',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertArrayHasKey('email', $dupEmail->json('errors'));
    }

    public function test_admin_can_update_user_keep_password_when_blank_and_change_role(): void
    {
        $admin = $this->createAdmin();
        $staff = User::factory()->ownerMakanan()->create([
            'username' => 'staf_edit',
            'name' => 'Nama Lama',
            'email' => 'lama@tamankafe.id',
            'password' => Hash::make('oldpass123'),
        ]);
        $oldHash = $staff->password;

        // Kosongkan password saat edit -> password lama tetap dipakai, role berubah.
        $res = $this->actingAs($admin)
            ->putJson("/owner/users/{$staff->id}", [
                'username' => 'staf_updated',
                'name' => 'Nama Baru',
                'email' => 'baru@tamankafe.id',
                'password' => '',
                'role' => 'dapur',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.username', 'staf_updated')
            ->assertJsonPath('data.user.role', 'dapur');

        $this->assertArrayNotHasKey('password', $res->json('data.user'));

        $staff->refresh();
        $this->assertSame('staf_updated', $staff->username);
        $this->assertSame('Nama Baru', $staff->name);
        $this->assertSame('baru@tamankafe.id', $staff->email);
        $this->assertSame('dapur', $staff->role);
        $this->assertSame($oldHash, $staff->password);
        $this->assertTrue(Hash::check('oldpass123', $staff->password));

        // Isi password baru -> password di-hash ulang.
        $this->actingAs($admin)
            ->putJson("/owner/users/{$staff->id}", [
                'password' => 'newpass456',
            ])
            ->assertOk();

        $staff->refresh();
        $this->assertNotSame($oldHash, $staff->password);
        $this->assertTrue(Hash::check('newpass456', $staff->password));
    }

    public function test_admin_can_delete_other_user_but_not_self_or_last_admin(): void
    {
        $admin = $this->createAdmin('sole_admin');
        $staff = User::factory()->ownerMinuman()->create(['username' => 'staf_hapus']);

        // Tidak boleh menghapus akun sendiri (juga admin terakhir).
        $this->actingAs($admin)
            ->deleteJson("/owner/users/{$admin->id}")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        // Boleh menghapus akun lain.
        $this->actingAs($admin)
            ->deleteJson("/owner/users/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);

        // Jika ada admin kedua, admin pertama dapat menghapus admin kedua, tetapi tidak dirinya sendiri.
        $secondAdmin = $this->createAdmin('admin_dua');
        $this->actingAs($admin)
            ->deleteJson("/owner/users/{$secondAdmin->id}")
            ->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $secondAdmin->id]);

        $this->actingAs($admin)
            ->deleteJson("/owner/users/{$admin->id}")
            ->assertStatus(422);
    }

    public function test_non_admin_roles_and_guests_cannot_access_user_management(): void
    {
        $target = User::factory()->ownerMakanan()->create();
        $foodOwner = User::factory()->ownerMakanan()->create();
        $drinkOwner = User::factory()->ownerMinuman()->create();

        // Guest belum login tidak boleh mengakses halaman maupun endpoint.
        $this->get('/owner/users')->assertRedirect(route('login'));
        $this->getJson('/owner/users/list')->assertUnauthorized();

        foreach ([$foodOwner, $drinkOwner] as $owner) {
            $this->actingAs($owner)->get('/owner/users')->assertForbidden();
            $this->actingAs($owner)->getJson('/owner/users/list')->assertForbidden();
            $this->actingAs($owner)->postJson('/owner/users', [
                'username' => 'ilegal',
                'name' => 'Ilegal',
                'email' => 'ilegal@tamankafe.id',
                'password' => 'password123',
                'role' => 'admin',
            ])->assertForbidden();
            $this->actingAs($owner)->putJson("/owner/users/{$target->id}", ['name' => 'Diubah'])->assertForbidden();
            $this->actingAs($owner)->deleteJson("/owner/users/{$target->id}")->assertForbidden();
        }

        $dapur = User::factory()->create(['role' => 'dapur']);
        $this->actingAs($dapur)->get('/owner/users')->assertRedirect(route('dapur.dashboard'));
        $this->actingAs($dapur)->getJson('/owner/users/list')->assertForbidden();
    }

    public function test_navbar_shows_users_link_only_to_admin(): void
    {
        $admin = $this->createAdmin();
        $foodOwner = User::factory()->ownerMakanan()->create();
        $drinkOwner = User::factory()->ownerMinuman()->create();

        $this->actingAs($admin)
            ->get('/owner/reports')
            ->assertOk()
            ->assertSee('/owner/users', false);

        foreach ([$foodOwner, $drinkOwner] as $owner) {
            $this->actingAs($owner)
                ->get('/owner/reports')
                ->assertOk()
                ->assertDontSee('/owner/users', false);
        }
    }

    public function test_account_with_cash_shift_history_cannot_be_deleted_and_fk_restricts(): void
    {
        $admin = $this->createAdmin('admin_primary');
        $cashier = $this->createAdmin('admin_shift_owner');

        $shift = CashShift::create([
            'user_id' => $cashier->id,
            'opening_amount' => 100000,
            'total_cash_sales' => 50000,
            'closing_amount' => 150000,
            'expected_amount' => 150000,
            'discrepancy' => 0,
            'status' => 'closed',
            'closed_at' => now(),
        ]);

        // Controller wajib menolak penghapusan dengan HTTP 409 dan mempertahankan riwayat.
        $this->actingAs($admin)
            ->deleteJson("/owner/users/{$cashier->id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('users', ['id' => $cashier->id]);
        $this->assertDatabaseHas('cash_shifts', ['id' => $shift->id, 'user_id' => $cashier->id]);

        // Foreign key database juga wajib menolak DELETE langsung (ON DELETE RESTRICT).
        $blockedByFk = false;
        try {
            DB::table('users')->where('id', $cashier->id)->delete();
        } catch (QueryException) {
            $blockedByFk = true;
        }
        $this->assertTrue($blockedByFk, 'Foreign key cash_shifts.user_id harus RESTRICT.');
        $this->assertDatabaseHas('cash_shifts', ['id' => $shift->id, 'user_id' => $cashier->id]);
    }

    public function test_admin_cannot_change_own_role_or_demote_last_admin(): void
    {
        $admin = $this->createAdmin('admin_sole');

        // Admin tunggal tidak boleh mengubah role dirinya sendiri.
        $this->actingAs($admin)
            ->putJson("/owner/users/{$admin->id}", [
                'role' => 'owner_makanan',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame('admin', $admin->fresh()->role);

        // Bahkan jika ada admin kedua, admin tetap tidak boleh mengubah role akunnya sendiri.
        $secondAdmin = $this->createAdmin('admin_kedua');
        $this->actingAs($admin)
            ->putJson("/owner/users/{$admin->id}", [
                'role' => 'dapur',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame('admin', $admin->fresh()->role);

        // Admin pertama boleh mengubah nama dirinya sendiri selama role tetap admin.
        $this->actingAs($admin)
            ->putJson("/owner/users/{$admin->id}", [
                'name' => 'Admin Diperbarui',
                'role' => 'admin',
            ])
            ->assertOk();
        $this->assertSame('Admin Diperbarui', $admin->fresh()->name);

        // Admin pertama boleh mengubah role admin kedua (karena masih tersisa 1 admin).
        $this->actingAs($admin)
            ->putJson("/owner/users/{$secondAdmin->id}", [
                'role' => 'owner_minuman',
            ])
            ->assertOk();
        $this->assertSame('owner_minuman', $secondAdmin->fresh()->role);
    }

    public function test_admin_with_active_shift_cannot_be_demoted_until_shift_is_closed(): void
    {
        $admin = $this->createAdmin('admin_checker');
        $otherAdmin = $this->createAdmin('admin_with_shift');

        $shift = CashShift::create([
            'user_id' => $otherAdmin->id,
            'opening_amount' => 150000,
            'total_cash_sales' => 0,
            'status' => 'open',
        ]);

        // Admin dengan shift aktif tidak boleh didemotikan menjadi Owner/Dapur.
        $this->actingAs($admin)
            ->putJson("/owner/users/{$otherAdmin->id}", [
                'role' => 'owner_makanan',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Akun tidak dapat diubah role karena masih memiliki shift kasir aktif. Tutup shift terlebih dahulu.');
        $this->assertSame('admin', $otherAdmin->fresh()->role);

        // Perubahan nama dan email tetap diperbolehkan selama role tidak diubah.
        $this->actingAs($admin)
            ->putJson("/owner/users/{$otherAdmin->id}", [
                'name' => 'Kasir Shift Aktif',
                'email' => 'shiftaktif@tamankafe.id',
                'role' => 'admin',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame('Kasir Shift Aktif', $otherAdmin->fresh()->name);
        $this->assertSame('shiftaktif@tamankafe.id', $otherAdmin->fresh()->email);
        $this->assertSame('admin', $otherAdmin->fresh()->role);

        // Setelah shift ditutup, perubahan role diizinkan karena masih ada admin lain.
        $shift->update([
            'status' => 'closed',
            'closing_amount' => 150000,
            'expected_amount' => 150000,
            'discrepancy' => 0,
            'closed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->putJson("/owner/users/{$otherAdmin->id}", [
                'role' => 'owner_makanan',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'owner_makanan');
        $this->assertSame('owner_makanan', $otherAdmin->fresh()->role);

        // Admin terakhir tetap tidak dapat kehilangan role admin (meski tanpa shift aktif).
        $this->actingAs($admin)
            ->putJson("/owner/users/{$admin->id}", [
                'role' => 'owner_minuman',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame('admin', $admin->fresh()->role);
    }
}
