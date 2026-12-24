{{-- Partial Rekap Kas Shift — HANYA untuk Admin/Kasir --}}
@php
    $showHistoryLink = $showHistoryLink ?? false;
@endphp

<section class="card p-3 mb-4" id="cashShiftCard" aria-label="Rekap Kas Shift">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <div style="display:flex; align-items:center; gap:10px; min-width:0;">
            <div style="width:36px; height:36px; border-radius:9px; background:var(--primary-light); color:var(--primary-text); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="2" y="6" width="20" height="12" rx="2"/>
                    <circle cx="12" cy="12" r="2.5"/>
                    <path d="M6 12h.01M18 12h.01"/>
                </svg>
            </div>
            <div style="min-width:0;">
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span style="font-weight:800; font-size:0.95rem; color:var(--text-main);">Rekap Kas Shift</span>
                    <span id="shiftStatusBadge" class="brand-badge" style="background:var(--surface-2); color:var(--text-muted);">Memuat…</span>
                </div>
                <div id="shiftMetaText" style="font-size:0.78rem; color:var(--text-muted); margin-top:2px;">Memeriksa status shift kasir…</div>
            </div>
        </div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            @if ($showHistoryLink)
                <a href="{{ route('owner.shift') }}" class="btn btn-outline btn-sm">Riwayat Shift</a>
            @endif
            <button type="button" id="btnOpenShift" class="btn btn-primary btn-sm" style="display:none;" onclick="openShiftModal()">Buka Shift</button>
            <button type="button" id="btnCloseShift" class="btn btn-danger btn-sm" style="display:none;" onclick="openCloseShiftModal()">Tutup Shift</button>
        </div>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px;">
        <div class="kpi-card" style="padding:12px 14px; border-left:3px solid var(--primary); margin:0;">
            <div class="kpi-label">MODAL AWAL</div>
            <div id="shiftOpeningAmount" class="kpi-val" style="font-size:1.15rem; color:var(--text-main);">Rp 0</div>
        </div>
        <div class="kpi-card" style="padding:12px 14px; border-left:3px solid var(--success); margin:0;">
            <div class="kpi-label">PEMASUKAN TUNAI</div>
            <div id="shiftCashSales" class="kpi-val" style="font-size:1.15rem; color:var(--success-text);">Rp 0</div>
            <div id="shiftCashCount" style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">0 transaksi tunai</div>
        </div>
        <div class="kpi-card" style="padding:12px 14px; border-left:3px solid var(--warning); margin:0;">
            <div class="kpi-label">ESTIMASI UANG LACI</div>
            <div id="shiftExpectedAmount" class="kpi-val" style="font-size:1.15rem; color:var(--primary-text);">Rp 0</div>
            <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">Modal + tunai lunas</div>
        </div>
        <div class="kpi-card" id="shiftClosingCard" style="padding:12px 14px; border-left:3px solid var(--border-strong); margin:0; display:none;">
            <div class="kpi-label">UANG FISIK AKTUAL</div>
            <div id="shiftClosingAmount" class="kpi-val" style="font-size:1.15rem; color:var(--text-main);">Rp 0</div>
        </div>
        <div class="kpi-card" id="shiftDiscrepancyCard" style="padding:12px 14px; border-left:3px solid var(--border-strong); margin:0; display:none;">
            <div class="kpi-label">SELISIH KAS</div>
            <div id="shiftDiscrepancy" class="kpi-val" style="font-size:1.15rem; color:var(--text-main);">Rp 0</div>
            <div id="shiftDiscrepancyLabel" style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">Aktual − estimasi</div>
        </div>
    </div>
</section>

<!-- Modal Buka Shift -->
<div class="modal-overlay" id="openShiftModal" onclick="if (event.target === this) closeOpenShiftModal()">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="openShiftModalTitle">
        <div class="modal-sheet-handle"></div>
        <div class="modal-header">
            <div>
                <h3 id="openShiftModalTitle" style="font-size:1.15rem; font-weight:800; color:var(--text-main);">Buka Shift Kasir</h3>
                <p style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">Masukkan modal awal kas yang tersedia di laci kasir.</p>
            </div>
            <button type="button" class="btn btn-outline modal-close-btn" onclick="closeOpenShiftModal()" aria-label="Tutup">&times;</button>
        </div>
        <form onsubmit="submitOpenShift(event)">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="shiftOpeningInput">Modal Awal Kasir</label>
                    <div class="cash-input-wrap">
                        <span>Rp</span>
                        <input type="text" id="shiftOpeningInput" class="form-control" inputmode="numeric" autocomplete="off" placeholder="0" oninput="onShiftOpeningInput(this)">
                    </div>
                </div>
                <div class="cash-quick-buttons">
                    <button type="button" class="btn btn-outline btn-sm" onclick="setShiftOpeningAmount(0)">Rp 0</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="setShiftOpeningAmount(100000)">Rp 100.000</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="setShiftOpeningAmount(200000)">Rp 200.000</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="setShiftOpeningAmount(500000)">Rp 500.000</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="setShiftOpeningAmount(1000000)">Rp 1.000.000</button>
                </div>
                <div id="openShiftError" style="display:none; font-size:0.82rem; color:var(--danger-text); background:var(--tint-danger); padding:8px 12px; border-radius:8px; margin-top:6px;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeOpenShiftModal()">Batal</button>
                <button type="submit" id="btnSubmitOpenShift" class="btn btn-primary">Buka Shift</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tutup Shift -->
<div class="modal-overlay" id="closeShiftModal" onclick="if (event.target === this) closeCloseShiftModal()">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="closeShiftModalTitle">
        <div class="modal-sheet-handle"></div>
        <div class="modal-header">
            <div>
                <h3 id="closeShiftModalTitle" style="font-size:1.15rem; font-weight:800; color:var(--text-main);">Tutup Shift Kasir</h3>
                <p id="closeShiftModalMeta" style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">Hitung fisik uang tunai di laci kasir.</p>
            </div>
            <button type="button" class="btn btn-outline modal-close-btn" onclick="closeCloseShiftModal()" aria-label="Tutup">&times;</button>
        </div>
        <form onsubmit="submitCloseShift(event)">
            <div class="modal-body">
                <div style="display:flex; flex-direction:column; gap:6px; padding:12px 14px; background:var(--surface-2); border-radius:12px; margin-bottom:14px; font-size:0.88rem;">
                    <div style="display:flex; justify-content:space-between; color:var(--text-muted);">
                        <span>Modal Awal</span>
                        <strong id="closeShiftOpening" style="color:var(--text-main);">Rp 0</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; color:var(--text-muted);">
                        <span>Total Pemasukan Tunai</span>
                        <strong id="closeShiftCashSales" style="color:var(--success-text);">Rp 0</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; padding-top:6px; border-top:1px dashed var(--border-strong); color:var(--text-main); font-weight:800;">
                        <span>Seharusnya Tersedia</span>
                        <strong id="closeShiftExpected">Rp 0</strong>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="shiftClosingInput">Uang Fisik Aktual di Laci</label>
                    <div class="cash-input-wrap">
                        <span>Rp</span>
                        <input type="text" id="shiftClosingInput" class="form-control" inputmode="numeric" autocomplete="off" placeholder="0" oninput="onShiftClosingInput(this)">
                    </div>
                </div>
                <div class="cash-quick-buttons">
                    <button type="button" class="btn btn-outline btn-sm" onclick="setShiftClosingExpected()">Sesuai Estimasi</button>
                </div>
                <div id="shiftDiscrepancyPreviewBox" class="cash-change-box">
                    <span id="shiftDiscrepancyPreviewLabel">Selisih Kas</span>
                    <strong id="shiftDiscrepancyPreview">Rp 0</strong>
                </div>
                <div id="closeShiftError" style="display:none; font-size:0.82rem; color:var(--danger-text); background:var(--tint-danger); padding:8px 12px; border-radius:8px; margin-top:10px;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeCloseShiftModal()">Batal</button>
                <button type="submit" id="btnSubmitCloseShift" class="btn btn-danger" disabled>Tutup Shift</button>
            </div>
        </form>
    </div>
</div>
