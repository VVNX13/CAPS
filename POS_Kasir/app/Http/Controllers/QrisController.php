<?php

namespace App\Http\Controllers;

use App\Services\MidtransService;
use App\Support\ApiResponse;
use App\Support\QrisHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class QrisController extends Controller
{
    public function view(): View
    {
        return view('owner.qris');
    }

    /**
     * Current Midtrans QRIS gateway settings stored in settings table / env.
     */
    public function getMidtransSettings(): JsonResponse
    {
        $serverKey = MidtransService::getServerKey();
        $masked = $serverKey !== ''
            ? substr($serverKey, 0, 14).'...'.substr($serverKey, -4)
            : '';

        return ApiResponse::success([
            'key_name' => MidtransService::getKeyName(),
            'server_key' => $serverKey,
            'server_key_masked' => $masked,
            'enabled' => MidtransService::isEnabled(),
            'is_production' => MidtransService::isProduction(),
            'is_sandbox' => ! MidtransService::isProduction(),
            'simulator_url' => MidtransService::SIMULATOR_QRIS_URL,
        ]);
    }

    /**
     * Persist Midtrans QRIS gateway settings.
     */
    public function saveMidtransSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key_name' => ['nullable', 'string', 'max:100'],
            'server_key' => ['nullable', 'string', 'max:255'],
            'enabled' => ['nullable', 'boolean'],
            'is_production' => ['nullable', 'boolean'],
        ]);

        if (array_key_exists('key_name', $data) && $data['key_name'] !== null) {
            MidtransService::setKeyName($data['key_name']);
        }

        if (! empty($data['server_key'])) {
            MidtransService::setServerKey($data['server_key']);
        }

        if (isset($data['enabled'])) {
            MidtransService::setEnabled((bool) $data['enabled']);
        }

        if (isset($data['is_production'])) {
            MidtransService::setProduction((bool) $data['is_production']);
        }

        return ApiResponse::success([
            'key_name' => MidtransService::getKeyName(),
            'enabled' => MidtransService::isEnabled(),
            'is_production' => MidtransService::isProduction(),
            'is_sandbox' => ! MidtransService::isProduction(),
        ], 'Pengaturan Midtrans QRIS berhasil disimpan!');
    }

    /**
     * Current static QRIS payload plus the parsed merchant details (local fallback).
     */
    public function getSettings(): JsonResponse
    {
        $payload = QrisHelper::getStaticPayload();

        return ApiResponse::success([
            'static_payload' => $payload,
            'details' => QrisHelper::parseQrisDetails($payload),
            'qr_image_url' => QrisHelper::getQrImageUrl($payload, 250),
        ]);
    }

    /**
     * Store the merchant's static QRIS string (local fallback).
     */
    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'static_payload' => ['required', 'string'],
        ], [
            'static_payload.required' => 'String QRIS Statis tidak boleh kosong',
        ]);

        $payload = trim($data['static_payload']);

        if (! str_starts_with($payload, '000201')) {
            return ApiResponse::error('Format QRIS tidak valid. String QRIS standar harus diawali dengan 000201');
        }

        QrisHelper::setStaticPayload($payload);

        return ApiResponse::success([
            'static_payload' => $payload,
            'details' => QrisHelper::parseQrisDetails($payload),
            'qr_image_url' => QrisHelper::getQrImageUrl($payload, 250),
        ], 'QRIS Statis berhasil disimpan & diaktifkan!');
    }

    /**
     * Generate a dynamic QRIS string for testing purposes.
     * Supports mode=midtrans (real Midtrans Sandbox Core API QRIS) and local static fallback.
     */
    public function testGenerate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:100'],
            'static_payload' => ['nullable', 'string'],
            'mode' => ['nullable', 'in:midtrans,local'],
        ]);

        $amount = (float) ($data['amount'] ?? 10000);
        $mode = $data['mode'] ?? 'local';

        if ($mode === 'midtrans') {
            if (! MidtransService::isConfigured()) {
                return ApiResponse::error('Midtrans QRIS belum aktif atau Server Key masih kosong.', 422);
            }

            $orderId = 'TEST-SIM-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
            $tx = MidtransService::createQrisTransaction($orderId, $amount, [
                'first_name' => 'Simulasi Admin',
            ]);

            if (! $tx) {
                return ApiResponse::error('Gagal membuat transaksi QRIS ke Midtrans Sandbox. Periksa Server Key dan koneksi internet.', 502);
            }

            return ApiResponse::success([
                'mode' => 'midtrans',
                'order_id' => $tx['order_id'],
                'transaction_id' => $tx['transaction_id'],
                'amount' => $tx['gross_amount'],
                'dynamic_payload' => $tx['qr_string'],
                'qr_image_url' => $tx['qr_code_url'],
                'qr_code_url' => $tx['qr_code_url'],
                'simulator_url' => $tx['simulator_url'],
                'transaction_status' => $tx['transaction_status'],
                'expiry_time' => $tx['expiry_time'],
                'is_sandbox' => $tx['is_sandbox'],
                'details' => QrisHelper::parseQrisDetails($tx['qr_string']),
            ], 'QRIS Midtrans berhasil dibuat! Silakan uji di Midtrans QRIS Simulator.');
        }

        $customPayload = trim($data['static_payload'] ?? '') ?: QrisHelper::getStaticPayload();
        $dynamic = QrisHelper::convertStaticToDynamic($customPayload, $amount);

        return ApiResponse::success([
            'mode' => 'local',
            'amount' => $amount,
            'dynamic_payload' => $dynamic,
            'crc16' => substr($dynamic, -4),
            'qr_image_url' => QrisHelper::getQrImageUrl($dynamic, 300),
            'details' => QrisHelper::parseQrisDetails($dynamic),
        ], 'Dynamic QRIS berhasil di-generate!');
    }

    /**
     * Check live Midtrans status for a simulated test order.
     */
    public function testStatus(string $orderId): JsonResponse
    {
        if (! MidtransService::isConfigured()) {
            return ApiResponse::error('Midtrans QRIS belum dikonfigurasi.', 422);
        }

        $tx = MidtransService::getTransactionStatus($orderId);

        if (! $tx) {
            return ApiResponse::error('Transaksi tidak ditemukan atau gagal terhubung ke Midtrans.', 404);
        }

        return ApiResponse::success([
            'order_id' => $tx['order_id'] ?? $orderId,
            'transaction_id' => $tx['transaction_id'] ?? null,
            'transaction_status' => $tx['transaction_status'] ?? 'unknown',
            'gross_amount' => $tx['gross_amount'] ?? null,
            'is_paid' => MidtransService::isPaid($tx),
            'settlement_time' => $tx['settlement_time'] ?? null,
        ]);
    }
}
