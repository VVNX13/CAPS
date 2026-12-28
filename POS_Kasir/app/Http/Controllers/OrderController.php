<?php

namespace App\Http\Controllers;

use App\Events\OrderPlaced;
use App\Exceptions\DiscountException;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Rules\IndonesianPhoneNumber;
use App\Services\DiscountService;
use App\Services\MidtransService;
use App\Services\WhatsAppService;
use App\Support\ApiResponse;
use App\Support\PhoneNumber;
use App\Support\QrisHelper;
use App\Support\TableRegistry;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class OrderController extends Controller
{
    /**
     * Create an order from the customer cart.
     */
    public function checkout(Request $request, DiscountService $discounts): JsonResponse
    {
        if ($request->has('table_number') && is_string($request->input('table_number'))) {
            $trimmedTable = TableRegistry::normalize($request->input('table_number'));
            $request->merge(['table_number' => $trimmedTable === '' ? null : $trimmedTable]);
        }

        $allowedTables = TableRegistry::all();

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'max:25', new IndonesianPhoneNumber],
            'customer_email' => ['nullable', 'email', 'max:100'],
            'service_type' => ['required', 'in:dine_in,takeaway'],
            'table_number' => ['nullable', 'string', Rule::in($allowedTables)],
            'payment_method' => ['required', 'in:qris,cash'],
            'notes' => ['nullable', 'string'],
            'promo_code' => ['nullable', 'string', 'max:30'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'customer_name.required' => 'Nama pelanggan wajib diisi',
            'customer_name.max' => 'Nama pelanggan maksimal 100 karakter',
            'customer_phone.required' => 'Nomor WhatsApp pelanggan wajib diisi',
            'customer_email.email' => 'Format email pelanggan tidak valid',
            'service_type.required' => 'Pilih jenis layanan (dine in / takeaway)',
            'service_type.in' => 'Jenis layanan tidak valid',
            'table_number.in' => 'Nomor meja tidak terdaftar di sistem. Pilih nomor meja yang tersedia.',
            'payment_method.required' => 'Pilih metode pembayaran',
            'payment_method.in' => 'Metode pembayaran tidak valid',
            'items.required' => 'Keranjang pesanan masih kosong',
            'items.min' => 'Keranjang pesanan masih kosong',
            'items.*.product_id.exists' => 'Salah satu menu yang dipilih sudah tidak tersedia',
            'items.*.quantity.min' => 'Jumlah pesanan minimal 1',
        ]);

        // Store one canonical spelling so the same person is always matched to
        // their own orders, no matter how they typed the number.
        $data['customer_phone'] = PhoneNumber::normalize($data['customer_phone']);

        // Nomor meja hanya berarti untuk makan di tempat; simpan dalam huruf besar agar mudah dicari.
        $tableNumber = strtoupper(trim((string) ($data['table_number'] ?? '')));
        $data['table_number'] = ($data['service_type'] === 'dine_in' && $tableNumber !== '') ? $tableNumber : null;

        $items = collect($data['items']);
        $productIds = $items->pluck('product_id')->unique()->values();

        try {
            $sale = DB::transaction(function () use ($data, $items, $productIds, $discounts): Sale {
                // Lock the touched products so concurrent checkouts cannot oversell stock.
                $products = Product::whereIn('id', $productIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $totalAmount = 0;
                $lines = [];

                foreach ($items as $item) {
                    $productId = (int) $item['product_id'];
                    $quantity = (int) $item['quantity'];

                    /** @var Product|null $product */
                    $product = $products->get($productId);

                    if (! $product) {
                        throw new RuntimeException("Produk dengan ID {$productId} tidak ditemukan");
                    }

                    if (! $product->is_active) {
                        throw new RuntimeException("Menu '{$product->name}' sedang tidak aktif");
                    }

                    if ($product->stock < $quantity) {
                        throw new RuntimeException("Stok untuk '{$product->name}' tidak mencukupi (Tersisa {$product->stock})");
                    }

                    $unitPrice = (float) $product->price;
                    $subtotal = $unitPrice * $quantity;
                    $totalAmount += $subtotal;

                    $product->decrement('stock', $quantity);

                    $lines[] = [
                        'product_id' => $productId,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                        'item_status' => 'pending',
                        'notes' => isset($item['notes']) && filled($item['notes']) ? Str::limit(trim((string) $item['notes']), 255) : null,
                    ];
                }

                // Kupon dihitung ulang di server dari harga asli, bukan dari angka yang dikirim browser.
                $subtotalAmount = $totalAmount;
                $discountAmount = 0.0;
                $promoCode = null;

                if (filled($data['promo_code'] ?? null)) {
                    [$promo, $discountAmount] = $discounts->claimPromo($data['promo_code'], $subtotalAmount);
                    $promoCode = $promo->code;
                    $totalAmount = $subtotalAmount - $discountAmount;
                }

                $invoiceNumber = 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(4));

                $qrisPayload = null;
                $qrisTransactionId = null;
                $qrisAmountTotal = $totalAmount;

                if ($data['payment_method'] === 'qris') {
                    if (MidtransService::isConfigured()) {
                        $midtransResponse = MidtransService::createQrisTransaction(
                            $invoiceNumber,
                            $totalAmount,
                            [
                                'first_name' => $data['customer_name'],
                                'phone' => $data['customer_phone'],
                                'email' => $data['customer_email'] ?? null,
                            ]
                        );

                        if ($midtransResponse && ! empty($midtransResponse['transaction_id'])) {
                            $qrisTransactionId = $midtransResponse['transaction_id'];
                            $qrisPayload = $midtransResponse['qr_string'] ?: null;
                            $qrisAmountTotal = (float) ($midtransResponse['gross_amount'] ?? $totalAmount);
                        }
                    }

                    if (empty($qrisPayload) && empty($qrisTransactionId)) {
                        $qrisPayload = QrisHelper::convertStaticToDynamic(null, $totalAmount);
                        $qrisAmountTotal = $totalAmount;
                    }
                }

                $sale = Sale::create([
                    'invoice_number' => $invoiceNumber,
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'customer_email' => $data['customer_email'] ?? null,
                    'service_type' => $data['service_type'],
                    'table_number' => $data['table_number'],
                    'subtotal_amount' => $subtotalAmount,
                    'discount_amount' => $discountAmount,
                    'promo_code' => $promoCode,
                    'discount_note' => $promoCode ? 'Kupon '.$promoCode : null,
                    'total_amount' => $totalAmount,
                    'qris_amount_total' => $qrisAmountTotal,
                    'payment_method' => $data['payment_method'],
                    'payment_status' => 'unpaid',
                    'qris_payload' => $qrisPayload,
                    'qris_transaction_id' => $qrisTransactionId,
                    'order_status' => 'pending',
                    'notes' => $data['notes'] ?? null,
                ]);

                $sale->items()->createMany($lines);

                return $sale;
            });
        } catch (DiscountException $e) {
            return ApiResponse::error($e->getMessage(), 422, ['promo_code' => [$e->getMessage()]]);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 500);
        }

        $totalAmount = (float) $sale->total_amount;

        OrderPlaced::dispatch(
            $sale,
            $sale->items()->with('product.category')->get()
                ->map(fn (SaleItem $item) => $item->product->category->owner_type)
                ->unique()
                ->values()
                ->all()
        );

        // Send WhatsApp order confirmation + live tracking link (no-op if disabled/unconfigured)
        WhatsAppService::sendOrderPlaced($sale);

        $qrisImageUrl = null;
        if ($sale->payment_method === 'qris') {
            if (MidtransService::isMidtransTransactionId($sale->qris_transaction_id)) {
                $qrisImageUrl = MidtransService::qrCodeUrl($sale->qris_transaction_id);
            } elseif ($sale->qris_payload) {
                $qrisImageUrl = QrisHelper::getQrImageUrl($sale->qris_payload, 300);
            }
        }

        return ApiResponse::success([
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'customer_name' => $sale->customer_name,
            'subtotal_amount' => (float) $sale->subtotal_amount,
            'discount_amount' => (float) $sale->discount_amount,
            'total_amount' => $totalAmount,
            'payment_method' => $sale->payment_method,
            'payment_status' => $sale->payment_status,
            'qris_payload' => $sale->qris_payload,
            'qris_transaction_id' => $sale->qris_transaction_id,
            'qris_image_url' => $qrisImageUrl,
            'receipt_url' => route('receipt', $sale->invoice_number),
        ], 'Pesanan berhasil dibuat!', 201);
    }

    /**
     * Customer-facing digital receipt for a single invoice.
     */
    public function receipt(string $invoiceNumber): View
    {
        $sale = Sale::where('invoice_number', $invoiceNumber)->firstOrFail();

        $items = $sale->items()
            ->with('product.category')
            ->orderBy('id')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_name' => $item->product->name,
                    'category_name' => $item->product->category->name,
                    'owner_type' => $item->product->category->owner_type,
                    'quantity' => $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'subtotal' => (float) $item->subtotal,
                    'item_status' => $item->item_status,
                    'notes' => $item->notes,
                ];
            });

        $qrisData = null;

        if ($sale->payment_method === 'qris') {
            $isMidtrans = MidtransService::isMidtransTransactionId($sale->qris_transaction_id);
            $payload = $sale->qris_payload ?: QrisHelper::convertStaticToDynamic(null, (float) $sale->total_amount);
            $details = $payload ? QrisHelper::parseQrisDetails($payload) : [];
            $effectiveAmount = (float) ($sale->qris_amount_total ?: $sale->total_amount);
            $createdAt = $sale->created_at ? Carbon::parse($sale->created_at) : now();
            $qrCodeUrl = $isMidtrans
                ? MidtransService::qrCodeUrl($sale->qris_transaction_id)
                : QrisHelper::getQrImageUrl($payload, 300);

            $qrisData = [
                'payload' => $payload,
                'image_url' => $qrCodeUrl,
                'qr_code_url' => $isMidtrans ? $qrCodeUrl : null,
                'is_midtrans' => $isMidtrans,
                'is_sandbox' => $isMidtrans && ! MidtransService::isProduction(),
                'simulator_url' => MidtransService::SIMULATOR_QRIS_URL,
                'merchant_name' => ($details['merchant_name'] ?? '') ?: config('app.name'),
                'merchant_city' => ($details['merchant_city'] ?? '') ?: 'MAKASSAR',
                'amount' => $effectiveAmount,
                'transaction_id' => $sale->qris_transaction_id,
                'remaining_seconds' => max(0, 900 - (int) abs($createdAt->diffInSeconds(now()))),
            ];
        }

        return view('customer.receipt', compact('sale', 'items', 'qrisData'));
    }

    /**
     * Poll the payment status of an invoice (used by the receipt page).
     */
    public function status(string $invoiceNumber): JsonResponse
    {
        $sale = Sale::where('invoice_number', $invoiceNumber)->first();

        if (! $sale) {
            return ApiResponse::error('Invoice tidak ditemukan', 404);
        }

        $midtransStatus = null;

        // Unpaid Midtrans QRIS orders are reconciled against Midtrans Core API on demand.
        if (
            $sale->payment_status === 'unpaid'
            && ! $sale->isCanceled()
            && $sale->payment_method === 'qris'
            && $sale->qris_transaction_id
            && MidtransService::isConfigured()
        ) {
            try {
                $lookupId = MidtransService::isMidtransTransactionId($sale->qris_transaction_id)
                    ? $sale->invoice_number
                    : $sale->qris_transaction_id;

                $transaction = MidtransService::getTransactionStatus($lookupId);
                $midtransStatus = $transaction['transaction_status'] ?? null;

                if (MidtransService::isPaid($transaction)) {
                    $sale->update(['payment_status' => 'paid']);
                }
            } catch (\Throwable) {
                // Keep the cached status when the gateway is unreachable.
            }
        }

        $items = $sale->items()
            ->with('product:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn ($item) => [
                'id' => $item->id,
                'product_name' => $item->product?->name ?? '',
                'quantity' => (int) $item->quantity,
                'item_status' => $item->item_status,
            ])
            ->values();

        return ApiResponse::success([
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'payment_status' => $sale->payment_status,
            'order_status' => $sale->order_status,
            'qris_transaction_id' => $sale->qris_transaction_id,
            'midtrans_status' => $midtransStatus,
            'items' => $items,
            'updated_at_label' => $sale->updated_at?->format('H:i'),
        ]);
    }
}
