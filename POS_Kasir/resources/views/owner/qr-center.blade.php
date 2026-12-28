@extends('layouts.app')

@section('title', 'Cetak QR Stand Meja - ' . config('app.name'))

@push('head')
    <style>
        .qr-center-wrap {
            max-width: 1080px;
            margin: 0 auto;
            padding: 0 16px 40px;
        }
        .qr-controls-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-sm);
        }
        .qr-controls-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
            align-items: end;
        }
        .qr-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
            gap: 20px;
        }
        .print-card {
            background: var(--card-bg);
            padding: 26px 22px;
            border-radius: 20px;
            border: 2px dashed var(--accent);
            text-align: center;
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-direction: column;
            align-items: center;
            position: relative;
        }
        .qr-table-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 18px;
            border-radius: 9999px;
            background: var(--primary);
            color: #ffffff;
            font-size: 1.05rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            margin: 6px 0 14px;
        }
        .qr-frame {
            background: #ffffff;
            padding: 14px;
            border-radius: 16px;
            border: 1px solid var(--border-color);
            display: inline-block;
            margin-bottom: 12px;
        }
        .qr-frame img {
            width: 196px;
            height: 196px;
            display: block;
            border-radius: 6px;
        }
        .qr-url-preview {
            font-family: monospace;
            font-size: 0.72rem;
            color: var(--text-muted);
            background: var(--surface-2);
            border: 1px solid var(--border-color);
            padding: 5px 10px;
            border-radius: 8px;
            word-break: break-all;
            max-width: 100%;
            margin-bottom: 12px;
        }
        .qr-card-actions {
            display: flex;
            gap: 6px;
            width: 100%;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px dashed var(--border-color);
        }
        .qr-card-actions .btn {
            flex: 1;
            justify-content: center;
            font-size: 0.75rem;
            padding: 6px 8px;
        }
        .qr-remove-btn {
            position: absolute;
            top: 12px;
            right: 12px;
            width: 28px;
            height: 28px;
            border-radius: 9999px;
            border: 1px solid var(--border-color);
            background: var(--surface-2);
            color: var(--text-muted);
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .qr-remove-btn:hover {
            color: var(--danger-text);
            border-color: var(--danger-text);
        }
        @media print {
            .no-print, .navbar, .qr-card-actions, .qr-remove-btn { display: none !important; }
            body { background: #ffffff !important; padding: 0 !important; }
            .qr-center-wrap { max-width: 100% !important; padding: 0 !important; }
            .qr-cards-grid {
                display: grid !important;
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 16px !important;
            }
            .print-card {
                box-shadow: none !important;
                border: 2px solid #000000 !important;
                background: #ffffff !important;
                color: #000000 !important;
                break-inside: avoid;
                page-break-inside: avoid;
                padding: 20px 16px !important;
            }
        }
    </style>
@endpush

@section('content')
    <div class="no-print">
        @include('owner.partials.navbar', [
            'current' => 'qr-center',
            'title' => 'Cetak QR Meja',
        ])
    </div>

    <main class="qr-center-wrap">
        <!-- Generator Controls (Screen Only) -->
        <section class="qr-controls-card no-print">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div>
                    <h2 style="font-size:1.15rem; font-weight:800; color:var(--text-main); margin:0;" class="with-icon">
                        <x-icon name="qr-code" /> Generator QR Meja Otomatis (Auto-Link Nomor Meja)
                    </h2>
                    <p style="font-size:0.82rem; color:var(--text-muted); margin-top:4px;">
                        Setiap QR diarahkan ke <code>/?meja=NOMOR</code>. Saat pelanggan scan pakai kamera HP, nomor meja langsung terisi otomatis di halaman Checkout.
                    </p>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                    <span id="qrSyncStatus" style="font-size:0.75rem; font-weight:700; color:var(--success-text); background:var(--tint-success); border:1px solid var(--tint-success-border); padding:5px 10px; border-radius:9999px;">
                        <x-icon name="check-circle" /> Tersinkron ke Checkout
                    </span>
                    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">
                        <x-icon name="printer" /> Cetak Semua QR (<span id="qrCountLabel">{{ count($tables) }}</span>)
                    </button>
                </div>
            </div>

            <!-- Base URL Setting -->
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" for="qrBaseUrlInput" style="font-size:0.8rem;">Alamat Website / Domain Tujuan (saat di-scan HP):</label>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <input type="url" id="qrBaseUrlInput" class="form-control" value="{{ $menuUrl }}" placeholder="https://tamanteras.id atau http://192.168.1.10:8000" style="flex:1; min-width:240px; font-family:monospace; font-size:0.82rem;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="applyBaseUrl()">
                        <x-icon name="refresh" /> Terapkan URL
                    </button>
                </div>
                <small class="form-hint">Tips: Untuk uji scan dari HP dalam 1 Wi-Fi lokal, ganti <code>localhost</code> dengan IP LAN komputer Anda (misal <code>http://192.168.1.5:8000</code>) atau domain publik.</small>
            </div>

            <div class="qr-controls-grid">
                <!-- Batch Generator -->
                <div style="display:grid; grid-template-columns: 90px 1fr 1fr; gap:8px;">
                    <div>
                        <label class="form-label" for="batchPrefix" style="font-size:0.78rem;">Prefix</label>
                        <input type="text" id="batchPrefix" class="form-control" placeholder="A / -" maxlength="5">
                    </div>
                    <div>
                        <label class="form-label" for="batchStart" style="font-size:0.78rem;">Dari Meja</label>
                        <input type="number" id="batchStart" class="form-control" value="1" min="1" max="999">
                    </div>
                    <div>
                        <label class="form-label" for="batchEnd" style="font-size:0.78rem;">Sampai</label>
                        <input type="number" id="batchEnd" class="form-control" value="6" min="1" max="999">
                    </div>
                </div>
                <div>
                    <button type="button" class="btn btn-success" style="width:100%;" onclick="generateBatchTables()">
                        <x-icon name="zap" /> Generate Rentang Meja
                    </button>
                </div>

                <!-- Add Single Custom Table -->
                <div style="display:flex; gap:8px;">
                    <input type="text" id="customTableInput" class="form-control" placeholder="Tambah meja kustom (mis. A3 / VIP-1)" maxlength="10"
                           onkeydown="if(event.key==='Enter'){event.preventDefault(); addCustomTable();}">
                    <button type="button" class="btn btn-outline" onclick="addCustomTable()" style="white-space:nowrap;">
                        <x-icon name="plus" /> Tambah
                    </button>
                </div>
            </div>
        </section>

        <!-- Printable Per-Table QR Cards Grid -->
        <section id="qrTablesGrid" class="qr-cards-grid"></section>
    </main>
@endsection

@push('scripts')
    <script>
        const DEFAULT_BASE_URL = @js($menuUrl);
        const INITIAL_TABLES = @js($tables);
        const SAVE_TABLES_URL = @js(route('owner.qr-center.tables.save'));
        const APP_NAME = @js(config('app.name'));
        const STORAGE_BASE_URL_KEY = 'taman_qr_center_base_url';

        let tablesList = Array.isArray(INITIAL_TABLES) && INITIAL_TABLES.length ? [...INITIAL_TABLES] : ['1', '2', '3', '4', '5', '6'];
        let activeBaseUrl = DEFAULT_BASE_URL;

        function setSyncBadge(state, text) {
            const el = document.getElementById('qrSyncStatus');
            if (!el) return;
            if (state === 'saving') {
                el.style.color = 'var(--info-text)';
                el.style.background = 'var(--tint-info)';
                el.style.borderColor = 'var(--tint-info-border)';
                el.innerHTML = icon('refresh') + ' ' + text;
            } else if (state === 'error') {
                el.style.color = 'var(--danger-text)';
                el.style.background = 'var(--tint-danger)';
                el.style.borderColor = 'var(--tint-danger-border)';
                el.innerHTML = icon('alert-triangle') + ' ' + text;
            } else {
                el.style.color = 'var(--success-text)';
                el.style.background = 'var(--tint-success)';
                el.style.borderColor = 'var(--tint-success-border)';
                el.innerHTML = icon('check-circle') + ' ' + text;
            }
        }

        function normalizeTableCode(raw) {
            return String(raw || '').trim().toUpperCase().replace(/[^A-Z0-9\- ]/g, '').replace(/\s+/g, ' ').slice(0, 10);
        }

        function buildTableUrl(tableCode) {
            const base = (activeBaseUrl || DEFAULT_BASE_URL).replace(/\/+$/, '');
            return `${base}/?meja=${encodeURIComponent(tableCode)}`;
        }

        function buildQrImgUrl(targetUrl) {
            return `https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=6&data=${encodeURIComponent(targetUrl)}`;
        }

        function saveBaseUrlLocal() {
            try {
                localStorage.setItem(STORAGE_BASE_URL_KEY, activeBaseUrl);
            } catch (e) {}
        }

        async function persistTablesToServer() {
            setSyncBadge('saving', 'Menyimpan ke database...');
            try {
                const res = await fetch(SAVE_TABLES_URL, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ tables: tablesList }),
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    tablesList = data.data.tables || tablesList;
                    renderTableQrCards();
                    setSyncBadge('saved', 'Tersimpan & sinkron ke Checkout');
                } else {
                    setSyncBadge('error', data.message || 'Gagal menyimpan daftar meja');
                }
            } catch (e) {
                setSyncBadge('error', 'Koneksi gagal saat menyimpan meja');
            }
        }

        function loadQrState() {
            try {
                const savedUrl = localStorage.getItem(STORAGE_BASE_URL_KEY);
                if (savedUrl && /^https?:\/\//i.test(savedUrl)) {
                    activeBaseUrl = savedUrl.replace(/\/+$/, '');
                    const input = document.getElementById('qrBaseUrlInput');
                    if (input) input.value = activeBaseUrl;
                }
            } catch (e) {}
        }

        function applyBaseUrl() {
            const input = document.getElementById('qrBaseUrlInput');
            const val = (input?.value || '').trim().replace(/\/+$/, '');
            if (!/^https?:\/\/.+/i.test(val)) {
                alert('URL harus diawali http:// atau https://');
                return;
            }
            activeBaseUrl = val;
            saveBaseUrlLocal();
            renderTableQrCards();
        }

        function generateBatchTables() {
            const prefix = (document.getElementById('batchPrefix')?.value || '').trim().toUpperCase().replace(/[^A-Z0-9\-]/g, '');
            const start = parseInt(document.getElementById('batchStart')?.value || '1', 10);
            const end = parseInt(document.getElementById('batchEnd')?.value || '6', 10);

            if (isNaN(start) || isNaN(end) || start < 1 || end < start) {
                alert('Rentang nomor meja tidak valid.');
                return;
            }
            if ((end - start + 1) > 50) {
                alert('Maksimal generate 50 meja sekaligus agar halaman tetap ringan.');
                return;
            }

            const next = [];
            for (let n = start; n <= end; n++) {
                const code = normalizeTableCode(prefix + n);
                if (code) next.push(code);
            }
            tablesList = next;
            renderTableQrCards();
            persistTablesToServer();
        }

        function addCustomTable() {
            const input = document.getElementById('customTableInput');
            const code = normalizeTableCode(input?.value || '');
            if (!code) {
                alert('Masukkan nomor meja yang valid (huruf/angka, maks 10 karakter).');
                return;
            }
            if (!tablesList.includes(code)) {
                tablesList.push(code);
                renderTableQrCards();
                persistTablesToServer();
            }
            if (input) input.value = '';
        }

        function removeTableQr(code) {
            if (tablesList.length <= 1) {
                alert('Minimal harus ada 1 meja aktif.');
                return;
            }
            tablesList = tablesList.filter(t => t !== code);
            renderTableQrCards();
            persistTablesToServer();
        }

        function copyTableLink(url, btn) {
            const done = () => {
                if (!btn) return;
                const old = btn.innerHTML;
                btn.innerHTML = icon('check-circle') + ' Tersalin';
                setTimeout(() => { btn.innerHTML = old; }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done).catch(() => done());
            } else {
                done();
            }
        }

        function escapeAttr(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function renderTableQrCards() {
            const grid = document.getElementById('qrTablesGrid');
            const countEl = document.getElementById('qrCountLabel');
            if (countEl) countEl.innerText = String(tablesList.length);
            if (!grid) return;

            grid.innerHTML = tablesList.map(tableCode => {
                const targetUrl = buildTableUrl(tableCode);
                const qrSrc = buildQrImgUrl(targetUrl);
                const safeCode = escapeAttr(tableCode);
                const safeUrl = escapeAttr(targetUrl);

                return `
                    <article class="print-card">
                        <button type="button" class="qr-remove-btn no-print" onclick="removeTableQr('${safeCode}')" title="Hapus Meja ${safeCode}" aria-label="Hapus Meja ${safeCode}">
                            ${icon('x')}
                        </button>

                        <div style="font-size:0.78rem; font-weight:800; letter-spacing:0.08em; text-transform:uppercase; color:var(--text-muted);">
                            ${escapeAttr(APP_NAME)}
                        </div>
                        <div class="qr-table-pill">
                            ${icon('map-pin')} MEJA ${safeCode}
                        </div>

                        <div class="qr-frame">
                            <img src="${qrSrc}" alt="QR Self-Order Meja ${safeCode}" loading="lazy">
                        </div>

                        <div style="background:var(--tint-info); padding:8px 14px; border-radius:10px; margin-bottom:10px; font-size:0.78rem; color:var(--info-text); font-weight:700; width:100%;">
                            ${icon('soup')} Makanan &bull; ${icon('cup-soda')} Minuman &bull; ${icon('qr-code')} QRIS &amp; Tunai
                        </div>

                        <div style="font-size:0.76rem; color:var(--text-muted); line-height:1.55;">
                            1. Scan QR dengan Kamera HP<br>
                            2. Nomor <strong>Meja ${safeCode}</strong> terisi otomatis<br>
                            3. Pilih menu &amp; selesaikan pembayaran
                        </div>

                        <div class="qr-url-preview no-print" style="margin-top:10px; margin-bottom:0;">
                            ${safeUrl}
                        </div>

                        <div class="qr-card-actions no-print">
                            <a href="${safeUrl}" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                                ${icon('external-link')} Uji Link
                            </a>
                            <button type="button" class="btn btn-outline btn-sm" onclick="copyTableLink('${safeUrl}', this)">
                                ${icon('copy')} Salin Link
                            </button>
                        </div>
                    </article>
                `;
            }).join('');
        }

        document.addEventListener('DOMContentLoaded', () => {
            loadQrState();
            renderTableQrCards();
        });
    </script>
@endpush
