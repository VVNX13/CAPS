@extends('layouts.app')

@section('title', 'Struk Pesanan - ' . $sale->invoice_number)
@section('body-class', 'bg-receipt')

@php
    $remainingSeconds = $qrisData['remaining_seconds'] ?? 0;
    $countdownInitial = $remainingSeconds > 0
        ? sprintf('%02d:%02d', intdiv($remainingSeconds, 60), $remainingSeconds % 60)
        : 'Kadaluarsa';
    $receiptUrl = route('receipt', $sale->invoice_number);
@endphp

@push('head')
    {{-- Kertas thermal: 58mm (lebar cetak ±48mm) atau 80mm (±72mm). Tanpa margin halaman. --}}
    <style>
        .order-tracker-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 18px;
            padding: 18px 20px;
            margin-bottom: 16px;
            box-shadow: var(--shadow-sm);
        }
        .tracker-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        .tracker-title {
            font-size: 1.02rem;
            font-weight: 800;
            color: var(--text-main);
            margin: 0;
            line-height: 1.3;
        }
        .tracker-sub {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin: 3px 0 0;
            line-height: 1.4;
        }
        .tracker-live-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.7rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 9999px;
            background: var(--tint-info);
            color: var(--info-text);
            border: 1px solid var(--tint-info-border);
            white-space: nowrap;
        }
        .tracker-live-pill.is-done {
            background: var(--tint-success);
            color: var(--success-text);
            border-color: var(--tint-success-border);
        }
        .tracker-stepper {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            position: relative;
            margin: 14px 0 16px;
        }
        .tracker-step {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            position: relative;
            z-index: 1;
        }
        .tracker-step::after {
            content: '';
            position: absolute;
            top: 17px;
            left: calc(50% + 20px);
            width: calc(100% - 40px);
            height: 3px;
            border-radius: 99px;
            background: var(--border-color);
            z-index: 0;
        }
        .tracker-step:last-child::after {
            display: none;
        }
        .tracker-step.is-done::after {
            background: #10b981;
        }
        .tracker-dot {
            width: 34px;
            height: 34px;
            border-radius: 9999px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--surface-2);
            border: 2px solid var(--border-color);
            color: var(--text-muted);
            margin-bottom: 6px;
            transition: all 0.25s ease;
            position: relative;
            z-index: 2;
        }
        .tracker-step.is-active .tracker-dot {
            background: var(--primary);
            border-color: var(--primary);
            color: #ffffff;
            box-shadow: 0 0 0 4px rgba(37, 56, 45, 0.18);
        }
        .tracker-step.is-done .tracker-dot {
            background: #10b981;
            border-color: #10b981;
            color: #ffffff;
        }
        .tracker-step-label {
            font-size: 0.74rem;
            font-weight: 700;
            color: var(--text-muted);
        }
        .tracker-step.is-active .tracker-step-label,
        .tracker-step.is-done .tracker-step-label {
            color: var(--text-main);
        }
        .tracker-items-bar {
            display: flex;
            flex-direction: column;
            gap: 6px;
            padding-top: 12px;
            border-top: 1px dashed var(--border-color);
        }
        .tracker-item-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 0.8rem;
            color: var(--text-main);
        }
        .item-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 9999px;
            white-space: nowrap;
        }
        .item-status-pill.status-pending {
            background: var(--surface-2);
            color: var(--text-muted);
            border: 1px solid var(--border-color);
        }
        .item-status-pill.status-cooking {
            background: var(--tint-warning);
            color: var(--warning-text);
            border: 1px solid var(--tint-warning-border);
        }
        .item-status-pill.status-done {
            background: var(--tint-success);
            color: var(--success-text);
            border: 1px solid var(--tint-success-border);
        }
        .tracker-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px solid var(--border-color);
            font-size: 0.72rem;
            color: var(--text-muted);
        }
        @media print {
            @page { margin: 0; }
        }
    </style>
@endpush

@section('content')
    <!-- Navbar -->
    <header class="navbar no-print">
        <div class="navbar-container">
            <a href="{{ route('menu') }}" class="brand-logo">
                <x-brand-logo size="38" /> {{ config('app.name') }}
            </a>
            <div class="nav-actions" style="display:flex; align-items:center; gap:8px;">
                <x-theme-toggle />
                <a href="{{ route('menu') }}" class="btn btn-outline btn-sm">&larr; Menu Utama</a>
            </div>
        </div>
    </header>

    <div class="container receipt-container">
        @if (! $sale->isCanceled())
            @php
                $orderStatus = $sale->order_status ?: 'pending';
                $stepIndex = match ($orderStatus) {
                    'completed' => 3,
                    'processing' => 2,
                    default => 1,
                };
                $trackerTitle = match ($orderStatus) {
                    'completed' => 'Pesanan Siap Disajikan / Selesai!',
                    'processing' => 'Sedang Dimasak di Dapur',
                    default => 'Pesanan Diterima · Menunggu Dapur',
                };
                $trackerSub = match ($orderStatus) {
                    'completed' => 'Semua menu pesanan Anda telah selesai disiapkan. Selamat menikmati!',
                    'processing' => 'Chef & barista sedang menyiapkan pesanan Anda. Status diperbarui otomatis.',
                    default => 'Pesanan Anda sudah masuk antrean dapur dan akan segera diproses.',
                };
            @endphp
            <!-- Live Order Progress Tracker (No Login Needed) -->
            <section class="order-tracker-card no-print" id="orderTrackerCard" aria-live="polite">
                <div class="tracker-head">
                    <div>
                        <h3 class="tracker-title" id="trackerTitle">{{ $trackerTitle }}</h3>
                        <p class="tracker-sub" id="trackerSub">{{ $trackerSub }}</p>
                    </div>
                    <span class="tracker-live-pill {{ $orderStatus === 'completed' ? 'is-done' : '' }}" id="trackerLivePill">
                        @if ($orderStatus === 'completed')
                            <x-icon name="check-circle" /> Selesai
                        @else
                            <span class="pulse-dot" style="width:7px; height:7px;"></span> Live · Auto-update
                        @endif
                    </span>
                </div>

                <div class="tracker-stepper" id="trackerStepper">
                    <div class="tracker-step {{ $stepIndex > 1 ? 'is-done' : 'is-active' }}" id="stepReceived">
                        <div class="tracker-dot"><x-icon name="{{ $stepIndex > 1 ? 'check' : 'receipt' }}" /></div>
                        <div class="tracker-step-label">Diterima</div>
                    </div>
                    <div class="tracker-step {{ $stepIndex > 2 ? 'is-done' : ($stepIndex === 2 ? 'is-active' : '') }}" id="stepCooking">
                        <div class="tracker-dot"><x-icon name="{{ $stepIndex > 2 ? 'check' : 'flame' }}" /></div>
                        <div class="tracker-step-label">Dimasak</div>
                    </div>
                    <div class="tracker-step {{ $stepIndex >= 3 ? 'is-done' : '' }}" id="stepCompleted">
                        <div class="tracker-dot"><x-icon name="check-circle" /></div>
                        <div class="tracker-step-label">Selesai</div>
                    </div>
                </div>

                <div class="tracker-items-bar" id="trackerItemsList">
                    @foreach ($items as $item)
                        @php
                            $st = $item['item_status'] ?? 'pending';
                            $stLabel = match ($st) {
                                'done' => 'Selesai',
                                'cooking' => 'Sedang Dimasak',
                                default => 'Menunggu',
                            };
                        @endphp
                        <div class="tracker-item-row" data-item-id="{{ $item['id'] }}">
                            <span><strong>{{ $item['quantity'] }}&times;</strong> {{ $item['product_name'] }}</span>
                            <span class="item-status-pill status-{{ $st }}" data-item-status-badge="{{ $item['id'] }}">{{ $stLabel }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="tracker-foot">
                    <span id="trackerLastChecked">Pantau halaman ini tanpa perlu login</span>
                    <button type="button" class="btn btn-outline btn-sm" onclick="refreshOrderStatusManual()" style="font-size:0.72rem; padding:3px 10px;">
                        <x-icon name="refresh" /> Perbarui
                    </button>
                </div>
            </section>
        @endif

        <!-- Dynamic QRIS Payment Card (Shown if QRIS and still Unpaid) -->
        @if ($sale->payment_method === 'qris' && $sale->payment_status === 'unpaid' && ! $sale->isCanceled() && $qrisData)
            <div class="qris-pay-card no-print" id="qrisPaymentBox">
                <div class="qris-header">
                    <div class="qris-brand-logo">
                        <span style="font-size: 1.3rem; font-weight: 900; color: var(--danger-text); letter-spacing: 1px;">QRIS</span>
                        <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">
                            @if (!empty($qrisData['is_midtrans']))
                                Midtrans QRIS {{ !empty($qrisData['is_sandbox']) ? '(Sandbox Simulator)' : '(Dinamis)' }}
                            @else
                                QR Code Standar Pembayaran Nasional
                            @endif
                        </span>
                    </div>
                    <div class="qris-timer" id="qrisTimerBadge"><x-icon name="clock" /> Sisa Waktu: <strong id="countdown" data-remaining-seconds="{{ $remainingSeconds }}">{{ $countdownInitial }}</strong></div>
                </div>

                <div class="qris-qr-wrapper">
                    <img id="qrisQrImg" src="{{ $qrisData['image_url'] }}" alt="QRIS Midtrans Dinamis" class="qris-qr-image">
                    <div class="qris-scan-instruction">
                        @if (!empty($qrisData['is_sandbox']))
                            Scan QR Code di atas atau gunakan <strong>Midtrans QRIS Simulator</strong> untuk simulasi pembayaran
                        @else
                            Arahkan kamera e-Wallet / Mobile Banking Anda ke QR Code di atas
                        @endif
                    </div>
                </div>

                <div class="qris-amount-box">
                    <div style="font-size: 0.8rem; color: var(--text-muted);">
                        Total Nominal Tagihan{{ !empty($qrisData['is_midtrans']) ? ' (via Midtrans QRIS)' : '' }}:
                    </div>
                    <div class="qris-amount-val">{{ rupiah($qrisData['amount']) }}</div>
                    @if ((float) $qrisData['amount'] != (float) $sale->total_amount)
                        <div style="font-size: 0.75rem; color: var(--text-faint); margin-top: 2px;">
                            Harga belanja {{ rupiah($sale->total_amount) }} + biaya/kode unik {{ rupiah((float) $qrisData['amount'] - (float) $sale->total_amount, false) }}
                        </div>
                    @endif
                    <div style="font-size: 0.75rem; color: var(--success-text); font-weight: 700; margin-top: 2px;">
                        <x-icon name="sparkles" /> Nominal pas otomatis terisi &amp; terverifikasi otomatis
                    </div>
                </div>

                @if (!empty($qrisData['is_sandbox']) && !empty($qrisData['qr_code_url']))
                    <!-- Midtrans Sandbox Simulator Helper -->
                    <div style="margin: 14px 0; padding: 14px; background: var(--tint-info); border: 1px solid var(--tint-info-border); border-radius: 12px; text-align: left;">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                            <strong style="font-size:0.82rem; color:var(--info-text);" class="with-icon">
                                <x-icon name="flask" /> Bayar via Midtrans QRIS Simulator (Sandbox)
                            </strong>
                            <span class="brand-badge" style="background:#dbeafe; color:#1d4ed8; font-size:0.68rem;">SANDBOX MODE</span>
                        </div>
                        <div style="font-size:0.75rem; color:var(--text-muted); line-height:1.5; margin-bottom:10px;">
                            1. Klik <strong>Salin URL QR</strong> di bawah.<br>
                            2. Buka <strong>Midtrans QRIS Simulator</strong>, tempel URL di kolom <em>QR Code Image Url</em>, lalu klik <strong>Scan QR &rarr; Pay</strong>.<br>
                            3. Status struk ini otomatis berubah menjadi <strong>LUNAS</strong> dalam beberapa detik.
                        </div>
                        <div style="display:flex; gap:6px; margin-bottom:10px;">
                            <input type="text" id="midtransQrCodeUrl" value="{{ $qrisData['qr_code_url'] }}" readonly class="form-control" style="font-family:monospace; font-size:0.74rem; background:var(--card-bg); padding:6px 10px;">
                            <button type="button" id="btnCopyQrUrl" class="btn btn-outline btn-sm" onclick="copyMidtransQrUrl()" style="white-space:nowrap; font-size:0.75rem;">
                                <x-icon name="copy" /> Salin URL QR
                            </button>
                        </div>
                        <a href="{{ $qrisData['simulator_url'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm" style="width:100%; justify-content:center; font-size:0.8rem;">
                            <x-icon name="external-link" /> Buka Midtrans QRIS Simulator
                        </a>
                    </div>
                @endif

                <!-- Supported e-Wallet Icons -->
                <div class="qris-wallets">
                    <span class="wallet-badge">BCA Mobile</span>
                    <span class="wallet-badge">GoPay</span>
                    <span class="wallet-badge">OVO</span>
                    <span class="wallet-badge">DANA</span>
                    <span class="wallet-badge">ShopeePay</span>
                    <span class="wallet-badge">LinkAja</span>
                    <span class="wallet-badge">Livin' Mandiri</span>
                </div>

                <!-- Status Check Indicator -->
                <div class="qris-status-bar" id="liveStatusText" style="display:flex; flex-direction:column; gap:8px; align-items:center;">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span class="pulse-dot"></span>
                        <span>{{ !empty($qrisData['is_midtrans']) ? 'Menunggu pembayaran Midtrans QRIS...' : 'Menunggu verifikasi pembayaran kasir...' }}</span>
                    </div>
                    <div style="font-size:0.75rem; color:var(--text-muted); font-weight:normal; max-width:340px; line-height:1.4;">
                        @if (!empty($qrisData['is_midtrans']))
                            Setelah Anda menyelesaikan pembayaran QRIS, sistem akan memverifikasi langsung ke Midtrans dan status struk ini <strong>otomatis berubah menjadi LUNAS</strong>.
                        @else
                            Setelah Anda selesai membayar di aplikasi e-wallet, kasir akan memverifikasi mutasi dan status struk ini akan <strong>otomatis berubah menjadi LUNAS</strong>.
                        @endif
                    </div>
                    <div style="display:flex; gap:8px; margin-top:4px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="checkPaymentStatusNow()" style="font-size:0.75rem; padding:4px 10px;">
                            <x-icon name="refresh" /> Periksa Ulang Status
                        </button>
                    </div>
                </div>
            </div>
        @endif

        @if ($sale->isCanceled())
            <div class="no-print" role="alert" style="background:var(--tint-danger); border:1px solid var(--tint-danger-border); color:var(--danger-text); padding:12px 14px; border-radius:12px; margin-bottom:14px; font-size:0.85rem;">
                <strong class="with-icon"><x-icon name="x-circle" /> Pesanan ini telah dibatalkan</strong>
                @if ($sale->canceled_at)
                    <span style="color:var(--danger-text);">({{ $sale->canceled_at->format('d/m/Y H:i') }})</span>
                @endif
                @if ($sale->cancel_reason)
                    <div style="margin-top:4px;">Alasan: {{ $sale->cancel_reason }}</div>
                @endif
            </div>
        @endif

        <!-- Digital Thermal Receipt Box -->
        <div class="receipt-box" id="thermalReceipt">
            <!-- Header Struk -->
            <div style="text-align:center;">
                <x-brand-logo size="72" class="brand-logo-center" />
                <h2 style="font-size:1.3rem; font-weight:800; color:var(--text-main);">{{ config('app.name') }}</h2>
                <p style="font-size:0.8rem; color:var(--text-muted);">1 QR Code Self-Order &amp; POS</p>
                <div class="receipt-divider"></div>
            </div>

            <!-- Detail Transaksi -->
            <div style="font-size:0.85rem; line-height:1.7;">
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">No. Invoice:</span>
                    <strong style="color:var(--text-main);">{{ $sale->invoice_number }}</strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">Waktu:</span>
                    <span>{{ $sale->created_at->format('d/m/Y H:i') }}</span>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">Pelanggan:</span>
                    <strong>{{ $sale->customer_name }}</strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">Layanan:</span>
                    <strong>{{ $sale->service_type === 'dine_in' ? 'Makan di Tempat' : 'Bungkus (Takeaway)' }}</strong>
                </div>
                @if ($sale->table_number)
                    <div style="display:flex; justify-content:space-between;">
                        <span style="color:var(--text-muted);">No. Meja:</span>
                        <strong>{{ $sale->table_number }}</strong>
                    </div>
                @endif
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">Metode Bayar:</span>
                    <strong style="text-transform:uppercase;">{{ $sale->payment_method }}</strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:var(--text-muted);">Status Bayar:</span>
                    <strong id="receiptPaymentStatus" style="color:{{ $sale->isPaid() ? '#059669' : '#dc2626' }};">
                        @if ($sale->isPaid())
                            <x-icon name="check-circle" /> LUNAS
                        @elseif ($sale->isCanceled())
                            —
                        @else
                            <x-icon name="clock" /> MENUNGGU PEMBAYARAN
                        @endif
                    </strong>
                </div>
                @if ($sale->isCanceled())
                    <div style="display:flex; justify-content:space-between;">
                        <span style="color:var(--text-muted);">Status Pesanan:</span>
                        <strong style="color:var(--danger-text);"><x-icon name="x-circle" /> DIBATALKAN</strong>
                    </div>
                @endif
                @if ($sale->notes)
                    <div style="display:flex; justify-content:space-between; margin-top:4px;">
                        <span style="color:var(--text-muted);">Catatan:</span>
                        <span style="font-style:italic;">{{ $sale->notes }}</span>
                    </div>
                @endif
            </div>

            <div class="receipt-divider"></div>

            <!-- List Menu yang Dipesan -->
            <div style="font-size:0.85rem;">
                <div style="font-weight:700; margin-bottom:8px; color:var(--text-main);">Daftar Pesanan:</div>
                @foreach ($items as $item)
                    <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                        <div>
                            <div style="font-weight:600; color:var(--text-main);">{{ $item['product_name'] }}</div>
                            <div style="font-size:0.75rem; color:var(--text-muted);">
                                {{ $item['quantity'] }} x {{ rupiah($item['unit_price']) }}
                                <span class="brand-badge {{ $item['owner_type'] === 'makanan' ? 'badge-food' : 'badge-drink' }}" style="font-size:0.65rem; padding:1px 6px;">
                                    {{ ucfirst($item['owner_type']) }}
                                </span>
                            </div>
                            @if (!empty($item['notes']))
                                <div style="font-size:0.725rem; color:var(--warning-text); background:var(--tint-warning); padding:2px 6px; border-radius:4px; display:inline-block; margin-top:3px;">
                                    <x-icon name="file-text" /> {{ $item['notes'] }}
                                </div>
                            @endif
                        </div>
                        <div style="font-weight:700; color:var(--text-main);">{{ rupiah($item['subtotal']) }}</div>
                    </div>
                @endforeach
            </div>

            <div class="receipt-divider"></div>

            @if ((float) $sale->discount_amount > 0)
                <div style="font-size:0.85rem; line-height:1.7; margin-bottom:4px;">
                    <div style="display:flex; justify-content:space-between;">
                        <span style="color:var(--text-muted);">Subtotal:</span>
                        <span>{{ rupiah($sale->subtotal_amount) }}</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; color:var(--success-text); font-weight:700;">
                        <span>{{ $sale->discount_note ?: 'Diskon' }}:</span>
                        <span>-{{ rupiah($sale->discount_amount) }}</span>
                    </div>
                </div>
            @endif

            <!-- Total Amount -->
            <div style="display:flex; justify-content:space-between; align-items:center; font-size:1.15rem; font-weight:800;">
                <span>TOTAL AKHIR:</span>
                <span style="color:var(--primary-text);">{{ rupiah($sale->total_amount) }}</span>
            </div>

            @if ($sale->payment_method === 'cash' && $sale->cash_received !== null)
                <div style="font-size:0.85rem; line-height:1.7; margin-top:6px;">
                    <div style="display:flex; justify-content:space-between;">
                        <span style="color:var(--text-muted);">Tunai Diterima:</span>
                        <span>{{ rupiah($sale->cash_received) }}</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-weight:700;">
                        <span>Kembalian:</span>
                        <span>{{ rupiah($sale->cash_change) }}</span>
                    </div>
                </div>
            @endif

            <div class="receipt-divider"></div>

            <!-- QR Code Struk & Terima Kasih -->
            <div style="text-align:center; padding:8px 0;">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=110x110&data={{ urlencode($receiptUrl) }}" alt="QR Invoice" style="border-radius:8px; margin-bottom:6px;">
                <p style="font-size:0.75rem; color:var(--text-muted);">Scan untuk cek status pesanan kapan saja</p>
                <p style="font-size:0.85rem; font-weight:700; margin-top:8px; color:var(--text-main);">Terima Kasih & Selamat Menikmati!</p>
            </div>

            <!-- Tombol Aksi Mobile Friendly -->
            <div class="receipt-actions no-print">
                <div class="print-controls">
                    <select id="paperSize" class="form-control" aria-label="Ukuran kertas struk" onchange="applyPaperSize(this.value)">
                        <option value="58">Kertas 58mm</option>
                        <option value="80">Kertas 80mm</option>
                    </select>
                    <button type="button" onclick="printThermalReceipt()" class="btn btn-primary">
                        <x-icon name="printer" /> Cetak Struk
                    </button>
                </div>
                <a href="https://api.whatsapp.com/send?phone={{ preg_replace('/^0/', '62', $sale->customer_phone) }}&text={{ urlencode('Halo ' . $sale->customer_name . ', berikut adalah struk digital pesanan Anda (' . $sale->invoice_number . '): ' . $receiptUrl) }}" target="_blank" class="btn btn-success" style="width:100%;">
                    <x-icon name="message-circle" /> Kirim Struk ke WhatsApp
                </a>
            </div>
        </div>

        <!-- Struk Thermal: hanya tampil saat dicetak -->
        <div class="thermal-print" aria-hidden="true">
            <div class="tp-center tp-title">{{ config('app.name') }}</div>
            <div class="tp-center">{{ config('app.address') }}</div>
            @if ($sale->isCanceled())
                <div class="tp-line"></div>
                <div class="tp-center tp-title">*** DIBATALKAN ***</div>
                @if ($sale->cancel_reason)
                    <div class="tp-center">{{ $sale->cancel_reason }}</div>
                @endif
            @endif
            <div class="tp-line"></div>

            <div class="tp-row"><span>No</span><span>{{ $sale->invoice_number }}</span></div>
            <div class="tp-row"><span>Tanggal</span><span>{{ $sale->created_at->format('d/m/Y H:i') }}</span></div>
            <div class="tp-row"><span>Pelanggan</span><span>{{ $sale->customer_name }}</span></div>
            <div class="tp-row">
                <span>Layanan</span>
                <span>{{ $sale->service_type === 'dine_in' ? 'Dine In' : 'Takeaway' }}@if ($sale->table_number) · Meja {{ $sale->table_number }}@endif</span>
            </div>
            <div class="tp-line"></div>

            @foreach ($items as $item)
                <div class="tp-item">
                    <div>{{ $item['product_name'] }}</div>
                    <div class="tp-row">
                        <span>{{ $item['quantity'] }} x {{ rupiah($item['unit_price'], false) }}</span>
                        <span>{{ rupiah($item['subtotal'], false) }}</span>
                    </div>
                    @if (!empty($item['notes']))
                        <div class="tp-note">* {{ $item['notes'] }}</div>
                    @endif
                </div>
            @endforeach
            <div class="tp-line"></div>

            @if ((float) $sale->discount_amount > 0)
                <div class="tp-row"><span>Subtotal</span><span>{{ rupiah($sale->subtotal_amount, false) }}</span></div>
                <div class="tp-row"><span>{{ $sale->promo_code ? 'Kupon '.$sale->promo_code : 'Diskon' }}</span><span>-{{ rupiah($sale->discount_amount, false) }}</span></div>
            @endif
            <div class="tp-row tp-total"><span>TOTAL</span><span>{{ rupiah($sale->total_amount) }}</span></div>
            @if ($sale->payment_method === 'cash' && $sale->cash_received !== null)
                <div class="tp-row"><span>Tunai</span><span>{{ rupiah($sale->cash_received) }}</span></div>
                <div class="tp-row tp-bold"><span>Kembalian</span><span>{{ rupiah($sale->cash_change) }}</span></div>
            @endif
            <div class="tp-row">
                <span>Bayar</span>
                <span>{{ strtoupper($sale->payment_method) }} · <span id="tpPaymentStatus">{{ $sale->isPaid() ? 'LUNAS' : 'BELUM LUNAS' }}</span></span>
            </div>
            @if ($sale->notes)
                <div class="tp-note">Catatan: {{ $sale->notes }}</div>
            @endif
            <div class="tp-line"></div>

            <div class="tp-center tp-bold">Terima kasih &amp; selamat menikmati!</div>
            <div class="tp-center">Simpan struk ini sebagai bukti pembayaran</div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        const invoiceNumber = @js($sale->invoice_number);
        const statusUrl = @js(route('orders.status', $sale->invoice_number));
        let currentPaymentStatus = @js($sale->payment_status);
        let currentOrderStatus = @js($sale->order_status ?: 'pending');
        const isInitiallyCanceled = @js($sale->isCanceled());

        // ===== Cetak struk thermal 58mm / 80mm =====
        function applyPaperSize(size) {
            const paper = size === '80' ? '80' : '58';
            document.documentElement.dataset.paper = paper;
            const select = document.getElementById('paperSize');
            if (select) select.value = paper;
            try { localStorage.setItem('receiptPaperSize', paper); } catch (e) {}
        }

        function printThermalReceipt() {
            applyPaperSize(document.getElementById('paperSize')?.value);
            window.print();
        }

        (function initThermalPrint() {
            let saved = '58';
            try { saved = localStorage.getItem('receiptPaperSize') || '58'; } catch (e) {}

            // ?print=1 dari dashboard kasir langsung membuka dialog cetak (?print=80 untuk paksa 80mm).
            const printParam = new URLSearchParams(window.location.search).get('print');
            applyPaperSize(printParam === '58' || printParam === '80' ? printParam : saved);

            if (printParam) {
                window.addEventListener('load', () => setTimeout(() => window.print(), 300));
            }
        })();

        function copyMidtransQrUrl() {
            const input = document.getElementById('midtransQrCodeUrl');
            const btn = document.getElementById('btnCopyQrUrl');
            if (!input) return;

            const markCopied = () => {
                if (!btn) return;
                const prev = btn.innerHTML;
                btn.innerHTML = icon('check-circle') + ' Tersalin!';
                setTimeout(() => { btn.innerHTML = prev; }, 2000);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(input.value).then(markCopied).catch(() => {
                    input.select();
                    document.execCommand('copy');
                    markCopied();
                });
            } else {
                input.select();
                document.execCommand('copy');
                markCopied();
            }
        }

        function renderLiveOrderTracker(orderStatus, items) {
            const stepIndex = orderStatus === 'completed' ? 3 : (orderStatus === 'processing' ? 2 : 1);
            const titleEl = document.getElementById('trackerTitle');
            const subEl = document.getElementById('trackerSub');
            const pillEl = document.getElementById('trackerLivePill');

            if (titleEl && subEl) {
                if (orderStatus === 'completed') {
                    titleEl.textContent = 'Pesanan Siap Disajikan / Selesai!';
                    subEl.textContent = 'Semua menu pesanan Anda telah selesai disiapkan. Selamat menikmati!';
                } else if (orderStatus === 'processing') {
                    titleEl.textContent = 'Sedang Dimasak di Dapur';
                    subEl.textContent = 'Chef & barista sedang menyiapkan pesanan Anda. Status diperbarui otomatis.';
                } else {
                    titleEl.textContent = 'Pesanan Diterima · Menunggu Dapur';
                    subEl.textContent = 'Pesanan Anda sudah masuk antrean dapur dan akan segera diproses.';
                }
            }

            if (pillEl) {
                if (orderStatus === 'completed') {
                    pillEl.classList.add('is-done');
                    pillEl.innerHTML = icon('check-circle') + ' Selesai';
                } else {
                    pillEl.classList.remove('is-done');
                    pillEl.innerHTML = '<span class="pulse-dot" style="width:7px; height:7px;"></span> Live · Auto-update';
                }
            }

            const s1 = document.getElementById('stepReceived');
            const s2 = document.getElementById('stepCooking');
            const s3 = document.getElementById('stepCompleted');

            if (s1) {
                s1.className = 'tracker-step ' + (stepIndex > 1 ? 'is-done' : 'is-active');
                s1.querySelector('.tracker-dot').innerHTML = icon(stepIndex > 1 ? 'check' : 'receipt');
            }
            if (s2) {
                s2.className = 'tracker-step ' + (stepIndex > 2 ? 'is-done' : (stepIndex === 2 ? 'is-active' : ''));
                s2.querySelector('.tracker-dot').innerHTML = icon(stepIndex > 2 ? 'check' : 'flame');
            }
            if (s3) {
                s3.className = 'tracker-step ' + (stepIndex >= 3 ? 'is-done' : '');
                s3.querySelector('.tracker-dot').innerHTML = icon('check-circle');
            }

            if (Array.isArray(items)) {
                const labels = { done: 'Selesai', cooking: 'Sedang Dimasak', pending: 'Menunggu' };
                items.forEach(item => {
                    const badge = document.querySelector(`[data-item-status-badge="${item.id}"]`);
                    if (badge) {
                        const st = item.item_status || 'pending';
                        badge.className = `item-status-pill status-${st}`;
                        badge.textContent = labels[st] || 'Menunggu';
                    }
                });
            }

            const lastEl = document.getElementById('trackerLastChecked');
            if (lastEl) {
                const nowStr = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                lastEl.textContent = `Terakhir diperbarui ${nowStr}`;
            }
        }

        function applyPaidStateUI() {
            const qrisBox = document.getElementById('qrisPaymentBox');
            if (qrisBox) {
                qrisBox.innerHTML = `
                    <div style="text-align:center; padding:20px; background:var(--tint-success); border-radius:16px; border:2px solid #10b981;">
                        ${icon('check-circle', 'icon-hero-success')}
                        <h3 style="color:var(--success-text); font-size:1.25rem; font-weight:800;">Pembayaran QRIS Berhasil!</h3>
                        <p style="color:var(--success-text); font-size:0.9rem; margin-top:4px;">Pembayaran Anda sudah terverifikasi lunas.</p>
                    </div>
                `;
            }
            const statusEl = document.getElementById('receiptPaymentStatus');
            if (statusEl) {
                statusEl.innerHTML = icon('check-circle') + ' LUNAS';
                statusEl.style.color = '#059669';
            }
            const printStatusEl = document.getElementById('tpPaymentStatus');
            if (printStatusEl) printStatusEl.innerText = 'LUNAS';
        }

        let livePollTimer = null;

        async function pollInvoiceState(isManual = false) {
            try {
                const res = await fetch(statusUrl);
                const data = await res.json();
                if (!data.success || !data.data) return;

                const d = data.data;

                // Kasir membatalkan pesanan saat pelanggan masih di halaman ini.
                if (d.order_status === 'canceled') {
                    if (livePollTimer) clearInterval(livePollTimer);
                    window.location.reload();
                    return;
                }

                // Update payment status
                if (currentPaymentStatus === 'unpaid' && d.payment_status === 'paid') {
                    currentPaymentStatus = 'paid';
                    applyPaidStateUI();
                }

                // Update order & kitchen per-item status
                const prevOrderStatus = currentOrderStatus;
                currentOrderStatus = d.order_status || currentOrderStatus;
                renderLiveOrderTracker(currentOrderStatus, d.items);

                if (prevOrderStatus !== 'completed' && currentOrderStatus === 'completed') {
                    if (navigator.vibrate) {
                        navigator.vibrate([120, 60, 120]);
                    }
                }

                // Stop polling only when BOTH paid and completed
                if (currentPaymentStatus === 'paid' && currentOrderStatus === 'completed') {
                    if (livePollTimer) {
                        clearInterval(livePollTimer);
                        livePollTimer = null;
                    }
                }

                if (isManual && currentPaymentStatus === 'unpaid' && document.getElementById('qrisPaymentBox')) {
                    const midStatus = d.midtrans_status ? ` (Midtrans: ${d.midtrans_status})` : '';
                    alert('Status bayar masih MENUNGGU PEMBAYARAN' + midStatus + '. Status dapur: ' + (currentOrderStatus === 'processing' ? 'Sedang Dimasak' : currentOrderStatus === 'completed' ? 'Selesai' : 'Menunggu') + '.');
                }
            } catch (error) {
                console.error('Gagal memeriksa status pesanan:', error);
            }
        }

        window.checkPaymentStatusNow = function checkPaymentStatusNow() {
            pollInvoiceState(true);
        };

        window.refreshOrderStatusManual = function refreshOrderStatusManual() {
            pollInvoiceState(false);
        };

        if (!isInitiallyCanceled && (currentPaymentStatus === 'unpaid' || currentOrderStatus !== 'completed')) {
            livePollTimer = setInterval(() => pollInvoiceState(false), 5000);
        }

        if (currentPaymentStatus === 'unpaid' && !isInitiallyCanceled) {
            // 15-minute Countdown Timer
            const timerEl = document.getElementById('countdown');
            if (timerEl) {
                const initialRemainingSeconds = Math.max(0, Number(timerEl.dataset.remainingSeconds) || 0);
                const expiresAt = Date.now() + (initialRemainingSeconds * 1000);
                let interval;

                const updateCountdown = () => {
                    const seconds = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));

                    if (seconds <= 0) {
                        if (interval) clearInterval(interval);
                        timerEl.innerText = 'Kadaluarsa';
                        return;
                    }

                    const minutes = Math.floor(seconds / 60);
                    const remainingSeconds = seconds % 60;
                    timerEl.innerText = `${minutes.toString().padStart(2, '0')}:${remainingSeconds.toString().padStart(2, '0')}`;
                };

                updateCountdown();
                if (initialRemainingSeconds > 0) {
                    interval = setInterval(updateCountdown, 250);
                }
            }
        }
    </script>
@endpush
