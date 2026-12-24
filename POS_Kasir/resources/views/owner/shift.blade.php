@extends('layouts.app')

@section('title', 'Rekap Kas Shift - ' . config('app.name'))

@section('content')
    @include('owner.partials.navbar', [
        'current'    => 'shift',
        'title'      => 'Rekap Kas Shift',
        'scopeBadge' => $scopeBadge,
    ])

    <main class="container">
        <div class="owner-welcome-card">
            <div>
                <div style="font-size:1.15rem; font-weight:800; color:var(--text-main);">Rekap Kas Shift</div>
                <div style="font-size:0.82rem; color:var(--text-muted); margin-top:3px; font-weight:500;">
                    Kelola buka/tutup kasir dan verifikasi uang fisik tunai di laci.
                </div>
            </div>
            <button type="button" class="btn btn-outline btn-sm" onclick="loadShiftStatus(); loadShiftHistory();">Muat Ulang</button>
        </div>

        @include('owner.partials.cash-shift', ['showHistoryLink' => false])

        <section class="card p-3">
            <style>
                .shift-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; min-width: 780px; }
                .shift-table th {
                    text-align: left;
                    padding: 10px 12px;
                    font-size: 0.7rem;
                    font-weight: 700;
                    letter-spacing: 0.05em;
                    text-transform: uppercase;
                    color: var(--text-muted);
                    background: var(--surface-2);
                    border-bottom: 1px solid var(--border-color);
                    white-space: nowrap;
                }
                .shift-table td {
                    padding: 11px 12px;
                    border-bottom: 1px solid var(--border-color);
                    color: var(--text-main);
                    vertical-align: middle;
                    white-space: nowrap;
                }
                .shift-table tbody tr:last-child td { border-bottom: none; }
            </style>
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px; gap:10px;">
                <h2 style="font-size:1rem; font-weight:800; color:var(--text-main); margin:0;">Riwayat Shift Kasir</h2>
                <span style="font-size:0.75rem; color:var(--text-muted);">30 shift terakhir</span>
            </div>
            <div class="table-responsive">
                <table class="shift-table">
                    <thead>
                        <tr>
                            <th>Waktu Buka</th>
                            <th>Kasir</th>
                            <th style="text-align:right;">Modal Awal</th>
                            <th style="text-align:right;">Pemasukan Tunai</th>
                            <th style="text-align:right;">Estimasi Laci</th>
                            <th style="text-align:right;">Uang Fisik</th>
                            <th style="text-align:right;">Selisih Kas</th>
                            <th>Waktu Tutup</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="shiftHistoryBody">
                        <tr>
                            <td colspan="9" style="text-align:center; padding:24px; color:var(--text-muted);">Memuat riwayat shift…</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset_versioned('assets/js/cash-shift.js') }}"></script>
@endpush
