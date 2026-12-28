<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerDashboardController extends Controller
{
    /**
     * Real-time kitchen queue for the signed-in owner.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $ownerTypes = $user->ownerTypes();

        return view('owner.dashboard', [
            'user' => $user,
            'isAdmin' => $user->isAdmin(),
            'ownerType' => $user->ownerType,
            'ownerTypes' => implode(',', $ownerTypes),
            'scopeLabel' => $user->isAdmin() ? 'Kasir' : $user->scopeLabel(),
            'dashboardTitle' => $user->isAdmin() ? 'Dashboard Kasir' : ('Dashboard ' . $user->scopeLabel()),
            'scopeBadge' => $user->scopeBadge(),
            'startWorkingLabel' => $user->startWorkingLabel(),
            'categories' => $user->isAdmin()
                ? collect()
                : Category::whereIn('owner_type', $ownerTypes)->orderBy('id')->get(),
        ]);
    }

    /**
     * Current order items plus KPI counters for the dashboard.
     */
    public function getActiveOrders(Request $request): JsonResponse
    {
        $ownerTypes = $request->user()->ownerTypes();
        $today = now()->toDateString();

        $rawDate = trim((string) $request->query('date', 'today'));
        $isAllDates = ($rawDate === 'all');
        $targetDate = $today;
        if (! $isAllDates && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            $targetDate = $rawDate;
        }

        $ordersQuery = DB::table('sale_items as si')
            ->join('products as p', 'si.product_id', '=', 'p.id')
            ->join('categories as c', 'p.category_id', '=', 'c.id')
            ->join('sales as s', 'si.sale_id', '=', 's.id')
            ->whereIn('c.owner_type', $ownerTypes)
            ->where('s.order_status', '!=', 'canceled');

        if (! $isAllDates) {
            $ordersQuery->whereDate('si.created_at', $targetDate);
        }

        $orders = $ordersQuery
            ->orderByRaw("CASE si.item_status
                WHEN 'pending' THEN 1
                WHEN 'cooking' THEN 2
                WHEN 'done' THEN 3
                ELSE 4 END")
            ->orderByDesc('si.id')
            ->limit($isAllDates ? 150 : 100)
            ->get([
                'si.id as item_id',
                'si.sale_id',
                'si.quantity',
                'si.unit_price',
                'si.subtotal',
                'si.item_status',
                'si.notes as item_notes',
                'si.created_at',
                'p.name as product_name',
                'p.image as product_image',
                'c.name as category_name',
                'c.owner_type',
                's.invoice_number',
                's.customer_name',
                's.customer_phone',
                's.service_type',
                's.table_number',
                's.payment_method',
                's.payment_status',
                's.subtotal_amount',
                's.discount_amount',
                's.promo_code',
                's.discount_note',
                's.total_amount',
                's.notes',
            ]);

        $stats = DB::table('sale_items as si')
            ->join('products as p', 'si.product_id', '=', 'p.id')
            ->join('categories as c', 'p.category_id', '=', 'c.id')
            ->join('sales as s', 'si.sale_id', '=', 's.id')
            ->whereIn('c.owner_type', $ownerTypes)
            ->where('s.order_status', '!=', 'canceled')
            ->selectRaw("COUNT(CASE WHEN si.item_status = 'pending' AND DATE(si.created_at) = ? THEN 1 END) AS pending_count", [$today])
            ->selectRaw("COUNT(CASE WHEN si.item_status = 'cooking' AND DATE(si.created_at) = ? THEN 1 END) AS cooking_count", [$today])
            ->selectRaw("COUNT(CASE WHEN si.item_status = 'done' AND DATE(si.created_at) = ? THEN 1 END) AS done_today", [$today])
            // Omzet bersih: diskon transaksi dibagi rata ke itemnya sesuai porsi harga.
            ->selectRaw("COALESCE(SUM(CASE WHEN s.payment_status = 'paid' AND DATE(si.created_at) = ? THEN CASE WHEN COALESCE(s.subtotal_amount, 0) > 0 THEN si.subtotal * s.total_amount / s.subtotal_amount ELSE si.subtotal END ELSE 0 END), 0) AS revenue_today", [$today])
            ->first();

        $lastId = DB::table('sale_items as si')
            ->join('products as p', 'si.product_id', '=', 'p.id')
            ->join('categories as c', 'p.category_id', '=', 'c.id')
            ->whereIn('c.owner_type', $ownerTypes)
            ->max('si.id');

        return ApiResponse::success([
            'orders' => $orders,
            'stats' => $stats,
            'last_id' => (int) $lastId,
            'date_filter' => $isAllDates ? 'all' : $targetDate,
            'today' => $today,
        ]);
    }

    /**
     * Move a single order item through pending -> cooking -> done.
     */
    public function updateItemStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'status' => ['required', 'in:pending,cooking,done'],
        ]);

        $canceled = DB::table('sale_items as si')
            ->join('sales as s', 'si.sale_id', '=', 's.id')
            ->where('si.id', $data['item_id'])
            ->where('s.order_status', 'canceled')
            ->exists();

        if ($canceled) {
            return ApiResponse::error('Pesanan ini sudah dibatalkan', 422);
        }

        DB::table('sale_items')->where('id', $data['item_id'])->update(['item_status' => $data['status']]);

        return ApiResponse::success(null, "Status pesanan berhasil diubah ke {$data['status']}");
    }

    /**
     * Manually confirm cash / QRIS payment collected at the counter.
     *
     * The sale must contain at least one item in the caller's categories.
     * Without this check any logged-in account could settle any transaction,
     * including one it cannot even see on the dashboard.
     */
    public function updatePaymentStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sale_id' => ['required', 'integer'],
            'payment_status' => ['required', 'in:paid,unpaid'],
            'cash_received' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ]);

        $saleId = (int) $data['sale_id'];
        $user = $request->user();

        $visible = DB::table('sale_items as si')
            ->join('products as p', 'si.product_id', '=', 'p.id')
            ->join('categories as c', 'p.category_id', '=', 'c.id')
            ->where('si.sale_id', $saleId)
            ->whereIn('c.owner_type', $user->ownerTypes())
            ->exists();

        if (! $visible) {
            return ApiResponse::error('Transaksi tidak ditemukan dalam cakupan Anda', 404);
        }

        $result = DB::transaction(function () use ($saleId, $data, $user): array {
            // Kunci shift aktif lebih dulu (urutan lock konsisten dengan ShiftController::close).
            $activeShift = null;
            if ($user->isAdmin()) {
                $activeShift = CashShift::where('user_id', $user->id)
                    ->where('status', 'open')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();
            }

            $sale = DB::table('sales')
                ->where('id', $saleId)
                ->lockForUpdate()
                ->first([
                    'payment_method',
                    'payment_status',
                    'total_amount',
                    'order_status',
                    'paid_at',
                    'cash_shift_id',
                    'cash_received',
                    'cash_change',
                ]);

            if (! $sale) {
                return ['error' => 'Transaksi tidak ditemukan', 'status' => 404];
            }

            if ($sale->order_status === 'canceled') {
                return ['error' => 'Pesanan ini sudah dibatalkan, pembayaran tidak bisa diubah', 'status' => 422];
            }

            $previousShiftId = $sale->cash_shift_id ? (int) $sale->cash_shift_id : null;
            $previousShift = null;
            if ($previousShiftId !== null) {
                $previousShift = ($activeShift && (int) $activeShift->id === $previousShiftId)
                    ? $activeShift
                    : CashShift::where('id', $previousShiftId)->lockForUpdate()->first();
            }

            if ($previousShift && $previousShift->isClosed()) {
                if ($data['payment_status'] === 'unpaid') {
                    return [
                        'error' => 'Transaksi ini sudah masuk ke rekap shift yang ditutup dan tidak bisa dikembalikan ke belum bayar.',
                        'status' => 422,
                    ];
                }

                // Transaksi pada shift tertutup tidak boleh diubah/dipindahkan; konfirmasi ulang tetap idempotent.
                if ($sale->payment_status === 'paid') {
                    return ['ok' => true];
                }

                return [
                    'error' => 'Transaksi ini terkait dengan shift yang sudah ditutup dan tidak bisa diubah melalui konfirmasi biasa.',
                    'status' => 422,
                ];
            }

            $update = [
                'payment_status' => $data['payment_status'],
                'cash_received' => null,
                'cash_change' => null,
                'paid_at' => null,
                'cash_shift_id' => null,
                'updated_at' => now(),
            ];

            if ($data['payment_status'] === 'paid') {
                $update['paid_at'] = $sale->paid_at ?: now();

                if ($sale->payment_method === 'cash') {
                    // Jangan memindahkan transaksi yang sudah tercatat di shift sebelumnya.
                    $targetShiftId = $previousShiftId ?? $activeShift?->id;

                    // Pembayaran tunai baru wajib masuk ke shift aktif.
                    if ($targetShiftId === null && $sale->payment_status !== 'paid') {
                        return [
                            'error' => 'Shift kasir belum dibuka. Buka shift terlebih dahulu sebelum menerima pembayaran tunai.',
                            'status' => 422,
                        ];
                    }

                    $update['cash_shift_id'] = $targetShiftId;

                    // Kembalian dihitung ulang di server supaya angka di struk tidak bisa dimanipulasi.
                    if (isset($data['cash_received'])) {
                        $received = round((float) $data['cash_received'], 2);
                        $total = (float) $sale->total_amount;

                        if ($received < $total) {
                            return ['error' => 'Uang yang diterima kurang dari total tagihan', 'status' => 422];
                        }

                        $update['cash_received'] = $received;
                        $update['cash_change'] = round($received - $total, 2);
                    } elseif ($sale->payment_status === 'paid') {
                        // Idempotent: konfirmasi ulang tanpa cash_received tidak menghapus data lama.
                        $update['cash_received'] = $sale->cash_received;
                        $update['cash_change'] = $sale->cash_change;
                    }
                }
            }

            DB::table('sales')->where('id', $saleId)->update($update);

            $affectedShiftIds = collect([$previousShiftId, $update['cash_shift_id']])
                ->filter()
                ->unique();

            foreach ($affectedShiftIds as $shiftId) {
                $shift = ($activeShift && (int) $activeShift->id === (int) $shiftId)
                    ? $activeShift
                    : (($previousShift && (int) $previousShift->id === (int) $shiftId)
                        ? $previousShift
                        : CashShift::where('id', $shiftId)->first());

                if ($shift && $shift->isOpen()) {
                    $shift->syncCashSales();
                }
            }

            return ['ok' => true];
        });

        if (isset($result['error'])) {
            return ApiResponse::error($result['error'], $result['status']);
        }

        return ApiResponse::success(
            null,
            "Status pembayaran transaksi #{$saleId} telah diupdate ke {$data['payment_status']}"
        );
    }

    /**
     * Batalkan seluruh pesanan (void order) dan kembalikan stok menunya.
     *
     * Pembatalan berlaku untuk satu transaksi utuh, sama seperti pembayaran,
     * karena satu invoice tidak bisa dibatalkan sebagian. Semuanya berjalan
     * dalam satu transaksi DB dengan row lock supaya klik ganda atau dua kasir
     * yang membatalkan bersamaan tidak mengembalikan stok dua kali.
     */
    public function cancelOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sale_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi',
            'reason.min' => 'Alasan pembatalan minimal 3 karakter',
        ]);

        $saleId = (int) $data['sale_id'];

        $visible = DB::table('sale_items as si')
            ->join('products as p', 'si.product_id', '=', 'p.id')
            ->join('categories as c', 'p.category_id', '=', 'c.id')
            ->where('si.sale_id', $saleId)
            ->whereIn('c.owner_type', $request->user()->ownerTypes())
            ->exists();

        if (! $visible) {
            return ApiResponse::error('Transaksi tidak ditemukan dalam cakupan Anda', 404);
        }

        $result = DB::transaction(function () use ($saleId, $data, $request) {
            // Kunci shift terlebih dahulu jika sale sudah terikat (urutan lock konsisten: cash_shifts -> sales).
            $peekShiftId = DB::table('sales')->where('id', $saleId)->value('cash_shift_id');
            $lockedShift = null;
            if ($peekShiftId !== null) {
                $lockedShift = CashShift::where('id', $peekShiftId)->lockForUpdate()->first();
            }

            $sale = DB::table('sales')->where('id', $saleId)->lockForUpdate()->first();

            if (! $sale) {
                return ['error' => 'Transaksi tidak ditemukan', 'status' => 404];
            }

            if ($sale->order_status === 'canceled') {
                return ['error' => 'Pesanan ini sudah dibatalkan sebelumnya', 'status' => 422];
            }

            if ($sale->payment_method === 'qris' && $sale->payment_status === 'paid') {
                return [
                    'error' => 'Pesanan QRIS yang sudah LUNAS tidak dapat dibatalkan karena dana sudah masuk melalui sistem QRIS.',
                    'status' => 422,
                ];
            }

            $shiftId = $sale->cash_shift_id ? (int) $sale->cash_shift_id : null;
            $shift = ($lockedShift && (int) $lockedShift->id === $shiftId)
                ? $lockedShift
                : ($shiftId !== null ? CashShift::where('id', $shiftId)->lockForUpdate()->first() : null);

            if ($sale->payment_method === 'cash' && $sale->payment_status === 'paid' && $shift && $shift->isClosed()) {
                return [
                    'error' => 'Transaksi tunai ini sudah masuk ke rekap shift yang telah ditutup dan tidak dapat dibatalkan melalui proses biasa. Gunakan prosedur pengembalian uang (refund) yang tercatat secara terpisah.',
                    'status' => 422,
                ];
            }

            $items = DB::table('sale_items')
                ->where('sale_id', $saleId)
                ->selectRaw('product_id, SUM(quantity) AS quantity')
                ->groupBy('product_id')
                ->get();

            // Kunci baris produk dulu (urut id) supaya penambahan stok tidak bentrok dengan checkout.
            $productIds = $items->pluck('product_id')->sort()->values();
            DB::table('products')->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get(['id']);

            foreach ($items as $item) {
                DB::table('products')->where('id', $item->product_id)->increment('stock', (int) $item->quantity);
            }

            // Kupon yang terpakai pesanan ini bisa dipakai lagi.
            if ($sale->promo_code) {
                DB::table('promo_codes')->where('code', $sale->promo_code)->where('used_count', '>', 0)->decrement('used_count');
            }

            DB::table('sales')->where('id', $saleId)->update([
                'order_status' => 'canceled',
                'canceled_at' => now(),
                'canceled_by' => $request->user()->id,
                'cancel_reason' => trim($data['reason']),
                'updated_at' => now(),
            ]);

            if ($shift && $shift->isOpen()) {
                $shift->syncCashSales();
            }

            return [
                'invoice_number' => $sale->invoice_number,
                'was_paid' => $sale->payment_status === 'paid',
                'restocked_items' => (int) $items->sum('quantity'),
            ];
        });

        if (isset($result['error'])) {
            return ApiResponse::error($result['error'], $result['status']);
        }

        $message = "Pesanan {$result['invoice_number']} dibatalkan, {$result['restocked_items']} porsi dikembalikan ke stok";

        if ($result['was_paid']) {
            $message .= '. Pesanan sudah lunas, jangan lupa kembalikan uang pelanggan';
        }

        return ApiResponse::success($result, $message);
    }
}
