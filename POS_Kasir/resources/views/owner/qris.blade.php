@extends('layouts.app')

@section('title', 'Pengaturan QRIS Midtrans - ' . config('app.name'))

@section('content')
    @include('owner.partials.navbar', [
        'current' => 'qris',
        'title' => 'QRIS Midtrans',
    ])

    <main class="container">
        <!-- Info Banner -->
        <div class="info-card">
            <span class="icon-chip icon-chip-lg icon-chip-blue"><x-icon name="credit-card" /></span>
            <div>
                <h2 style="font-size: 1.15rem; font-weight: 800; color: var(--info-text); margin-bottom: 4px;">Midtrans QRIS Gateway (Sandbox &amp; Simulator) + Fallback QR Lokal</h2>
                <p style="font-size: 0.85rem; color: var(--text-muted); line-height: 1.5;">
                    Sistem ini menggunakan <strong>Midtrans Core API (QRIS)</strong> untuk membuat QRIS Dinamis otomatis dengan nominal pas. Pembayaran dapat disimulasikan lewat <strong>Midtrans Payment Simulator</strong> dan status pesanan akan <strong>berubah LUNAS otomatis</strong> lewat polling status maupun HTTP Notification Webhook.
                </p>
            </div>
        </div>

        <!-- Midtrans QRIS API Settings -->
        <div class="card p-4" style="margin-bottom: 24px; border: 2px solid #10b981; box-shadow: 0 10px 25px -5px rgba(16, 185, 129, 0.1);">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <span class="icon-chip icon-chip-green" style="color:var(--success-text); background:var(--tint-success);"><x-icon name="zap" /></span>
                    <div>
                        <h3 style="font-size: 1.05rem; font-weight: 800; color: var(--text-main); margin:0;">Midtrans Core API Gateway (QRIS)</h3>
                        <p style="font-size: 0.8rem; color: var(--text-muted); margin: 2px 0 0;">Bayar di Midtrans Simulator &rarr; status struk otomatis LUNAS.</p>
                    </div>
                </div>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <span id="midtransStatusBadge" class="brand-badge" style="background:var(--tint-success); color:var(--success-text);"><x-icon name="zap" /> Sandbox Active</span>
                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-size:0.85rem; font-weight:600;">
                        <input type="checkbox" id="midtransToggle" onchange="toggleMidtrans(this)" style="width:18px; height:18px;">
                        Aktifkan Midtrans QRIS
                    </label>
                </div>
            </div>

            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:16px;">
                <div>
                    <label class="form-label" for="midtransKeyNameInput" style="font-size:0.8rem;">Key Name:</label>
                    <input type="text" id="midtransKeyNameInput" class="form-control" placeholder="Capstone Kel 2" style="font-size:0.85rem;">
                </div>
                <div>
                    <label class="form-label" for="midtransServerKeyInput" style="font-size:0.8rem;">Server Key (Midtrans Sandbox / Production):</label>
                    <div style="display:flex; gap:6px;">
                        <input type="password" id="midtransServerKeyInput" class="form-control" placeholder="SB-Mid-server-..." style="font-family:monospace; font-size:0.8rem;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="toggleServerKeyVisibility()" aria-label="Tampilkan Server Key"><x-icon name="eye" /></button>
                    </div>
                </div>
                <div style="display:flex; align-items:flex-end; gap:8px; flex-wrap:wrap;">
                    <button type="button" class="btn btn-success" onclick="saveMidtransSettings()" style="flex:1;">
                        <x-icon name="save" /> Simpan Server Key
                    </button>
                    <a href="https://simulator.sandbox.midtrans.com/v2/qris/index" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                        <x-icon name="external-link" /> Midtrans Simulator
                    </a>
                </div>
            </div>
            <div style="font-size:0.76rem; color:var(--text-muted); margin-top:10px;">
                Mode Sandbox terdeteksi otomatis jika Server Key diawali <code>SB-</code>. Kelola key di
                <a href="https://dashboard.sandbox.midtrans.com" target="_blank" rel="noopener noreferrer" style="color:var(--info-text); font-weight:600;">Dashboard Midtrans Sandbox</a>.
            </div>
            <div id="midtransSettingsResult" style="margin-top:12px; display:none; font-size:0.82rem;"></div>
        </div>

        <div class="qris-grid">
            <!-- Left: Midtrans QRIS Live Simulator Tester -->
            <div class="card p-4">
                <h3 style="font-size: 1.05rem; font-weight: 800; margin-bottom: 8px; color: var(--text-main);" class="with-icon"><x-icon name="flask" /> Uji Coba Midtrans QRIS Simulator</h3>
                <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 14px;">
                    Buat transaksi uji coba ke <strong>Midtrans Sandbox</strong>, salin <em>QR Code Image URL</em>, lalu bayar di <strong>Midtrans QRIS Simulator</strong> untuk mengetes verifikasi otomatis.
                </p>

                <div style="display: flex; gap: 10px; margin-bottom: 16px; align-items: flex-end;">
                    <div style="flex: 1;">
                        <label class="form-label" for="testAmount">Nominal Uji Coba (Rp):</label>
                        <input type="number" id="testAmount" class="form-control" value="25000" min="1000" step="500">
                    </div>
                    <button type="button" id="btnTestMidtrans" class="btn btn-success" onclick="testGenerateMidtransQris()">
                        <x-icon name="zap" /> Generate QR Midtrans
                    </button>
                </div>

                <!-- Dynamic QR Output Display -->
                <div id="dynamicQrResult" style="text-align: center; padding: 20px; background: var(--surface-2); border-radius: 16px; border: 1px dashed var(--border-strong);">
                    <div id="qrLoadingText" style="color: var(--text-muted); font-size: 0.9rem;">Klik tombol di atas untuk membuat QRIS uji coba via Midtrans Sandbox</div>
                    <div id="qrOutputContainer" style="display: none;">
                        <div class="qris-badge-official">
                            <span style="font-weight: 800; color: var(--danger-text);">QRIS</span>
                            <span style="font-size: 0.75rem; color: var(--text-muted);">Midtrans Sandbox Dynamic QR</span>
                        </div>
                        <img id="testQrImage" src="" alt="Midtrans Dynamic QRIS" style="width: 210px; height: 210px; border-radius: 12px; margin: 12px auto; display: block; background: #ffffff; padding: 8px; border: 1px solid var(--border-color); box-shadow: var(--shadow-sm);">

                        <div style="font-size: 1.25rem; font-weight: 800; color: var(--info-text);" id="testFormattedAmount">Rp 25.000</div>
                        <div style="font-size: 0.78rem; margin-top: 4px;">
                            Order ID: <code id="testOrderId">-</code> &middot; Status:
                            <strong id="testTxStatusBadge" style="color: var(--warning-text); text-transform: uppercase;">PENDING</strong>
                        </div>

                        <div style="margin-top: 14px; text-align: left; background: var(--card-bg); padding: 12px; border-radius: 10px; border: 1px solid var(--border-color);">
                            <label class="form-label" for="testQrCodeUrlInput" style="font-size:0.75rem; margin-bottom:6px;">QR Code Image URL (tempel di Midtrans Simulator):</label>
                            <div style="display:flex; gap:6px; margin-bottom:10px;">
                                <input type="text" id="testQrCodeUrlInput" class="form-control" readonly style="font-family:monospace; font-size:0.73rem;">
                                <button type="button" class="btn btn-outline btn-sm" onclick="copyToClipboard('testQrCodeUrlInput', 'QR Code Image URL disalin!')"><x-icon name="copy" /> Salin</button>
                            </div>
                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                <a id="testSimulatorLink" href="https://simulator.sandbox.midtrans.com/v2/qris/index" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm" style="flex:1; justify-content:center;">
                                    <x-icon name="external-link" /> Buka Simulator
                                </a>
                                <button type="button" id="btnCheckTestStatus" class="btn btn-outline btn-sm" onclick="checkTestMidtransStatus()" style="flex:1; justify-content:center;">
                                    <x-icon name="refresh" /> Cek Status Midtrans
                                </button>
                            </div>
                        </div>

                        <div style="margin-top: 10px; text-align: left; background: var(--card-bg); padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 0.72rem; font-family: monospace; word-break: break-all; color: var(--text-muted);" id="testDynamicString"></div>
                    </div>
                </div>
            </div>

            <!-- Right: Local Static QRIS Fallback Form -->
            <div class="card p-4">
                <h3 style="font-size: 1.05rem; font-weight: 800; margin-bottom: 12px; color: var(--text-main);" class="with-icon"><x-icon name="sliders" /> Fallback QRIS Statis Lokal</h3>
                <p style="font-size: 0.82rem; color: var(--text-muted); margin-bottom: 14px;">
                    Hanya dipakai sebagai cadangan jika Midtrans dinonaktifkan atau sedang tidak dapat dijangkau.
                </p>

                <form onsubmit="saveQrisSettings(event)">
                    <div class="form-group">
                        <label class="form-label" for="staticQrisInput">Raw String QRIS Statis (EMVCo Payload):</label>
                        <textarea id="staticQrisInput" class="form-control" rows="4" placeholder="00020101021126600014..." required style="font-family: monospace; font-size: 0.78rem; word-break: break-all;"></textarea>
                    </div>

                    <div style="display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap;">
                        <button type="submit" id="btnSaveQris" class="btn btn-primary" style="flex: 1;">
                            <x-icon name="save" /> Simpan Fallback QRIS
                        </button>
                        <button type="button" class="btn btn-outline" onclick="resetDefaultQris()">
                            <x-icon name="refresh" /> Reset Default
                        </button>
                    </div>
                </form>

                <!-- Parsed Info Box -->
                <div id="parsedInfoBox" style="margin-top: 16px; padding: 14px; background: var(--tint-success); border-radius: 12px; border: 1px solid var(--tint-success-border); display: none;">
                    <div style="display:flex; align-items:center; gap:6px; font-weight: 800; font-size: 0.85rem; color: var(--success-text); margin-bottom: 10px;">
                        <x-icon name="check-circle" /> Fallback QRIS Valid
                    </div>
                    <div style="font-size: 0.85rem; line-height: 1.9; color:var(--success-text);">
                        <div><x-icon name="store" /> Merchant: <strong id="parsedMerchantName" style="color: var(--success-text);">-</strong></div>
                        <div><x-icon name="map-pin" /> Kota: <strong id="parsedCity">-</strong></div>
                        <div><x-icon name="mail" /> Kode Pos: <strong id="parsedPostal">-</strong></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section: Webhook & Midtrans HTTP Notification -->
        <div class="card p-4" style="margin-top: 28px; border: 2px solid #3b82f6; box-shadow: 0 10px 25px -5px rgba(59, 130, 246, 0.1);">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span class="icon-chip icon-chip-blue"><x-icon name="plug" /></span>
                        <h3 style="font-size: 1.2rem; font-weight: 800; color: var(--text-main); margin:0;">Webhook &amp; Midtrans Payment Notification URL</h3>
                    </div>
                    <p style="font-size: 0.85rem; color: var(--text-muted); margin-top: 4px;">
                        Endpoint ini menerima notifikasi otomatis dari <strong>Midtrans HTTP Notification</strong> (verifikasi SHA-512 <code>signature_key</code>) maupun webhook kustom. Di <code>localhost</code>, halaman struk juga otomatis polling ke API Midtrans sehingga tidak wajib pakai ngrok.
                    </p>
                </div>
                <span class="brand-badge badge-food" style="background:var(--tint-info); color:var(--info-text); font-size:0.75rem; border:1px solid var(--tint-info-border);">
                    <x-icon name="zap" /> Midtrans + Universal Webhook Active
                </span>
            </div>

            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap:20px;">
                <!-- Left: Webhook Credentials -->
                <div style="background:var(--surface-2); padding:18px; border-radius:14px; border:1px solid var(--border-color);">
                    <h4 style="font-size:0.95rem; font-weight:700; color:var(--text-main); margin-bottom:14px;" class="with-icon"><x-icon name="key" /> Endpoint &amp; Kredensial Webhook</h4>

                    <div class="form-group mb-3">
                        <label class="form-label" for="webhookUrlInput" style="font-size:0.8rem;">Payment Notification URL (POST):</label>
                        <div style="display:flex; gap:6px;">
                            <input type="text" id="webhookUrlInput" class="form-control" readonly style="font-family:monospace; font-size:0.8rem; background:var(--card-bg);">
                            <button type="button" class="btn btn-outline btn-sm" onclick="copyToClipboard('webhookUrlInput', 'URL Webhook disalin!')"><x-icon name="copy" /> Salin</button>
                        </div>
                    </div>

                    <div class="form-group mb-3">
                        <label class="form-label" style="font-size:0.8rem;">Header Verifikasi (Webhook Kustom):</label>
                        <input type="text" class="form-control" readonly value="X-Webhook-Secret" style="font-family:monospace; font-size:0.8rem; background:var(--card-bg);">
                    </div>

                    <div class="form-group mb-3">
                        <label class="form-label" for="webhookSecretInput" style="font-size:0.8rem;">Webhook Secret Key:</label>
                        <div style="display:flex; gap:6px;">
                            <input type="password" id="webhookSecretInput" class="form-control" style="font-family:monospace; font-size:0.8rem; background:var(--card-bg);">
                            <button type="button" class="btn btn-outline btn-sm" onclick="toggleSecretVisibility()" aria-label="Tampilkan secret"><x-icon name="eye" /></button>
                            <button type="button" class="btn btn-outline btn-sm" onclick="copyToClipboard('webhookSecretInput', 'Secret disalin!')"><x-icon name="copy" /> Salin</button>
                        </div>
                    </div>

                    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:12px;">
                        <button type="button" class="btn btn-primary btn-sm" onclick="saveCustomSecret()" style="font-size:0.78rem;">
                            <x-icon name="save" /> Simpan Secret
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="regenerateSecretKey()" style="font-size:0.78rem;">
                            <x-icon name="refresh" /> Buat Secret Acak Baru
                        </button>
                    </div>
                </div>

                <!-- Right: Simulator / Direct Tester -->
                <div style="background:var(--tint-success); padding:18px; border-radius:14px; border:1px solid var(--tint-success-border);">
                    <h4 style="font-size:0.95rem; font-weight:700; color:var(--success-text); margin-bottom:14px;" class="with-icon"><x-icon name="flask" /> Simulator / Tester Webhook Manual</h4>
                    <p style="font-size:0.8rem; color:var(--success-text); margin-bottom:12px;">
                        Uji coba kirim sinyal webhook langsung untuk melunasi salah satu pesanan secara otomatis:
                    </p>

                    <div class="form-group mb-3">
                        <label class="form-label" for="testWebhookInvoice" style="font-size:0.8rem;">Nomor Invoice Transaksi:</label>
                        <input type="text" id="testWebhookInvoice" class="form-control" placeholder="Contoh: INV-20261221-..." style="background:var(--card-bg);">
                    </div>

                    <button type="button" class="btn btn-success" style="width:100%; margin-top:6px;" onclick="runWebhookTest()">
                        <x-icon name="send" /> Kirim Sinyal Webhook (Tandai Lunas)
                    </button>

                    <div id="webhookTestResult" style="margin-top:14px; display:none; padding:12px; border-radius:8px; font-family:monospace; font-size:0.75rem; word-break:break-all;"></div>
                </div>
            </div>

            <!-- Bottom: Midtrans Dashboard Notification Setup Guide -->
            <div style="margin-top:20px; padding:16px; background:var(--card-bg); border-radius:12px; border:1px dashed var(--border-strong);">
                <div style="font-weight:700; font-size:0.85rem; color:var(--text-main); margin-bottom:6px;"><x-icon name="smartphone" /> Panduan Integrasi Midtrans Sandbox &amp; Simulator:</div>
                <div style="font-size:0.8rem; color:var(--text-muted); line-height:1.6;">
                    1. <strong>Untuk Pengujian Lokal (localhost):</strong> Buat pesanan QRIS di halaman pelanggan &rarr; salin <em>QR Code Image URL</em> dari struk &rarr; buka <strong>Midtrans QRIS Simulator</strong> &rarr; tempel URL lalu klik <strong>Scan QR &rarr; Pay</strong>. Halaman struk otomatis mengecek status ke Midtrans setiap 4 detik dan langsung berubah <strong>LUNAS</strong>.<br>
                    2. <strong>Untuk Production / Server Publik:</strong> Masuk ke Dashboard Midtrans &rarr; <em>Settings &rarr; Configuration</em> &rarr; isi <strong>Payment Notification URL</strong> dengan <strong><span class="url-span" id="guideWhUrl">/api/webhook/payment</span></strong> agar Midtrans mengirim callback real-time.
                </div>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script>
        const DEFAULT_SAMPLE = @js(\App\Support\QrisHelper::DEFAULT_STATIC_QRIS);
        const qrisSettingsUrl = @js(route('owner.qris.get'));
        const qrisSettingsSaveUrl = @js(route('owner.qris.save'));
        const qrisTestUrl = @js(route('owner.qris.test'));
        const qrisTestStatusBaseUrl = @js(url('/api/owner/qris/test-status'));
        const midtransSettingsUrl = @js(route('owner.midtrans.get'));
        const midtransSettingsSaveUrl = @js(route('owner.midtrans.save'));
        const webhookConfigUrl = @js(route('owner.webhook.config'));
        const webhookSecretUpdateUrl = @js(route('owner.webhook.update'));
        const webhookSecretRegenerateUrl = @js(route('owner.webhook.regenerate'));
        const webhookPaymentUrl = @js(route('webhooks.payment'));

        let currentTestOrderId = null;
        let testStatusTimer = null;

        async function loadQrisSettings() {
            try {
                const res = await fetch(qrisSettingsUrl);
                const data = await res.json();
                if (data.success) {
                    document.getElementById('staticQrisInput').value = data.data.static_payload;
                    displayParsedInfo(data.data.details);
                }
            } catch (e) {
                console.error(e);
            }
        }

        function displayParsedInfo(details) {
            if (!details) return;
            const box = document.getElementById('parsedInfoBox');
            document.getElementById('parsedMerchantName').innerText = details.merchant_name || 'Nusantara Merchant';
            document.getElementById('parsedCity').innerText = details.merchant_city || 'Indonesia';
            document.getElementById('parsedPostal').innerText = details.postal_code || '-';
            box.style.display = 'block';
        }

        async function saveQrisSettings(e) {
            e.preventDefault();
            const payload = document.getElementById('staticQrisInput').value.trim();
            const btn = document.getElementById('btnSaveQris');
            btn.disabled = true;
            btn.innerText = 'Menyimpan...';

            try {
                const res = await fetch(qrisSettingsSaveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ static_payload: payload })
                });
                const data = await res.json();
                if (data.success) {
                    alert(data.message);
                    displayParsedInfo(data.data.details);
                } else {
                    alert('Gagal: ' + data.message);
                }
            } catch (err) {
                alert('Gagal simpan: ' + err.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = icon('save') + ' Simpan Fallback QRIS';
            }
        }

        // ================= MIDTRANS QRIS TESTER JS =================
        async function testGenerateMidtransQris() {
            const amount = document.getElementById('testAmount').value;
            const btn = document.getElementById('btnTestMidtrans');
            const loadingText = document.getElementById('qrLoadingText');
            const cont = document.getElementById('qrOutputContainer');

            if (testStatusTimer) {
                clearInterval(testStatusTimer);
                testStatusTimer = null;
            }

            btn.disabled = true;
            btn.innerText = 'Menghubungi Midtrans...';
            loadingText.style.display = 'block';
            loadingText.innerText = 'Membuat transaksi QRIS ke Midtrans Sandbox...';
            cont.style.display = 'none';

            try {
                const res = await fetch(qrisTestUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ amount, mode: 'midtrans' })
                });
                const data = await res.json();
                if (data.success) {
                    currentTestOrderId = data.data.order_id;
                    loadingText.style.display = 'none';
                    cont.style.display = 'block';
                    document.getElementById('testQrImage').src = data.data.qr_image_url;
                    document.getElementById('testFormattedAmount').innerText = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(data.data.amount);
                    document.getElementById('testOrderId').innerText = data.data.order_id;
                    document.getElementById('testQrCodeUrlInput').value = data.data.qr_code_url || data.data.qr_image_url;
                    document.getElementById('testSimulatorLink').href = data.data.simulator_url || 'https://simulator.sandbox.midtrans.com/v2/qris/index';
                    document.getElementById('testDynamicString').innerText = 'QR String: ' + (data.data.dynamic_payload || '-');
                    updateTestStatusBadge(data.data.transaction_status || 'pending', false);

                    // Auto-poll every 4s while admin tests in Midtrans Simulator
                    testStatusTimer = setInterval(() => checkTestMidtransStatus(true), 4000);
                } else {
                    loadingText.innerText = 'Gagal: ' + (data.message || 'Tidak dapat membuat QRIS Midtrans.');
                }
            } catch (err) {
                loadingText.innerText = 'Error: ' + err.message;
            } finally {
                btn.disabled = false;
                btn.innerHTML = icon('zap') + ' Generate QR Midtrans';
            }
        }

        function updateTestStatusBadge(status, isPaid) {
            const badge = document.getElementById('testTxStatusBadge');
            if (!badge) return;
            if (isPaid) {
                badge.innerText = 'LUNAS (' + status.toUpperCase() + ')';
                badge.style.color = '#059669';
            } else {
                badge.innerText = (status || 'pending').toUpperCase();
                badge.style.color = 'var(--warning-text)';
            }
        }

        async function checkTestMidtransStatus(silent = false) {
            if (!currentTestOrderId) return;
            const btn = document.getElementById('btnCheckTestStatus');
            if (!silent && btn) btn.disabled = true;

            try {
                const res = await fetch(qrisTestStatusBaseUrl + '/' + encodeURIComponent(currentTestOrderId));
                const data = await res.json();
                if (data.success) {
                    const isPaid = Boolean(data.data.is_paid);
                    const status = data.data.transaction_status || 'pending';
                    updateTestStatusBadge(status, isPaid);

                    if (isPaid && testStatusTimer) {
                        clearInterval(testStatusTimer);
                        testStatusTimer = null;
                        if (!silent) alert('Pembayaran Midtrans Simulator BERHASIL terdeteksi (LUNAS / settlement)!');
                    } else if (!silent) {
                        alert('Status transaksi ' + currentTestOrderId + ' saat ini: ' + status.toUpperCase());
                    }
                } else if (!silent) {
                    alert('Gagal cek status: ' + data.message);
                }
            } catch (e) {
                if (!silent) alert('Error: ' + e.message);
            } finally {
                if (!silent && btn) btn.disabled = false;
            }
        }

        function resetDefaultQris() {
            if (confirm('Kembalikan ke string QRIS default?')) {
                document.getElementById('staticQrisInput').value = DEFAULT_SAMPLE;
            }
        }

        // ================= MIDTRANS SETTINGS JS =================
        async function loadMidtransSettings() {
            try {
                const res = await fetch(midtransSettingsUrl);
                const data = await res.json();
                if (data.success) {
                    document.getElementById('midtransKeyNameInput').value = data.data.key_name || 'Capstone Kel 2';
                    document.getElementById('midtransServerKeyInput').value = data.data.server_key || '';
                    document.getElementById('midtransToggle').checked = Boolean(data.data.enabled);
                    updateMidtransBadge(Boolean(data.data.enabled), Boolean(data.data.is_production));
                }
            } catch (e) {
                console.error('Failed to load Midtrans config:', e);
            }
        }

        function updateMidtransBadge(enabled, isProduction) {
            const badge = document.getElementById('midtransStatusBadge');
            if (!badge) return;
            if (!enabled) {
                badge.style.background = '#fee2e2';
                badge.style.color = '#dc2626';
                badge.innerHTML = icon('pause') + ' Disabled';
            } else if (isProduction) {
                badge.style.background = '#d1fae5';
                badge.style.color = '#059669';
                badge.innerHTML = icon('zap') + ' Production Active';
            } else {
                badge.style.background = '#dbeafe';
                badge.style.color = '#1d4ed8';
                badge.innerHTML = icon('flask') + ' Sandbox Active';
            }
        }

        async function saveMidtransSettings() {
            const keyName = document.getElementById('midtransKeyNameInput').value.trim();
            const serverKey = document.getElementById('midtransServerKeyInput').value.trim();
            const enabled = document.getElementById('midtransToggle').checked;
            const resultBox = document.getElementById('midtransSettingsResult');

            if (!serverKey) {
                alert('Masukkan Server Key Midtrans terlebih dahulu');
                return;
            }

            resultBox.style.display = 'block';
            resultBox.style.background = '#eff6ff';
            resultBox.style.border = '1px solid #bfdbfe';
            resultBox.style.color = '#1e40af';
            resultBox.style.padding = '10px 12px';
            resultBox.style.borderRadius = '8px';
            resultBox.innerText = 'Menyimpan konfigurasi Midtrans...';

            try {
                const res = await fetch(midtransSettingsSaveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ key_name: keyName, server_key: serverKey, enabled })
                });
                const data = await res.json();
                if (data.success) {
                    resultBox.style.background = '#ecfdf5';
                    resultBox.style.border = '1px solid #10b981';
                    resultBox.style.color = '#065f46';
                    resultBox.innerHTML = iconText('check-circle', data.message);
                    updateMidtransBadge(Boolean(data.data.enabled), Boolean(data.data.is_production));
                } else {
                    resultBox.style.background = '#fef2f2';
                    resultBox.style.border = '1px solid #f87171';
                    resultBox.style.color = '#991b1b';
                    resultBox.innerHTML = iconText('x-circle', 'Gagal menyimpan: ' + data.message);
                }
            } catch (e) {
                resultBox.innerText = 'Error: ' + e.message;
            }
        }

        async function toggleMidtrans(checkbox) {
            const enabled = checkbox.checked;
            const serverKey = document.getElementById('midtransServerKeyInput').value.trim();
            updateMidtransBadge(enabled, serverKey !== '' && !serverKey.startsWith('SB-'));
            try {
                await fetch(midtransSettingsSaveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ enabled })
                });
            } catch (e) {
                console.error(e);
            }
        }

        function toggleServerKeyVisibility() {
            const input = document.getElementById('midtransServerKeyInput');
            input.type = (input.type === 'password') ? 'text' : 'password';
        }

        // ================= WEBHOOK INTEGRATION JS =================
        async function loadWebhookConfig() {
            try {
                const res = await fetch(webhookConfigUrl);
                const data = await res.json();
                if (data.success) {
                    document.getElementById('webhookUrlInput').value = data.data.webhook_url;
                    document.getElementById('webhookSecretInput').value = data.data.webhook_secret;
                    const guideEl = document.getElementById('guideWhUrl');
                    if (guideEl) guideEl.innerText = data.data.webhook_url;
                }
            } catch (err) {
                console.error('Failed to load webhook config:', err);
            }
        }

        function toggleSecretVisibility() {
            const input = document.getElementById('webhookSecretInput');
            input.type = (input.type === 'password') ? 'text' : 'password';
        }

        function copyToClipboard(elementId, successMsg) {
            const input = document.getElementById(elementId);
            input.select();
            input.setSelectionRange(0, 99999);
            navigator.clipboard.writeText(input.value).then(() => {
                alert(successMsg || 'Disalin ke clipboard!');
            }).catch(() => {
                document.execCommand('copy');
                alert(successMsg || 'Disalin ke clipboard!');
            });
        }

        async function saveCustomSecret() {
            const secret = document.getElementById('webhookSecretInput').value.trim();
            if (secret.length < 8) {
                alert('Secret minimal 8 karakter');
                return;
            }

            try {
                const res = await fetch(webhookSecretUpdateUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ secret })
                });
                const data = await res.json();
                if (data.success) {
                    alert(data.message);
                } else {
                    alert('Gagal: ' + data.message);
                }
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }

        async function regenerateSecretKey() {
            if (!confirm('Apakah Anda yakin ingin membuat Webhook Secret acak baru?')) return;

            try {
                const res = await fetch(webhookSecretRegenerateUrl, { method: 'POST' });
                const data = await res.json();
                if (data.success) {
                    document.getElementById('webhookSecretInput').value = data.data.webhook_secret;
                    alert('Webhook Secret baru berhasil dibuat!');
                }
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }

        async function runWebhookTest() {
            const invoice = document.getElementById('testWebhookInvoice').value.trim();
            const secret = document.getElementById('webhookSecretInput').value.trim();
            const resultBox = document.getElementById('webhookTestResult');

            if (!invoice) {
                alert('Masukkan nomor invoice terlebih dahulu (misal: INV-20261221-...)');
                return;
            }

            resultBox.style.display = 'block';
            resultBox.style.background = '#eff6ff';
            resultBox.style.border = '1px solid #bfdbfe';
            resultBox.style.color = '#1e40af';
            resultBox.innerText = 'Mengirim sinyal webhook POST ke ' + webhookPaymentUrl + '...';

            try {
                const res = await fetch(webhookPaymentUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Webhook-Secret': secret
                    },
                    body: JSON.stringify({
                        invoice_number: invoice,
                        status: 'paid'
                    })
                });

                const data = await res.json();
                if (data.success) {
                    resultBox.style.background = '#ecfdf5';
                    resultBox.style.border = '1px solid #10b981';
                    resultBox.style.color = '#065f46';
                    resultBox.innerHTML = `<strong class="with-icon">${icon('check-circle')} SUKSES (HTTP 200)</strong><br>${data.message}<br><br>Data Response:<br>${JSON.stringify(data.data, null, 2)}`;
                } else {
                    resultBox.style.background = '#fef2f2';
                    resultBox.style.border = '1px solid #f87171';
                    resultBox.style.color = '#991b1b';
                    resultBox.innerHTML = `<strong class="with-icon">${icon('x-circle')} GAGAL (${res.status})</strong><br>${data.message}`;
                }
            } catch (err) {
                resultBox.style.background = '#fef2f2';
                resultBox.style.border = '1px solid #f87171';
                resultBox.style.color = '#991b1b';
                resultBox.innerText = 'Gagal mengirim request: ' + err.message;
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            loadQrisSettings();
            loadWebhookConfig();
            loadMidtransSettings();
        });
    </script>
@endpush
