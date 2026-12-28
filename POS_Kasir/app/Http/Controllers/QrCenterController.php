<?php

namespace App\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\TableRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QrCenterController extends Controller
{
    /**
     * Printable QR stand generator: per-table self-order QR codes (/?meja=...).
     */
    public function index(): View
    {
        $menuUrl = rtrim(url('/'), '/');
        $tables = TableRegistry::all();

        return view('owner.qr-center', compact('menuUrl', 'tables'));
    }

    /**
     * Persist the official cafe table list to database so QR Center, checkout
     * dropdown, and backend checkout validation stay 100% in sync.
     */
    public function saveTables(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tables' => ['required', 'array', 'min:1', 'max:'.TableRegistry::MAX_TABLES],
            'tables.*' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9\- ]+$/'],
        ], [
            'tables.required' => 'Daftar meja tidak boleh kosong',
            'tables.min' => 'Minimal harus ada 1 meja aktif',
            'tables.max' => 'Maksimal '.TableRegistry::MAX_TABLES.' meja sekaligus',
            'tables.*.regex' => 'Nomor meja hanya boleh berisi huruf, angka, spasi, atau tanda hubung (-)',
        ]);

        $saved = TableRegistry::save($data['tables']);

        return ApiResponse::success([
            'tables' => $saved,
        ], 'Daftar meja berhasil disimpan & otomatis tersinkron ke halaman Checkout!');
    }
}
