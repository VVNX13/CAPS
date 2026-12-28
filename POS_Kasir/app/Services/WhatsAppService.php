<?php

namespace App\Services;

use App\Models\Sale;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Outgoing WhatsApp notification sender for order tracking links.
 *
 * Works seamlessly on stateless/serverless hosts like Vercel (via HTTP gateway
 * such as Fonnte) as well as local/self-hosted HTTP endpoints. Failures are
 * logged and never interrupt checkout or kitchen workflows.
 */
class WhatsAppService
{
    public static function isConfigured(): bool
    {
        if (! config('whatsapp.enabled', false)) {
            return false;
        }

        $driver = strtolower((string) config('whatsapp.driver', 'fonnte'));

        if ($driver === 'log') {
            return true;
        }

        if ($driver === 'fonnte') {
            return trim((string) config('whatsapp.token', '')) !== '';
        }

        if ($driver === 'local') {
            return trim((string) config('whatsapp.endpoint', '')) !== '';
        }

        return false;
    }

    /**
     * Format an Indonesian number into 628xxx format expected by WA gateways.
     */
    public static function formatTarget(string $phone): ?string
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return null;
        }

        if (str_starts_with($normalized, '0')) {
            return '62'.substr($normalized, 1);
        }

        return $normalized;
    }

    /**
     * Build the public customer tracking URL for a sale.
     */
    public static function trackingUrl(Sale $sale): string
    {
        $overrideBase = trim((string) config('whatsapp.public_url', ''));

        if ($overrideBase !== '') {
            return rtrim($overrideBase, '/').'/receipt/'.urlencode($sale->invoice_number);
        }

        return route('receipt', $sale->invoice_number);
    }

    /**
     * Send initial order confirmation + live tracking link right after checkout.
     */
    public static function sendOrderPlaced(Sale $sale): bool
    {
        $serviceText = $sale->service_type === 'dine_in'
            ? ($sale->table_number ? "Makan di Tempat (Meja {$sale->table_number})" : 'Makan di Tempat')
            : 'Bungkus (Takeaway)';

        $payMethod = $sale->payment_method === 'qris' ? 'QRIS' : 'Tunai di Kasir';
        $payStatus = $sale->isPaid() ? 'LUNAS' : 'Menunggu Pembayaran';
        $trackingUrl = self::trackingUrl($sale);

        $message = implode("\n", [
            "Halo *{$sale->customer_name}*! 👋",
            'Pesanan Anda di *'.config('app.name').'* telah kami terima.',
            '',
            "🧾 No. Invoice: *{$sale->invoice_number}*",
            "🍽️ Layanan: {$serviceText}",
            '💰 Total: *'.rupiah((float) $sale->total_amount).'*',
            "💳 Pembayaran: {$payMethod} ({$payStatus})",
            '',
            '📍 Pantau status masak & struk digital Anda secara live di sini:',
            $trackingUrl,
            '',
            'Terima kasih telah memesan! 🌿',
        ]);

        return self::send($sale->customer_phone, $message, [
            'event' => 'order_placed',
            'invoice' => $sale->invoice_number,
        ]);
    }

    /**
     * Notify the customer when the kitchen finishes preparing their order.
     */
    public static function sendOrderReady(Sale $sale): bool
    {
        $location = $sale->service_type === 'dine_in' && $sale->table_number
            ? " (Meja {$sale->table_number})"
            : ($sale->service_type === 'takeaway' ? ' (Takeaway)' : '');

        $trackingUrl = self::trackingUrl($sale);

        $message = implode("\n", [
            "Halo *{$sale->customer_name}*! ✨",
            "Pesanan Anda *{$sale->invoice_number}*{$location} sudah *SELESAI DIMASAK* dan siap disajikan!",
            '',
            '🧾 Lihat detail struk digital:',
            $trackingUrl,
            '',
            'Selamat menikmati di *'.config('app.name').'*! 🌿',
        ]);

        return self::send($sale->customer_phone, $message, [
            'event' => 'order_ready',
            'invoice' => $sale->invoice_number,
        ]);
    }

    /**
     * Send a raw WhatsApp text message through the configured gateway driver.
     *
     * @param  array<string, mixed>  $context
     */
    public static function send(string $phone, string $message, array $context = []): bool
    {
        $target = self::formatTarget($phone);

        if ($target === null) {
            return false;
        }

        if (! self::isConfigured()) {
            Log::info('WhatsApp notification skipped (not configured)', array_merge($context, [
                'target' => $target,
            ]));

            return false;
        }

        $driver = strtolower((string) config('whatsapp.driver', 'fonnte'));

        if ($driver === 'log') {
            Log::info('WhatsApp [log driver] outgoing message', array_merge($context, [
                'sender' => config('whatsapp.sender_number'),
                'target' => $target,
                'message' => $message,
            ]));

            return true;
        }

        try {
            if ($driver === 'fonnte') {
                $token = trim((string) config('whatsapp.token', ''));
                $endpoint = trim((string) config('whatsapp.endpoint', 'https://api.fonnte.com/send'))
                    ?: 'https://api.fonnte.com/send';

                $response = Http::withHeaders([
                    'Authorization' => $token,
                ])
                    ->withOptions(self::httpOptions())
                    ->asForm()
                    ->timeout(6)
                    ->post($endpoint, [
                        'target' => $target,
                        'message' => $message,
                        'countryCode' => '62',
                    ]);

                $json = $response->json();
                $ok = $response->successful() && (is_array($json) ? (bool) ($json['status'] ?? true) : true);

                if (! $ok) {
                    Log::warning('WhatsApp Fonnte send failed', array_merge($context, [
                        'http_status' => $response->status(),
                        'body' => $response->body(),
                    ]));
                }

                return $ok;
            }

            if ($driver === 'local') {
                $endpoint = trim((string) config('whatsapp.endpoint', ''));
                $token = trim((string) config('whatsapp.token', ''));

                $req = Http::withOptions(self::httpOptions())
                    ->acceptJson()
                    ->asJson()
                    ->timeout(6);

                if ($token !== '') {
                    $req = $req->withHeaders(['Authorization' => 'Bearer '.$token]);
                }

                $response = $req->post($endpoint, [
                    'sender' => config('whatsapp.sender_number'),
                    'to' => $target,
                    'message' => $message,
                ]);

                if (! $response->successful()) {
                    Log::warning('WhatsApp local gateway send failed', array_merge($context, [
                        'http_status' => $response->status(),
                        'body' => $response->body(),
                    ]));
                }

                return $response->successful();
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsApp notification exception', array_merge($context, [
                'driver' => $driver,
                'message' => $e->getMessage(),
            ]));
        }

        return false;
    }

    /**
     * Resolve CA bundle safely on Windows/XAMPP as well as Linux/Vercel.
     *
     * @return array<string, mixed>
     */
    private static function httpOptions(): array
    {
        $curlCa = ini_get('curl.cainfo');
        if (is_string($curlCa) && $curlCa !== '' && is_file($curlCa)) {
            return ['verify' => true];
        }

        $opensslCa = ini_get('openssl.cafile');
        if (is_string($opensslCa) && $opensslCa !== '' && is_file($opensslCa)) {
            return ['verify' => true];
        }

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

        return ['verify' => true];
    }
}
