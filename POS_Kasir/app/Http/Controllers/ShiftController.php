<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftController extends Controller
{
    /**
     * Halaman manajemen & riwayat Rekap Kas Shift (Admin/Kasir saja).
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('owner.shift', [
            'user' => $user,
            'scopeBadge' => $user->scopeBadge(),
        ]);
    }

    /**
     * Status shift aktif milik kasir saat ini beserta ringkasan shift terakhir ditutup.
     */
    public function current(Request $request): JsonResponse
    {
        $user = $request->user();

        $activeShift = CashShift::with('user:id,name,username')
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->latest('id')
            ->first();

        $activePayload = null;
        if ($activeShift) {
            $summary = $activeShift->cashSalesSummary();
            if (round((float) $activeShift->total_cash_sales, 2) !== $summary['total']) {
                $activeShift->update(['total_cash_sales' => $summary['total']]);
            }
            $activePayload = $this->formatShift($activeShift, $summary['count'], $summary['total']);
        }

        $latestClosed = CashShift::with('user:id,name,username')
            ->where('user_id', $user->id)
            ->where('status', 'closed')
            ->latest('closed_at')
            ->latest('id')
            ->first();

        $latestClosedPayload = $latestClosed
            ? $this->formatShift($latestClosed, $latestClosed->cashSalesSummary()['count'])
            : null;

        $status = $activePayload ? 'open' : ($latestClosedPayload ? 'closed' : 'none');

        return ApiResponse::success([
            'status' => $status,
            'active_shift' => $activePayload,
            'latest_closed_shift' => $latestClosedPayload,
        ]);
    }

    /**
     * Buka shift kasir baru dengan modal awal.
     */
    public function open(Request $request): JsonResponse
    {
        $data = $request->validate([
            'opening_amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ], [
            'opening_amount.required' => 'Modal awal kasir wajib diisi.',
            'opening_amount.numeric' => 'Modal awal harus berupa angka.',
            'opening_amount.min' => 'Modal awal tidak boleh bernilai negatif.',
            'opening_amount.max' => 'Modal awal melebihi batas maksimum.',
        ]);

        $user = $request->user();
        $openingAmount = round((float) $data['opening_amount'], 2);

        $shift = DB::transaction(function () use ($user, $openingAmount): ?CashShift {
            // Kunci baris user untuk mencegah dua request buka shift bersamaan.
            User::where('id', $user->id)->lockForUpdate()->first();

            $exists = CashShift::where('user_id', $user->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                return null;
            }

            return CashShift::create([
                'user_id' => $user->id,
                'opening_amount' => $openingAmount,
                'total_cash_sales' => 0,
                'status' => 'open',
            ]);
        });

        if ($shift === null) {
            return ApiResponse::error(
                'Shift masih berjalan. Tutup shift aktif terlebih dahulu sebelum membuka shift baru.',
                422
            );
        }

        $shift->load('user:id,name,username');

        return ApiResponse::success(
            $this->formatShift($shift, 0, 0.0),
            'Shift kasir berhasil dibuka.',
            201
        );
    }

    /**
     * Tutup shift aktif dengan mencatat nominal uang fisik aktual di laci kasir.
     */
    public function close(Request $request): JsonResponse
    {
        $data = $request->validate([
            'shift_id' => ['nullable', 'integer'],
            'closing_amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ], [
            'closing_amount.required' => 'Nominal uang fisik aktual wajib diisi.',
            'closing_amount.numeric' => 'Nominal uang fisik harus berupa angka.',
            'closing_amount.min' => 'Nominal uang fisik tidak boleh bernilai negatif.',
            'closing_amount.max' => 'Nominal uang fisik melebihi batas maksimum.',
        ]);

        $user = $request->user();
        $closingAmount = round((float) $data['closing_amount'], 2);
        $shiftId = isset($data['shift_id']) ? (int) $data['shift_id'] : null;

        $result = DB::transaction(function () use ($user, $shiftId, $closingAmount): array {
            if ($shiftId !== null) {
                $shift = CashShift::where('id', $shiftId)->lockForUpdate()->first();

                if (! $shift) {
                    return ['error' => 'Shift kasir tidak ditemukan.', 'status' => 404];
                }

                if ((int) $shift->user_id !== (int) $user->id) {
                    return ['error' => 'Anda tidak berhak menutup shift milik kasir lain.', 'status' => 403];
                }

                if ($shift->isClosed()) {
                    return ['error' => 'Shift ini sudah ditutup dan tidak dapat diubah kembali.', 'status' => 422];
                }
            } else {
                $shift = CashShift::where('user_id', $user->id)
                    ->where('status', 'open')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if (! $shift) {
                    return ['error' => 'Tidak ada shift aktif yang dapat ditutup.', 'status' => 422];
                }
            }

            $cashSummary = DB::table('sales')
                ->where('cash_shift_id', $shift->id)
                ->where('payment_method', 'cash')
                ->where('payment_status', 'paid')
                ->where('order_status', '!=', 'canceled')
                ->selectRaw('COALESCE(SUM(total_amount), 0) AS total, COUNT(*) AS count')
                ->first();

            $openingAmount = round((float) $shift->opening_amount, 2);
            $totalCashSales = round((float) ($cashSummary->total ?? 0), 2);
            $cashSalesCount = (int) ($cashSummary->count ?? 0);
            $expectedAmount = round($openingAmount + $totalCashSales, 2);
            $discrepancy = round($closingAmount - $expectedAmount, 2);

            $shift->update([
                'total_cash_sales' => $totalCashSales,
                'closing_amount' => $closingAmount,
                'expected_amount' => $expectedAmount,
                'discrepancy' => $discrepancy,
                'status' => 'closed',
                'closed_at' => now(),
            ]);

            return [
                'shift' => $shift->fresh('user:id,name,username'),
                'cash_sales_count' => $cashSalesCount,
            ];
        });

        if (isset($result['error'])) {
            return ApiResponse::error($result['error'], $result['status']);
        }

        return ApiResponse::success(
            $this->formatShift($result['shift'], $result['cash_sales_count']),
            'Shift kasir berhasil ditutup.'
        );
    }

    /**
     * Daftar riwayat rekap kas shift (terbaru di atas).
     */
    public function history(Request $request): JsonResponse
    {
        $shifts = CashShift::with('user:id,name,username')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $countsByShift = DB::table('sales')
            ->whereIn('cash_shift_id', $shifts->pluck('id'))
            ->where('payment_method', 'cash')
            ->where('payment_status', 'paid')
            ->where('order_status', '!=', 'canceled')
            ->selectRaw('cash_shift_id, COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS total')
            ->groupBy('cash_shift_id')
            ->get()
            ->keyBy('cash_shift_id');

        $rows = $shifts->map(function (CashShift $shift) use ($countsByShift) {
            $stat = $countsByShift->get($shift->id);
            $liveTotal = $shift->isOpen() ? round((float) ($stat->total ?? 0), 2) : null;

            return $this->formatShift($shift, (int) ($stat->cnt ?? 0), $liveTotal);
        })->values();

        return ApiResponse::success(['shifts' => $rows]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatShift(CashShift $shift, int $cashSalesCount, ?float $overrideCashSales = null): array
    {
        $openingAmount = round((float) $shift->opening_amount, 2);
        $totalCashSales = $overrideCashSales ?? round((float) $shift->total_cash_sales, 2);
        $expectedAmount = $shift->isClosed() && $shift->expected_amount !== null
            ? round((float) $shift->expected_amount, 2)
            : round($openingAmount + $totalCashSales, 2);

        $closingAmount = $shift->closing_amount !== null ? round((float) $shift->closing_amount, 2) : null;
        $discrepancy = $shift->discrepancy !== null ? round((float) $shift->discrepancy, 2) : null;

        return [
            'id' => $shift->id,
            'user_id' => $shift->user_id,
            'cashier_name' => $shift->user?->name ?? 'Kasir',
            'opening_amount' => $openingAmount,
            'total_cash_sales' => $totalCashSales,
            'cash_sales_count' => $cashSalesCount,
            'expected_amount' => $expectedAmount,
            'closing_amount' => $closingAmount,
            'discrepancy' => $discrepancy,
            'status' => $shift->status,
            'opened_at' => $shift->created_at?->toIso8601String(),
            'opened_at_label' => $shift->created_at?->format('d M Y, H:i'),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'closed_at_label' => $shift->closed_at?->format('d M Y, H:i'),
        ];
    }
}
