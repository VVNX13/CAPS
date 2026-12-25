<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashShiftTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function createSale(
        string $invoice,
        float $totalAmount,
        string $paymentMethod = 'cash',
        string $paymentStatus = 'unpaid',
    ): Sale {
        $product = Product::factory()->create([
            'category_id' => Category::factory()->makanan()->create()->id,
            'price' => $totalAmount,
            'stock' => 20,
        ]);

        $sale = Sale::create([
            'invoice_number' => $invoice,
            'customer_name' => 'Pelanggan Uji',
            'customer_phone' => '081234567890',
            'service_type' => 'dine_in',
            'subtotal_amount' => $totalAmount,
            'discount_amount' => 0,
            'total_amount' => $totalAmount,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $totalAmount,
            'subtotal' => $totalAmount,
        ]);

        return $sale;
    }

    public function test_admin_can_open_shift_and_cannot_open_second_active_shift(): void
    {
        $admin = $this->createAdmin();

        $openRes = $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 200000])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.opening_amount', 200000);

        $shiftId = $openRes->json('data.id');

        $this->assertDatabaseHas('cash_shifts', [
            'id' => $shiftId,
            'user_id' => $admin->id,
            'opening_amount' => 200000,
            'total_cash_sales' => 0,
            'status' => 'open',
            'closed_at' => null,
        ]);

        $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 100000])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(1, CashShift::where('user_id', $admin->id)->where('status', 'open')->count());
    }

    public function test_negative_amounts_are_rejected(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => -50000])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 100000])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/owner/shift/close', ['closing_amount' => -1])
            ->assertStatus(422);
    }

    public function test_cash_payments_link_to_active_shift_using_total_amount_and_ignore_qris(): void
    {
        $admin = $this->createAdmin();

        $shiftId = $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 200000])
            ->assertCreated()
            ->json('data.id');

        $cashSale1 = $this->createSale('INV-SHIFT-C1', 56000, 'cash');
        $cashSale2 = $this->createSale('INV-SHIFT-C2', 44000, 'cash');
        $qrisSale = $this->createSale('INV-SHIFT-Q1', 75000, 'qris');

        // Pelanggan bayar 100.000 untuk tagihan 56.000 (kembalian 44.000).
        // Yang masuk laci adalah total_amount = 56.000, bukan cash_received = 100.000.
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $cashSale1->id,
                'payment_status' => 'paid',
                'cash_received' => 100000,
            ])
            ->assertOk();

        // Konfirmasi ganda tidak boleh menghitung dua kali atau mengubah cash_shift_id.
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $cashSale1->id,
                'payment_status' => 'paid',
            ])
            ->assertOk();

        // Pembayaran tunai kedua lewat kasir.
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $cashSale2->id,
                'payment_status' => 'paid',
                'cash_received' => 50000,
            ])
            ->assertOk();

        // Pembayaran QRIS tidak boleh masuk ke kas tunai shift.
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $qrisSale->id,
                'payment_status' => 'paid',
            ])
            ->assertOk();

        $cashSale1->refresh();
        $this->assertNotNull($cashSale1->paid_at);
        $this->assertSame($shiftId, $cashSale1->cash_shift_id);
        $this->assertEquals(100000, (float) $cashSale1->cash_received);
        $this->assertEquals(44000, (float) $cashSale1->cash_change);

        $qrisSale->refresh();
        $this->assertNotNull($qrisSale->paid_at);
        $this->assertNull($qrisSale->cash_shift_id);

        $this->actingAs($admin)
            ->getJson('/api/owner/shift/current')
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.active_shift.total_cash_sales', 100000)
            ->assertJsonPath('data.active_shift.cash_sales_count', 2)
            ->assertJsonPath('data.active_shift.expected_amount', 300000);
    }

    public function test_receivable_mark_paid_links_cash_sale_to_active_shift(): void
    {
        $admin = $this->createAdmin();

        $shiftId = $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 100000])
            ->assertCreated()
            ->json('data.id');

        $cashSale = $this->createSale('INV-SHIFT-REC1', 35000, 'cash');
        $qrisSale = $this->createSale('INV-SHIFT-RECQ', 25000, 'qris');

        $this->actingAs($admin)
            ->postJson("/api/owner/unpaid/{$cashSale->id}/paid")
            ->assertOk();

        $this->actingAs($admin)
            ->postJson("/api/owner/unpaid/{$qrisSale->id}/paid")
            ->assertOk();

        $cashSale->refresh();
        $qrisSale->refresh();
        $this->assertSame($shiftId, $cashSale->cash_shift_id);
        $this->assertNotNull($cashSale->paid_at);
        $this->assertNull($qrisSale->cash_shift_id);

        $this->actingAs($admin)
            ->getJson('/api/owner/shift/current')
            ->assertOk()
            ->assertJsonPath('data.active_shift.total_cash_sales', 35000)
            ->assertJsonPath('data.active_shift.expected_amount', 135000);
    }

    public function test_voided_cash_sale_is_excluded_from_shift_total(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 100000])
            ->assertCreated();

        $sale = $this->createSale('INV-SHIFT-VOID', 40000, 'cash');

        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $sale->id,
                'payment_status' => 'paid',
                'cash_received' => 50000,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson('/api/owner/order/cancel', [
                'sale_id' => $sale->id,
                'reason' => 'Pelanggan membatalkan',
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->getJson('/api/owner/shift/current')
            ->assertOk()
            ->assertJsonPath('data.active_shift.total_cash_sales', 0)
            ->assertJsonPath('data.active_shift.expected_amount', 100000);
    }

    public function test_closing_shift_calculates_expected_and_discrepancy_and_locks_shift(): void
    {
        $admin = $this->createAdmin();

        $shiftId = $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 250000])
            ->assertCreated()
            ->json('data.id');

        $sale = $this->createSale('INV-SHIFT-CLOSE', 50000, 'cash');
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $sale->id,
                'payment_status' => 'paid',
                'cash_received' => 100000,
            ])
            ->assertOk();

        // Uang seharusnya = 250.000 + 50.000 = 300.000. Fisik = 295.000 -> selisih = -5.000.
        $this->actingAs($admin)
            ->postJson('/api/owner/shift/close', [
                'shift_id' => $shiftId,
                'closing_amount' => 295000,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.opening_amount', 250000)
            ->assertJsonPath('data.total_cash_sales', 50000)
            ->assertJsonPath('data.expected_amount', 300000)
            ->assertJsonPath('data.closing_amount', 295000)
            ->assertJsonPath('data.discrepancy', -5000);

        $shift = CashShift::findOrFail($shiftId);
        $this->assertSame('closed', $shift->status);
        $this->assertNotNull($shift->closed_at);

        // Shift yang sudah ditutup tidak boleh diubah lagi lewat tutup shift biasa.
        $this->actingAs($admin)
            ->postJson('/api/owner/shift/close', [
                'shift_id' => $shiftId,
                'closing_amount' => 300000,
            ])
            ->assertStatus(422);

        // Transaksi pada shift tertutup tidak boleh dikembalikan ke belum bayar.
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $sale->id,
                'payment_status' => 'unpaid',
            ])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->getJson('/api/owner/shift/history')
            ->assertOk()
            ->assertJsonPath('data.shifts.0.id', $shiftId)
            ->assertJsonPath('data.shifts.0.discrepancy', -5000);
    }

    public function test_owner_roles_and_kitchen_cannot_access_shift_pages_or_endpoints(): void
    {
        $owners = [
            User::factory()->ownerMakanan()->create(),
            User::factory()->ownerMinuman()->create(),
        ];

        foreach ($owners as $user) {
            $this->actingAs($user)->get('/owner/shift')->assertForbidden();
            $this->actingAs($user)->getJson('/api/owner/shift/current')->assertForbidden();
            $this->actingAs($user)->getJson('/api/owner/shift/history')->assertForbidden();
            $this->actingAs($user)->postJson('/api/owner/shift/open', ['opening_amount' => 100000])->assertForbidden();
            $this->actingAs($user)->postJson('/api/owner/shift/close', ['closing_amount' => 100000])->assertForbidden();
        }

        // Akun dapur diarahkan kembali ke KDS oleh middleware not-kitchen, dan API tetap 403.
        $kitchen = User::factory()->create(['role' => 'dapur']);
        $this->actingAs($kitchen)->get('/owner/shift')->assertRedirect(route('dapur.dashboard'));
        $this->actingAs($kitchen)->getJson('/api/owner/shift/current')->assertForbidden();
        $this->actingAs($kitchen)->getJson('/api/owner/shift/history')->assertForbidden();
        $this->actingAs($kitchen)->postJson('/api/owner/shift/open', ['opening_amount' => 100000])->assertForbidden();
        $this->actingAs($kitchen)->postJson('/api/owner/shift/close', ['closing_amount' => 100000])->assertForbidden();
    }

    public function test_dashboard_and_navbar_show_shift_ui_only_to_admin(): void
    {
        $admin = $this->createAdmin();
        $foodOwner = User::factory()->ownerMakanan()->create();
        $drinkOwner = User::factory()->ownerMinuman()->create();

        $this->actingAs($admin)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('Rekap Kas Shift')
            ->assertSee('/owner/shift', false)
            ->assertSee('assets/js/cash-shift.js', false);

        $this->actingAs($admin)
            ->get('/owner/shift')
            ->assertOk()
            ->assertSee('Riwayat Shift Kasir')
            ->assertSee('assets/js/cash-shift.js', false);

        foreach ([$foodOwner, $drinkOwner] as $owner) {
            $html = $this->actingAs($owner)->get('/owner/dashboard')->assertOk()->getContent();
            $this->assertStringNotContainsString('id="cashShiftCard"', $html);
            $this->assertStringNotContainsString('/owner/shift', $html);
            $this->assertStringNotContainsString('assets/js/cash-shift.js', $html);
        }
    }

    public function test_cash_payment_requires_active_shift_while_qris_is_allowed(): void
    {
        $admin = $this->createAdmin();
        $cashSale1 = $this->createSale('INV-NOSHIFT-C1', 30000, 'cash');
        $cashSale2 = $this->createSale('INV-NOSHIFT-C2', 25000, 'cash');
        $qrisSale1 = $this->createSale('INV-NOSHIFT-Q1', 40000, 'qris');
        $qrisSale2 = $this->createSale('INV-NOSHIFT-Q2', 15000, 'qris');

        // Dashboard: tunai tanpa shift -> 422, status tetap unpaid.
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $cashSale1->id,
                'payment_status' => 'paid',
                'cash_received' => 50000,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame('unpaid', $cashSale1->fresh()->payment_status);

        // Tagihan belum bayar: tunai tanpa shift -> 422, status tetap unpaid.
        $this->actingAs($admin)
            ->postJson("/api/owner/unpaid/{$cashSale2->id}/paid")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame('unpaid', $cashSale2->fresh()->payment_status);

        // QRIS tetap boleh diproses tanpa shift di kedua jalur.
        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $qrisSale1->id,
                'payment_status' => 'paid',
            ])
            ->assertOk();
        $this->assertSame('paid', $qrisSale1->fresh()->payment_status);
        $this->assertNull($qrisSale1->fresh()->cash_shift_id);

        $this->actingAs($admin)
            ->postJson("/api/owner/unpaid/{$qrisSale2->id}/paid")
            ->assertOk();
        $this->assertSame('paid', $qrisSale2->fresh()->payment_status);
        $this->assertNull($qrisSale2->fresh()->cash_shift_id);

        // Setelah buka shift, pembayaran tunai berhasil dan tidak terhitung ganda.
        $shiftId = $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 100000])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $cashSale1->id,
                'payment_status' => 'paid',
                'cash_received' => 30000,
            ])
            ->assertOk();
        $this->actingAs($admin)
            ->postJson("/api/owner/unpaid/{$cashSale1->id}/paid")
            ->assertOk();
        $this->actingAs($admin)
            ->postJson("/api/owner/unpaid/{$cashSale2->id}/paid")
            ->assertOk();

        $this->assertSame($shiftId, $cashSale1->fresh()->cash_shift_id);
        $this->assertSame($shiftId, $cashSale2->fresh()->cash_shift_id);

        $this->actingAs($admin)
            ->getJson('/api/owner/shift/current')
            ->assertOk()
            ->assertJsonPath('data.active_shift.total_cash_sales', 55000)
            ->assertJsonPath('data.active_shift.cash_sales_count', 2);
    }

    public function test_closed_shift_cash_sale_cannot_be_voided_or_moved_to_new_shift(): void
    {
        $admin = $this->createAdmin();

        $firstShiftId = $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 100000])
            ->assertCreated()
            ->json('data.id');

        $sale = $this->createSale('INV-CLOSED-VOID', 45000, 'cash');
        $product = Product::findOrFail(SaleItem::where('sale_id', $sale->id)->value('product_id'));
        $stockBefore = $product->stock;

        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $sale->id,
                'payment_status' => 'paid',
                'cash_received' => 50000,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson('/api/owner/shift/close', [
                'shift_id' => $firstShiftId,
                'closing_amount' => 145000,
            ])
            ->assertOk()
            ->assertJsonPath('data.discrepancy', 0);

        // Pembatalan transaksi tunai dari shift tertutup harus ditolak.
        $this->actingAs($admin)
            ->postJson('/api/owner/order/cancel', [
                'sale_id' => $sale->id,
                'reason' => 'Coba batalkan shift tertutup',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertNotSame('canceled', $sale->fresh()->order_status);
        $this->assertSame($stockBefore, $product->fresh()->stock);

        $closedShift = CashShift::findOrFail($firstShiftId);
        $this->assertEquals(45000, (float) $closedShift->total_cash_sales);
        $this->assertEquals(145000, (float) $closedShift->expected_amount);
        $this->assertEquals(145000, (float) $closedShift->closing_amount);
        $this->assertEquals(0, (float) $closedShift->discrepancy);

        // Buka shift baru -> transaksi lama tetap idempotent di shift pertama & tidak berpindah.
        $secondShiftId = $this->actingAs($admin)
            ->postJson('/api/owner/shift/open', ['opening_amount' => 50000])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson('/api/owner/payment/status', [
                'sale_id' => $sale->id,
                'payment_status' => 'paid',
            ])
            ->assertOk();

        $this->assertSame($firstShiftId, $sale->fresh()->cash_shift_id);
        $this->actingAs($admin)
            ->getJson('/api/owner/shift/current')
            ->assertOk()
            ->assertJsonPath('data.active_shift.id', $secondShiftId)
            ->assertJsonPath('data.active_shift.total_cash_sales', 0);
    }

    public function test_shift_javascript_and_endpoints_enforce_csrf_token(): void
    {
        $js = (string) file_get_contents(public_path('assets/js/cash-shift.js'));
        $this->assertStringContainsString('meta[name="csrf-token"]', $js);
        $this->assertStringContainsString('X-CSRF-TOKEN', $js);
        $this->assertStringContainsString('postHeaders()', $js);

        $admin = $this->createAdmin();

        // Jalankan ValidateCsrfToken secara nyata seperti di produksi (tanpa bypass APP_ENV=testing).
        $middleware = new class(app(), app(\Illuminate\Contracts\Encryption\Encrypter::class)) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        };

        // Tanpa token CSRF -> TokenMismatchException (HTTP 419).
        $session = $this->app['session']->driver();
        $session->start();
        $token = $session->token();

        $requestWithoutToken = \Illuminate\Http\Request::create('/api/owner/shift/open', 'POST', ['opening_amount' => 100000]);
        $requestWithoutToken->setLaravelSession($session);

        $mismatch = false;
        try {
            $middleware->handle($requestWithoutToken, fn () => response('ok'));
        } catch (\Illuminate\Session\TokenMismatchException) {
            $mismatch = true;
        }
        $this->assertTrue($mismatch, 'Request POST buka shift tanpa CSRF token harus ditolak.');

        // Dengan header X-CSRF-TOKEN yang cocok -> diizinkan.
        $requestWithToken = \Illuminate\Http\Request::create('/api/owner/shift/open', 'POST', ['opening_amount' => 100000]);
        $requestWithToken->setLaravelSession($session);
        $requestWithToken->headers->set('X-CSRF-TOKEN', $token);

        $passed = $middleware->handle($requestWithToken, fn () => response('ok', 200));
        $this->assertSame(200, $passed->getStatusCode());

        // Verifikasi meta csrf-token tersedia pada halaman dashboard admin.
        $this->actingAs($admin)
            ->get('/owner/dashboard')
            ->assertOk()
            ->assertSee('name="csrf-token"', false)
            ->assertSee('id="cashShiftWarning"', false);
    }
}
