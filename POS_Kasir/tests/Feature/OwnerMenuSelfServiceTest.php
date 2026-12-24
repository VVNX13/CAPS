<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Self-service CRUD menu for owner_makanan & owner_minuman without admin approval.
 */
class OwnerMenuSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    private function foodCategory(): Category
    {
        return Category::factory()->makanan()->create(['name' => 'Makanan']);
    }

    private function drinkCategory(): Category
    {
        return Category::factory()->minuman()->create(['name' => 'Minuman']);
    }

    public function test_owner_makanan_can_crud_food_menu_without_admin_approval(): void
    {
        $owner = User::factory()->ownerMakanan()->create();
        $foodCat = $this->foodCategory();
        $this->drinkCategory();

        // Create: immediately active without approval
        $created = $this->actingAs($owner)
            ->postJson('/api/owner/products', [
                'category_id' => $foodCat->id,
                'name' => 'Nasi Goreng Kampung',
                'description' => 'Pedas mantap',
                'price' => 22000,
                'stock' => 30,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_active', 1);

        $productId = $created->json('data.id');

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'category_id' => $foodCat->id,
            'name' => 'Nasi Goreng Kampung',
            'is_active' => 1,
        ]);

        // Read: only food products & food category returned
        $list = $this->actingAs($owner)
            ->getJson('/api/owner/products')
            ->assertOk();

        $this->assertSame(['Nasi Goreng Kampung'], array_column($list->json('data.products'), 'name'));
        $this->assertSame(['makanan'], array_column($list->json('data.categories'), 'owner_type'));

        // Update: immediately applied
        $this->actingAs($owner)
            ->postJson('/api/owner/products', [
                'id' => $productId,
                'category_id' => $foodCat->id,
                'name' => 'Nasi Goreng Kampung Spesial',
                'description' => 'Dengan telur ceplok',
                'price' => 25000,
                'stock' => 25,
                'is_active' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Nasi Goreng Kampung Spesial',
            'price' => 25000,
            'stock' => 25,
            'is_active' => 1,
        ]);

        // Toggle inactive/active
        $this->actingAs($owner)
            ->postJson('/api/owner/products/toggle', ['id' => $productId, 'is_active' => 0])
            ->assertOk();

        $this->assertDatabaseHas('products', ['id' => $productId, 'is_active' => 0]);

        // Delete
        $this->actingAs($owner)
            ->deleteJson("/api/owner/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('products', ['id' => $productId]);
    }

    public function test_owner_minuman_can_crud_drink_menu_without_admin_approval(): void
    {
        $owner = User::factory()->ownerMinuman()->create();
        $this->foodCategory();
        $drinkCat = $this->drinkCategory();

        $created = $this->actingAs($owner)
            ->postJson('/api/owner/products', [
                'category_id' => $drinkCat->id,
                'name' => 'Es Kopi Susu Aren',
                'price' => 18000,
                'stock' => 40,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', 1);

        $productId = $created->json('data.id');

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'category_id' => $drinkCat->id,
            'name' => 'Es Kopi Susu Aren',
            'is_active' => 1,
        ]);

        $this->actingAs($owner)
            ->postJson('/api/owner/products', [
                'id' => $productId,
                'category_id' => $drinkCat->id,
                'name' => 'Es Kopi Susu Aren Large',
                'price' => 22000,
                'stock' => 35,
            ])
            ->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Es Kopi Susu Aren Large',
            'price' => 22000,
        ]);

        $this->actingAs($owner)
            ->deleteJson("/api/owner/products/{$productId}")
            ->assertOk();

        $this->assertDatabaseMissing('products', ['id' => $productId]);
    }

    public function test_owners_are_strictly_isolated_from_each_others_menus(): void
    {
        $foodCat = $this->foodCategory();
        $drinkCat = $this->drinkCategory();

        $food = Product::factory()->create(['category_id' => $foodCat->id, 'name' => 'Mie Goreng']);
        $drink = Product::factory()->create(['category_id' => $drinkCat->id, 'name' => 'Matcha Latte']);

        $ownerMakanan = User::factory()->ownerMakanan()->create();
        $ownerMinuman = User::factory()->ownerMinuman()->create();

        // Owner Minuman cannot create/update/toggle/delete/addstock food
        $this->actingAs($ownerMinuman)->postJson('/api/owner/products', [
            'category_id' => $foodCat->id,
            'name' => 'Sate Ayam',
            'price' => 20000,
            'stock' => 10,
        ])->assertForbidden();

        $this->actingAs($ownerMinuman)->postJson('/api/owner/products', [
            'id' => $food->id,
            'category_id' => $drinkCat->id,
            'name' => 'Hijacked',
            'price' => 1000,
            'stock' => 1,
        ])->assertNotFound();

        $this->actingAs($ownerMinuman)->postJson('/api/owner/products/toggle', [
            'id' => $food->id,
            'is_active' => 0,
        ])->assertNotFound();

        $this->actingAs($ownerMinuman)->deleteJson("/api/owner/products/{$food->id}")
            ->assertNotFound();

        $this->actingAs($ownerMinuman)->postJson("/api/owner/products/{$food->id}/addstock", [
            'qty' => 5,
        ])->assertNotFound();

        // Owner Makanan cannot reassign own product to drink category
        $this->actingAs($ownerMakanan)->postJson('/api/owner/products', [
            'id' => $food->id,
            'category_id' => $drinkCat->id,
            'name' => 'Mie Goreng Jadi Minum',
            'price' => 15000,
            'stock' => 5,
        ])->assertForbidden();

        // Owner Makanan cannot delete/modify drink
        $this->actingAs($ownerMakanan)->deleteJson("/api/owner/products/{$drink->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('products', ['id' => $food->id, 'category_id' => $foodCat->id, 'name' => 'Mie Goreng']);
        $this->assertDatabaseHas('products', ['id' => $drink->id, 'category_id' => $drinkCat->id, 'name' => 'Matcha Latte']);
    }

    public function test_kitchen_role_cannot_access_product_endpoints(): void
    {
        $kitchen = User::factory()->create(['role' => 'dapur']);
        $foodCat = $this->foodCategory();
        $product = Product::factory()->create(['category_id' => $foodCat->id]);

        $this->actingAs($kitchen)->getJson('/api/owner/products')->assertForbidden();
        $this->actingAs($kitchen)->getJson('/api/owner/products/stock')->assertForbidden();
        $this->actingAs($kitchen)->postJson('/api/owner/products', [
            'category_id' => $foodCat->id,
            'name' => 'Menu Ilegal',
            'price' => 10000,
            'stock' => 5,
        ])->assertForbidden();
        $this->actingAs($kitchen)->postJson('/api/owner/products/toggle', [
            'id' => $product->id,
            'is_active' => 0,
        ])->assertForbidden();
        $this->actingAs($kitchen)->deleteJson("/api/owner/products/{$product->id}")->assertForbidden();
    }

    public function test_owner_dashboards_expose_self_service_menu_crud_and_locked_category(): void
    {
        $foodCat = $this->foodCategory();
        $drinkCat = $this->drinkCategory();

        $foodHtml = $this->actingAs(User::factory()->ownerMakanan()->create())
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Tambah Menu Makanan')
            ->assertSee('Menu Makanan Saya')
            ->assertSee('Tanpa Approval Admin')
            ->assertSee('id="deleteProductModal"', false)
            ->assertSee('value="' . $foodCat->id . '"', false)
            ->assertSee('Menu Makanan')
            ->getContent();

        $this->assertStringNotContainsString('Pengelolaan menu kini mandiri', $foodHtml);

        $drinkHtml = $this->actingAs(User::factory()->ownerMinuman()->create())
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Tambah Menu Minuman')
            ->assertSee('Menu Minuman Saya')
            ->assertSee('Tanpa Approval Admin')
            ->assertSee('id="deleteProductModal"', false)
            ->assertSee('value="' . $drinkCat->id . '"', false)
            ->assertSee('Menu Minuman')
            ->getContent();

        $this->assertStringNotContainsString('Pengelolaan menu kini mandiri', $drinkHtml);
    }

    public function test_admin_is_not_positioned_as_primary_menu_creator(): void
    {
        $this->foodCategory();
        $this->drinkCategory();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertDontSee('Tambah Menu Makanan')
            ->assertDontSee('Tambah Menu Minuman');

        $this->actingAs($admin)
            ->get('/owner/products')
            ->assertOk()
            ->assertSee('Pengelolaan menu kini mandiri oleh masing-masing Owner')
            ->assertSee('Tambah Menu (Admin)');
    }
}
