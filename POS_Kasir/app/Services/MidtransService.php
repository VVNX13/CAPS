<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MidtransService
{
    public const SANDBOX_BASE_URL = 'https://api.sandbox.midtrans.com/v2';

    public const PRODUCTION_BASE_URL = 'https://api.midtrans.com/v2';

    public const SIMULATOR_QRIS_URL = 'https://simulator.sandbox.midtrans.com/v2/qris/index';

    public const SETTING_SERVER_KEY = 'midtrans_server_key';

    public const SETTING_KEY_NAME = 'midtrans_key_name';

    public const SETTING_ENABLED = 'midtrans_enabled';

    public const SETTING_IS_PRODUCTION = 'midtrans_is_production';

    public static function getServerKey(): string
    {
        $fromDb = Setting::get(self::SETTING_SERVER_KEY);

        if ($fromDb !== null && trim($fromDb) !== '') {
            return trim($fromDb);
        }

        return trim((string) config('qris.midtrans.server_key', ''));
    }

    public static function setServerKey(string $serverKey): bool
    {
        Setting::put(self::SETTING_SERVER_KEY, trim($serverKey));

        return true;
    }

    public static function getKeyName(): string
    {
        $fromDb = Setting::get(self::SETTING_KEY_NAME);

        if ($fromDb !== null && trim($fromDb) !== '') {
            return trim($fromDb);
        }

        return trim((string) config('qris.midtrans.key_name', 'Capstone Kel 2'));
    }

    public static function setKeyName(string $name): bool
    {
        Setting::put(self::SETTING_KEY_NAME, trim($name));

        return true;
    }

    public static function isEnabled(): bool
    {
        $val = Setting::get(self::SETTING_ENABLED);

        if ($val === null) {
            return (bool) config('qris.midtrans.enabled', true);
        }

        return $val === '1' || $val === 'true';
    }

    public static function setEnabled(bool $enabled): bool
    {
        Setting::put(self::SETTING_ENABLED, $enabled ? '1' : '0');

        return true;
    }

    /**
     * Auto-detect Sandbox vs Production from the Server Key prefix.
     * Sandbox keys always start with "SB-".
     */
    public static function isProduction(): bool
    {
        $key = self::getServerKey();

        if ($key !== '' && str_starts_with($key, 'SB-')) {
            return false;
        }

        $val = Setting::get(self::SETTING_IS_PRODUCTION);

        if ($val !== null) {
            return $val === '1' || $val === 'true';
        }

        return (bool) config('qris.midtrans.is_production', false);
    }

    public static function setProduction(bool $isProduction): bool
    {
        Setting::put(self::SETTING_IS_PRODUCTION, $isProduction ? '1' : '0');

        return true;
    }

    /**
     * True when Midtrans QRIS is switched on and has a usable Server Key.
     */
    public static function isConfigured(): bool
    {
        return self::isEnabled() && self::getServerKey() !== '';
    }

    public static function baseUrl(): string
    {
        return self::isProduction() ? self::PRODUCTION_BASE_URL : self::SANDBOX_BASE_URL;
    }

    /**
     * Official Midtrans QR Code PNG image URL (also accepted directly by Midtrans QRIS Simulator).
     */
    public static function qrCodeUrl(string $transactionId): string
    {
        return self::baseUrl().'/qris/'.urlencode(trim($transactionId)).'/qr-code';
    }

    /**
     * Midtrans transaction_id is a standard UUID (e.g. 7cd3083a-3714-4750-ae5d-171a08d9314c).
     */
    public static function isMidtransTransactionId(?string $transactionId): bool
    {
        if (! $transactionId) {
            return false;
        }

        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim($transactionId));
    }

    /**
     * Create a dynamic QRIS transaction via Midtrans Core API (/v2/charge).
     *
     * @param  array<string, mixed>  $customerDetails
     * @return array<string, mixed>|null
     */
    public static function createQrisTransaction(
        string $orderId,
        float $amount,
        array $customerDetails = [],
        int $expiryMinutes = 15
    ): ?array {
        $serverKey = self::getServerKey();

        if ($serverKey === '') {
            return null;
        }

        $grossAmount = (int) round($amount);
        if ($grossAmount < 1) {
            return null;
        }

        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $grossAmount,
            ],
            'qris' => [
                'acquirer' => 'gopay',
            ],
            'custom_expiry' => [
                'expiry_duration' => max(1, $expiryMinutes),
                'unit' => 'minute',
            ],
        ];

        $cleanCustomer = array_filter([
            'first_name' => isset($customerDetails['first_name']) ? trim((string) $customerDetails['first_name']) : null,
            'phone' => isset($customerDetails['phone']) ? trim((string) $customerDetails['phone']) : null,
            'email' => isset($customerDetails['email']) ? trim((string) $customerDetails['email']) : null,
        ], static fn ($v) => $v !== null && $v !== '');

        if ($cleanCustomer !== []) {
            $payload['customer_details'] = $cleanCustomer;
        }

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->withOptions(self::httpOptions())
                ->acceptJson()
                ->asJson()
                ->timeout(12)
                ->post(self::baseUrl().'/charge', $payload);
        } catch (\Throwable $e) {
            Log::warning('Midtrans QRIS charge request failed', [
                'order_id' => $orderId,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        $result = $response->json();

        if (! is_array($result)) {
            Log::warning('Midtrans QRIS charge returned non-JSON response', [
                'order_id' => $orderId,
                'http_status' => $response->status(),
            ]);

            return null;
        }

        $statusCode = (string) ($result['status_code'] ?? '');
        if (! in_array($statusCode, ['200', '201'], true) || empty($result['transaction_id'])) {
            Log::warning('Midtrans QRIS charge rejected', [
                'order_id' => $orderId,
                'status_code' => $statusCode,
                'status_message' => $result['status_message'] ?? null,
            ]);

            return null;
        }

        $transactionId = (string) $result['transaction_id'];
        $qrCodeUrl = self::extractActionUrl($result, 'generate-qr-code') ?? self::qrCodeUrl($transactionId);
        $qrCodeUrlV2 = self::extractActionUrl($result, 'generate-qr-code-v2');

        return [
            'transaction_id' => $transactionId,
            'order_id' => (string) ($result['order_id'] ?? $orderId),
            'gross_amount' => (float) ($result['gross_amount'] ?? $grossAmount),
            'qr_string' => (string) ($result['qr_string'] ?? ''),
            'qr_code_url' => $qrCodeUrl,
            'qr_code_url_v2' => $qrCodeUrlV2,
            'transaction_status' => (string) ($result['transaction_status'] ?? 'pending'),
            'expiry_time' => $result['expiry_time'] ?? null,
            'merchant_id' => $result['merchant_id'] ?? null,
            'acquirer' => $result['acquirer'] ?? 'gopay',
            'is_sandbox' => ! self::isProduction(),
            'simulator_url' => self::SIMULATOR_QRIS_URL,
            'raw' => $result,
        ];
    }

    /**
     * Fetch the current transaction status from Midtrans (/v2/{order_id}/status).
     *
     * @return array<string, mixed>|null
     */
    public static function getTransactionStatus(string $orderIdOrTransactionId): ?array
    {
        $serverKey = self::getServerKey();

        if ($serverKey === '' || trim($orderIdOrTransactionId) === '') {
            return null;
        }

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->withOptions(self::httpOptions())
                ->acceptJson()
                ->timeout(8)
                ->get(self::baseUrl().'/'.urlencode(trim($orderIdOrTransactionId)).'/status');
        } catch (\Throwable $e) {
            Log::warning('Midtrans status check failed', [
                'id' => $orderIdOrTransactionId,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $result = $response->json();

        return is_array($result) ? $result : null;
    }

    /**
     * Decide whether a Midtrans (or legacy gateway) transaction payload means "paid".
     *
     * @param  array<string, mixed>|null  $transaction
     */
    public static function isPaid(?array $transaction): bool
    {
        if (empty($transaction)) {
            return false;
        }

        // Midtrans Core API status field
        if (isset($transaction['transaction_status'])) {
            $txStatus = strtolower((string) $transaction['transaction_status']);
            $fraudStatus = strtolower((string) ($transaction['fraud_status'] ?? 'accept'));

            if ($txStatus === 'settlement') {
                return true;
            }

            if ($txStatus === 'capture' && $fraudStatus !== 'deny' && $fraudStatus !== 'challenge') {
                return true;
            }

            return false;
        }

        // Legacy fallback fields (kept for compatibility with existing tests)
        if (! empty($transaction['paid_at'])) {
            return true;
        }

        $status = strtoupper((string) ($transaction['status'] ?? ''));

        return in_array($status, ['SUCCESS', 'PAID', 'SETTLED', 'SETTLEMENT'], true);
    }

    /**
     * True when Midtrans reports the QRIS transaction expired, was canceled, or was denied.
     *
     * @param  array<string, mixed>|null  $transaction
     */
    public static function isExpiredOrCanceled(?array $transaction): bool
    {
        if (empty($transaction)) {
            return false;
        }

        $txStatus = strtolower((string) ($transaction['transaction_status'] ?? ''));

        return in_array($txStatus, ['expire', 'cancel', 'deny', 'failure'], true);
    }

    /**
     * Verify Midtrans HTTP Notification signature_key:
     * SHA512(order_id + status_code + gross_amount + ServerKey).
     */
    public static function verifySignature(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey
    ): bool {
        $serverKey = self::getServerKey();

        if ($serverKey === '' || $signatureKey === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, strtolower(trim($signatureKey)));
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private static function extractActionUrl(array $result, string $actionName): ?string
    {
        $actions = $result['actions'] ?? [];
        if (! is_array($actions)) {
            return null;
        }

        foreach ($actions as $action) {
            if (is_array($action) && ($action['name'] ?? '') === $actionName && ! empty($action['url'])) {
                return (string) $action['url'];
            }
        }

        return null;
    }

    /**
     * Configure Guzzle SSL verification safely, including automatic CA bundle
     * resolution on Windows/XAMPP environments where php.ini lacks curl.cainfo.
     *
     * @return array<string, mixed>
     */
    private static function httpOptions(): array
    {
        $customCa = config('qris.midtrans.ca_bundle');
        if (is_string($customCa) && $customCa !== '' && is_file($customCa)) {
            return ['verify' => $customCa];
        }

        $curlCa = ini_get('curl.cainfo');
        if (is_string($curlCa) && $curlCa !== '' && is_file($curlCa)) {
            return ['verify' => true];
        }

        $opensslCa = ini_get('openssl.cafile');
        if (is_string($opensslCa) && $opensslCa !== '' && is_file($opensslCa)) {
            return ['verify' => true];
        }

        // Common CA bundle locations on Windows (XAMPP / Laragon / Git) & Linux
        $candidates = [
            storage_path('certs/cacert.pem'),
            'C:/xampp/apache/bin/curl-ca-bundle.crt',
            'C:/xampp/php/extras/ssl/cacert.pem',
            'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',
            'C:/Program Files/Git/usr/ssl/certs/ca-bundle.crt',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return ['verify' => $path];
            }
        }

        // Only relax in local sandbox if no CA file exists anywhere on disk
        if (! self::isProduction() && app()->environment('local')) {
            return ['verify' => false];
        }

        return ['verify' => true];
    }
}
