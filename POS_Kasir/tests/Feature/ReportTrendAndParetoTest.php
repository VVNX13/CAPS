<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportTrendAndParetoTest extends TestCase
{
    use RefreshDatabase;

    private function createSaleWithTimestamp(
        string $invoice,
        float $subtotalAmount,
        float $totalAmount,
        string $timestamp,
        string $paymentStatus = 'paid',
        string $orderStatus = 'pending',
    ): Sale {
        $sale = Sale::create([
            'invoice_number' => $invoice,
            'customer_name' => 'Tester',
            'customer_phone' => '081234567890',
            'service_type' => 'dine_in',
            'subtotal_amount' => $subtotalAmount,
            'discount_amount' => max(0, $subtotalAmount - $totalAmount),
            'total_amount' => $totalAmount,
            'payment_method' => 'cash',
            'payment_status' => $paymentStatus,
            'order_status' => $orderStatus,
        ]);

        DB::table('sales')->where('id', $sale->id)->update([
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $sale;
    }

    private function addItemWithTimestamp(
        Sale $sale,
        Product $product,
        int $qty,
        float $unitPrice,
        string $timestamp,
    ): SaleItem {
        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => $qty * $unitPrice,
        ]);

        DB::table('sale_items')->where('id', $item->id)->update([
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $item;
    }

    public function test_discounted_multi_item_sale_equals_45000_without_duplication(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $foodCat = Category::factory()->makanan()->create();
        $drinkCat = Category::factory()->minuman()->create();

        $prodA = Product::factory()->create(['category_id' => $foodCat->id, 'name' => 'Produk A', 'price' => 20000]);
        $prodB = Product::factory()->create(['category_id' => $foodCat->id, 'name' => 'Produk B', 'price' => 5000]);
        $prodC = Product::factory()->create(['category_id' => $drinkCat->id, 'name' => 'Produk C', 'price' => 25000]);

        $ts = '2026-12-10 23:45:00';
        $sale = $this->createSaleWithTimestamp('INV-DISC-1', 50000, 45000, $ts);
        $this->addItemWithTimestamp($sale, $prodA, 1, 20000, $ts); // net: 18.000 (40%)
        $this->addItemWithTimestamp($sale, $prodB, 1, 5000, $ts);  // net: 4.500 (10%)
        $this->addItemWithTimestamp($sale, $prodC, 1, 25000, $ts); // net: 22.500 (50%)

        // Admin: gabungan = 45.000 (bukan 135.000 maupun 50.000)
        $report = $this->actingAs($admin)
            ->getJson('/api/owner/reports/data?start_date=2026-12-10&end_date=2026-12-10')
            ->assertOk();
        $this->assertEquals(45000, (float) $report->json('data.total_revenue'));

        $trend = $this->actingAs($admin)
            ->getJson('/api/owner/reports/trend?start_date=2026-12-10&end_date=2026-12-10&period=daily')
            ->assertOk()
            ->assertJsonPath('data.labels', ['2026-12-10']);

        $this->assertEquals(45000, (float) $trend->json('data.values.0'));
        $this->assertEquals(45000, (float) $trend->json('data.total_revenue'));

        $pareto = $this->actingAs($admin)
            ->getJson('/api/owner/reports/pareto?start_date=2026-12-10&end_date=2026-12-10')
            ->assertOk();

        $this->assertEquals(45000, (float) $pareto->json('data.total_revenue'));
        $topProducts = $pareto->json('data.top_products');
        // Urutan berdasarkan pendapatan bersih: C (22.500, 50%) -> A (18.000, 40%, kumulatif 90%) -> stop (>= 80%).
        $this->assertCount(2, $topProducts);
        $this->assertSame('Produk C', $topProducts[0]['product']);
        $this->assertEquals(22500, (float) $topProducts[0]['revenue']);
        $this->assertEquals(50.0, (float) $topProducts[0]['contribution_perc']);
        $this->assertEquals(50.0, (float) $topProducts[0]['cumulative_perc']);

        $this->assertSame('Produk A', $topProducts[1]['product']);
        $this->assertEquals(18000, (float) $topProducts[1]['revenue']);
        $this->assertEquals(40.0, (float) $topProducts[1]['contribution_perc']);
        $this->assertEquals(90.0, (float) $topProducts[1]['cumulative_perc']);

        // Owner Makanan: hanya A (18.000) + B (4.500) = 22.500
        $foodOwner = User::factory()->ownerMakanan()->create();
        $foodTrend = $this->actingAs($foodOwner)
            ->getJson('/api/owner/reports/trend?start_date=2026-12-10&end_date=2026-12-10&period=daily')
            ->assertOk();
        $this->assertEquals(22500, (float) $foodTrend->json('data.values.0'));

        $foodPareto = $this->actingAs($foodOwner)
            ->getJson('/api/owner/reports/pareto?start_date=2026-12-10&end_date=2026-12-10')
            ->assertOk();
        $this->assertEquals(22500, (float) $foodPareto->json('data.total_revenue'));
        $this->assertSame(['Produk A'], array_column($foodPareto->json('data.top_products'), 'product'));

        // Owner Minuman: hanya C (22.500)
        $drinkOwner = User::factory()->ownerMinuman()->create();
        $drinkTrend = $this->actingAs($drinkOwner)
            ->getJson('/api/owner/reports/trend?start_date=2026-12-10&end_date=2026-12-10&period=daily')
            ->assertOk();
        $this->assertEquals(22500, (float) $drinkTrend->json('data.values.0'));

        $drinkPareto = $this->actingAs($drinkOwner)
            ->getJson('/api/owner/reports/pareto?start_date=2026-12-10&end_date=2026-12-10')
            ->assertOk();
        $this->assertEquals(22500, (float) $drinkPareto->json('data.total_revenue'));
        $this->assertSame(['Produk C'], array_column($drinkPareto->json('data.top_products'), 'product'));
    }

    public function test_date_range_is_inclusive_and_excludes_canceled_and_unpaid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $foodCat = Category::factory()->makanan()->create();
        $product = Product::factory()->create(['category_id' => $foodCat->id, 'name' => 'Mie Goreng', 'price' => 20000]);

        // Transaksi pada akhir hari tanggal akhir (23:59:59) HARUS ikut terhitung.
        $lateSale = $this->createSaleWithTimestamp('INV-LATE', 20000, 20000, '2026-12-15 23:59:59');
        $this->addItemWithTimestamp($lateSale, $product, 1, 20000, '2026-12-15 23:59:59');

        // Transaksi dibatalkan tidak boleh terhitung.
        $canceledSale = $this->createSaleWithTimestamp('INV-CANC', 20000, 20000, '2026-12-15 12:00:00', 'paid', 'canceled');
        $this->addItemWithTimestamp($canceledSale, $product, 1, 20000, '2026-12-15 12:00:00');

        // Transaksi belum dibayar tidak boleh terhitung.
        $unpaidSale = $this->createSaleWithTimestamp('INV-UNP', 20000, 20000, '2026-12-15 13:00:00', 'unpaid');
        $this->addItemWithTimestamp($unpaidSale, $product, 1, 20000, '2026-12-15 13:00:00');

        $trend = $this->actingAs($admin)
            ->getJson('/api/owner/reports/trend?start_date=2026-12-15&end_date=2026-12-15&period=daily')
            ->assertOk()
            ->assertJsonPath('data.labels', ['2026-12-15']);
        $this->assertEquals(20000, (float) $trend->json('data.values.0'));

        $pareto = $this->actingAs($admin)
            ->getJson('/api/owner/reports/pareto?start_date=2026-12-15&end_date=2026-12-15')
            ->assertOk();
        $this->assertEquals(20000, (float) $pareto->json('data.total_revenue'));
    }

    public function test_daily_and_weekly_grouping_work_correctly(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $foodCat = Category::factory()->makanan()->create();
        $product = Product::factory()->create(['category_id' => $foodCat->id, 'name' => 'Nasi Goreng', 'price' => 10000]);

        // 2026-12-07 (Senin, W50) dan 2026-12-08 (Selasa, W50)
        $s1 = $this->createSaleWithTimestamp('INV-W50-1', 10000, 10000, '2026-12-07 10:00:00');
        $this->addItemWithTimestamp($s1, $product, 1, 10000, '2026-12-07 10:00:00');

        $s2 = $this->createSaleWithTimestamp('INV-W50-2', 20000, 20000, '2026-12-08 15:00:00');
        $this->addItemWithTimestamp($s2, $product, 2, 10000, '2026-12-08 15:00:00');

        // 2026-12-14 (Senin, W51)
        $s3 = $this->createSaleWithTimestamp('INV-W51-1', 30000, 30000, '2026-12-14 11:00:00');
        $this->addItemWithTimestamp($s3, $product, 3, 10000, '2026-12-14 11:00:00');

        $daily = $this->actingAs($admin)
            ->getJson('/api/owner/reports/trend?start_date=2026-12-01&end_date=2026-12-31&period=daily')
            ->assertOk();
        $this->assertSame(['2026-12-07', '2026-12-08', '2026-12-14'], $daily->json('data.labels'));
        $this->assertEquals([10000, 20000, 30000], $daily->json('data.values'));

        $weekly = $this->actingAs($admin)
            ->getJson('/api/owner/reports/trend?start_date=2026-12-01&end_date=2026-12-31&period=weekly')
            ->assertOk();
        $this->assertSame(['2026-W50', '2026-W51'], $weekly->json('data.labels'));
        $this->assertEquals([30000, 30000], $weekly->json('data.values'));
    }

    public function test_low_selling_products_include_zero_sales_and_respect_owner_scope(): void
    {
        $foodCat = Category::factory()->makanan()->create();
        $drinkCat = Category::factory()->minuman()->create();

        $soldFood = Product::factory()->create(['category_id' => $foodCat->id, 'name' => 'Ayam Bakar', 'price' => 30000]);
        Product::factory()->create(['category_id' => $foodCat->id, 'name' => 'Sate Belum Laku', 'price' => 25000]);
        Product::factory()->create(['category_id' => $drinkCat->id, 'name' => 'Teh Belum Laku', 'price' => 10000]);

        $ts = '2026-12-12 14:00:00';
        $sale = $this->createSaleWithTimestamp('INV-LOW-1', 60000, 60000, $ts);
        $this->addItemWithTimestamp($sale, $soldFood, 2, 30000, $ts);

        $foodOwner = User::factory()->ownerMakanan()->create();
        $foodPareto = $this->actingAs($foodOwner)
            ->getJson('/api/owner/reports/pareto?start_date=2026-12-01&end_date=2026-12-31')
            ->assertOk();

        $foodLow = $foodPareto->json('data.low_products');
        $this->assertSame('Sate Belum Laku', $foodLow[0]['product']);
        $this->assertSame(0, $foodLow[0]['qty']);
        $this->assertEquals(0.0, (float) $foodLow[0]['revenue']);
        $this->assertNotContains('Teh Belum Laku', array_column($foodLow, 'product'));

        $admin = User::factory()->create(['role' => 'admin']);
        $adminPareto = $this->actingAs($admin)
            ->getJson('/api/owner/reports/pareto?start_date=2026-12-01&end_date=2026-12-31')
            ->assertOk();

        $adminLowNames = array_column($adminPareto->json('data.low_products'), 'product');
        $this->assertContains('Sate Belum Laku', $adminLowNames);
        $this->assertContains('Teh Belum Laku', $adminLowNames);
    }

    public function test_reports_page_keeps_all_required_ui_sections(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/owner/reports')
            ->assertOk()
            ->assertSee('id="startDate"', false)
            ->assertSee('id="endDate"', false)
            ->assertSee('id="salesTrendChart"', false)
            ->assertSee('id="trendPeriod"', false)
            ->assertSee('id="paretoTopBody"', false)
            ->assertSee('id="paretoLowBody"', false)
            ->assertSee('id="reportBody"', false)
            ->assertSee('exportExcel()', false)
            ->assertSee('exportPdf()', false);
    }
}
