(function () {
    let shiftState = {
        status: 'none',
        active_shift: null,
        latest_closed_shift: null,
    };
    let shiftStatusLoaded = false;
    let shiftHistoryBound = false;

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function postHeaders() {
        const headers = {
            'Content-Type': 'application/json',
            Accept: 'application/json',
        };
        const token = getCsrfToken();
        if (token) headers['X-CSRF-TOKEN'] = token;
        return headers;
    }

    const endpoints = {
        current: '/api/owner/shift/current',
        history: '/api/owner/shift/history',
        open: '/api/owner/shift/open',
        close: '/api/owner/shift/close',
    };

    function formatIdr(value) {
        const num = Number(value) || 0;
        const formatted = new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0,
            maximumFractionDigits: 2,
        }).format(Math.abs(num));
        return num < 0 ? '-' + formatted : formatted;
    }

    function parseNominal(raw) {
        const digits = String(raw ?? '').replace(/\D/g, '');
        return digits === '' ? null : Number(digits);
    }

    function esc(text) {
        return String(text ?? '').replace(/[&<>"']/g, (c) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        })[c]);
    }

    function notify(message, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type || 'success');
            return;
        }
        const el = document.createElement('div');
        el.textContent = message;
        el.style.cssText = 'position:fixed;bottom:20px;left:50%;transform:translateX(-50%);z-index:9999;padding:10px 18px;border-radius:10px;font-weight:700;font-size:0.85rem;color:#fff;background:' + (type === 'error' ? '#ad3e39' : '#25382d') + ';box-shadow:0 10px 25px rgba(0,0,0,.2);';
        document.body.appendChild(el);
        setTimeout(() => el.remove(), 3200);
    }

    function extractError(result, fallback) {
        if (result && result.errors) {
            const first = Object.values(result.errors).flat()[0];
            if (first) return first;
        }
        return (result && result.message) ? result.message : fallback;
    }

    function renderShiftCard() {
        const badge = document.getElementById('shiftStatusBadge');
        if (!badge) return;

        const meta = document.getElementById('shiftMetaText');
        const btnOpen = document.getElementById('btnOpenShift');
        const btnClose = document.getElementById('btnCloseShift');
        const openingEl = document.getElementById('shiftOpeningAmount');
        const cashEl = document.getElementById('shiftCashSales');
        const countEl = document.getElementById('shiftCashCount');
        const expectedEl = document.getElementById('shiftExpectedAmount');
        const closingCard = document.getElementById('shiftClosingCard');
        const closingEl = document.getElementById('shiftClosingAmount');
        const discCard = document.getElementById('shiftDiscrepancyCard');
        const discEl = document.getElementById('shiftDiscrepancy');
        const discLabel = document.getElementById('shiftDiscrepancyLabel');

        if (shiftState.status === 'open' && shiftState.active_shift) {
            const s = shiftState.active_shift;
            badge.textContent = 'Sedang Berjalan';
            badge.style.background = 'var(--tint-success)';
            badge.style.color = 'var(--success-text)';
            meta.textContent = `Dibuka oleh ${s.cashier_name} pada ${s.opened_at_label || '-'}`;

            btnOpen.style.display = 'none';
            btnClose.style.display = '';

            openingEl.textContent = formatIdr(s.opening_amount);
            cashEl.textContent = formatIdr(s.total_cash_sales);
            countEl.textContent = `${s.cash_sales_count || 0} transaksi tunai lunas`;
            expectedEl.textContent = formatIdr(s.expected_amount);

            closingCard.style.display = 'none';
            discCard.style.display = 'none';
            return;
        }

        if (shiftState.status === 'closed' && shiftState.latest_closed_shift) {
            const s = shiftState.latest_closed_shift;
            const diff = Number(s.discrepancy) || 0;
            badge.textContent = 'Sudah Ditutup';
            badge.style.background = 'var(--tint-warning)';
            badge.style.color = 'var(--warning-text)';
            meta.textContent = `Shift terakhir: ${s.opened_at_label || '-'} s/d ${s.closed_at_label || '-'}. Buka shift baru untuk menerima pembayaran tunai.`;

            btnOpen.style.display = '';
            btnClose.style.display = 'none';

            openingEl.textContent = formatIdr(s.opening_amount);
            cashEl.textContent = formatIdr(s.total_cash_sales);
            countEl.textContent = `${s.cash_sales_count || 0} transaksi tunai lunas`;
            expectedEl.textContent = formatIdr(s.expected_amount);

            closingCard.style.display = '';
            closingEl.textContent = formatIdr(s.closing_amount);

            discCard.style.display = '';
            discEl.textContent = (diff > 0 ? '+' : '') + formatIdr(diff);
            if (diff < 0) {
                discCard.style.borderLeftColor = 'var(--danger)';
                discEl.style.color = 'var(--danger-text)';
                discLabel.textContent = 'Kas kurang';
            } else if (diff > 0) {
                discCard.style.borderLeftColor = 'var(--success)';
                discEl.style.color = 'var(--success-text)';
                discLabel.textContent = 'Kas lebih';
            } else {
                discCard.style.borderLeftColor = 'var(--success)';
                discEl.style.color = 'var(--success-text)';
                discLabel.textContent = 'Pas / sesuai';
            }
            return;
        }

        badge.textContent = 'Belum Dibuka';
        badge.style.background = 'var(--surface-2)';
        badge.style.color = 'var(--text-muted)';
        meta.textContent = 'Buka shift terlebih dahulu sebelum menerima pembayaran tunai.';

        btnOpen.style.display = '';
        btnClose.style.display = 'none';

        openingEl.textContent = formatIdr(0);
        cashEl.textContent = formatIdr(0);
        countEl.textContent = '0 transaksi tunai';
        expectedEl.textContent = formatIdr(0);
        closingCard.style.display = 'none';
        discCard.style.display = 'none';
    }

    async function loadShiftStatus() {
        if (!document.getElementById('cashShiftCard')) return;
        try {
            const res = await fetch(endpoints.current, { headers: { Accept: 'application/json' } });
            const json = await res.json();
            if (!res.ok || !json.success) return;
            shiftState = json.data;
            shiftStatusLoaded = true;
            renderShiftCard();
        } catch (e) {
            console.error('loadShiftStatus error:', e);
        }
    }

    async function loadShiftHistory() {
        const tbody = document.getElementById('shiftHistoryBody');
        if (!tbody) return;
        try {
            const res = await fetch(endpoints.history, { headers: { Accept: 'application/json' } });
            const json = await res.json();
            if (!res.ok || !json.success) {
                tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:24px; color:var(--danger-text);">Gagal memuat riwayat shift.</td></tr>';
                return;
            }
            const rows = json.data.shifts || [];
            if (!rows.length) {
                tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:28px; color:var(--text-muted);">Belum ada riwayat shift kasir.</td></tr>';
                return;
            }
            tbody.innerHTML = rows.map((s) => {
                const isOpen = s.status === 'open';
                const diff = s.discrepancy === null ? null : Number(s.discrepancy);
                const badge = isOpen
                    ? '<span class="brand-badge" style="background:var(--tint-success); color:var(--success-text);">Sedang Berjalan</span>'
                    : '<span class="brand-badge" style="background:var(--surface-2); color:var(--text-muted);">Sudah Ditutup</span>';
                const diffHtml = diff === null
                    ? '<span style="color:var(--text-muted);">—</span>'
                    : `<strong style="color:${diff < 0 ? 'var(--danger-text)' : 'var(--success-text)'};">${diff > 0 ? '+' : ''}${formatIdr(diff)}</strong>`;
                return `
                    <tr>
                        <td>${esc(s.opened_at_label || '-')}</td>
                        <td>${esc(s.cashier_name || '-')}</td>
                        <td style="text-align:right; font-variant-numeric:tabular-nums;">${formatIdr(s.opening_amount)}</td>
                        <td style="text-align:right; font-variant-numeric:tabular-nums; color:var(--success-text); font-weight:700;">${formatIdr(s.total_cash_sales)}<div style="font-size:0.7rem; font-weight:500; color:var(--text-muted);">${s.cash_sales_count || 0} trx</div></td>
                        <td style="text-align:right; font-variant-numeric:tabular-nums; font-weight:700;">${formatIdr(s.expected_amount)}</td>
                        <td style="text-align:right; font-variant-numeric:tabular-nums;">${s.closing_amount === null ? '—' : formatIdr(s.closing_amount)}</td>
                        <td style="text-align:right; font-variant-numeric:tabular-nums;">${diffHtml}</td>
                        <td>${esc(s.closed_at_label || '—')}</td>
                        <td>${badge}</td>
                    </tr>
                `;
            }).join('');
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding:24px; color:var(--danger-text);">Terjadi kesalahan jaringan.</td></tr>';
        }
    }

    function openShiftModal() {
        const modal = document.getElementById('openShiftModal');
        if (!modal) return;
        const input = document.getElementById('shiftOpeningInput');
        const err = document.getElementById('openShiftError');
        input.value = '0';
        err.style.display = 'none';
        err.textContent = '';
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        setTimeout(() => { input.focus(); input.select(); }, 50);
    }

    function closeOpenShiftModal() {
        const modal = document.getElementById('openShiftModal');
        if (!modal) return;
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }

    function onShiftOpeningInput(input) {
        const val = parseNominal(input.value);
        input.value = val === null ? '' : val.toLocaleString('id-ID');
    }

    function setShiftOpeningAmount(amount) {
        const input = document.getElementById('shiftOpeningInput');
        if (!input) return;
        input.value = Number(amount).toLocaleString('id-ID');
    }

    async function submitOpenShift(e) {
        e.preventDefault();
        const input = document.getElementById('shiftOpeningInput');
        const err = document.getElementById('openShiftError');
        const btn = document.getElementById('btnSubmitOpenShift');
        const amount = parseNominal(input.value);

        err.style.display = 'none';
        if (amount === null || amount < 0) {
            err.textContent = 'Masukkan nominal modal awal yang valid (minimal Rp 0).';
            err.style.display = '';
            return;
        }

        btn.disabled = true;
        try {
            const res = await fetch(endpoints.open, {
                method: 'POST',
                headers: postHeaders(),
                body: JSON.stringify({ opening_amount: amount }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                err.textContent = extractError(json, 'Gagal membuka shift kasir.');
                err.style.display = '';
                return;
            }
            closeOpenShiftModal();
            notify(json.message || 'Shift kasir berhasil dibuka.');
            await loadShiftStatus();
            await loadShiftHistory();
        } catch (ex) {
            err.textContent = 'Gagal terhubung ke server.';
            err.style.display = '';
        } finally {
            btn.disabled = false;
        }
    }

    function openCloseShiftModal() {
        const modal = document.getElementById('closeShiftModal');
        if (!modal || !shiftState.active_shift) return;
        const s = shiftState.active_shift;

        document.getElementById('closeShiftModalMeta').textContent =
            `Kasir: ${s.cashier_name} • Dibuka ${s.opened_at_label || '-'}`;
        document.getElementById('closeShiftOpening').textContent = formatIdr(s.opening_amount);
        document.getElementById('closeShiftCashSales').textContent = formatIdr(s.total_cash_sales);
        document.getElementById('closeShiftExpected').textContent = formatIdr(s.expected_amount);

        const input = document.getElementById('shiftClosingInput');
        input.value = '';
        const err = document.getElementById('closeShiftError');
        err.style.display = 'none';
        err.textContent = '';

        updateDiscrepancyPreview();
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        setTimeout(() => input.focus(), 50);
    }

    function closeCloseShiftModal() {
        const modal = document.getElementById('closeShiftModal');
        if (!modal) return;
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }

    function onShiftClosingInput(input) {
        const val = parseNominal(input.value);
        input.value = val === null ? '' : val.toLocaleString('id-ID');
        updateDiscrepancyPreview();
    }

    function setShiftClosingExpected() {
        if (!shiftState.active_shift) return;
        const expected = Math.round(Number(shiftState.active_shift.expected_amount) || 0);
        document.getElementById('shiftClosingInput').value = expected.toLocaleString('id-ID');
        updateDiscrepancyPreview();
    }

    function updateDiscrepancyPreview() {
        const box = document.getElementById('shiftDiscrepancyPreviewBox');
        const label = document.getElementById('shiftDiscrepancyPreviewLabel');
        const valEl = document.getElementById('shiftDiscrepancyPreview');
        const btn = document.getElementById('btnSubmitCloseShift');
        if (!box || !shiftState.active_shift) return;

        const actual = parseNominal(document.getElementById('shiftClosingInput').value);
        const expected = Number(shiftState.active_shift.expected_amount) || 0;

        box.classList.remove('is-ok', 'is-short');
        if (actual === null) {
            label.textContent = 'Selisih Kas';
            valEl.textContent = '—';
            btn.disabled = true;
            return;
        }

        const diff = Math.round((actual - expected) * 100) / 100;
        btn.disabled = false;
        valEl.textContent = (diff > 0 ? '+' : '') + formatIdr(diff);

        if (diff < 0) {
            label.textContent = 'Selisih Kas (Kurang)';
            box.classList.add('is-short');
        } else if (diff > 0) {
            label.textContent = 'Selisih Kas (Lebih)';
            box.classList.add('is-ok');
        } else {
            label.textContent = 'Selisih Kas (Pas / Sesuai)';
            box.classList.add('is-ok');
        }
    }

    async function submitCloseShift(e) {
        e.preventDefault();
        if (!shiftState.active_shift) return;

        const err = document.getElementById('closeShiftError');
        const btn = document.getElementById('btnSubmitCloseShift');
        const actual = parseNominal(document.getElementById('shiftClosingInput').value);

        err.style.display = 'none';
        if (actual === null || actual < 0) {
            err.textContent = 'Masukkan nominal uang fisik aktual yang valid (minimal Rp 0).';
            err.style.display = '';
            return;
        }

        if (!confirm('Tutup shift kasir sekarang? Shift yang sudah ditutup tidak dapat diubah kembali.')) {
            return;
        }

        btn.disabled = true;
        try {
            const res = await fetch(endpoints.close, {
                method: 'POST',
                headers: postHeaders(),
                body: JSON.stringify({
                    shift_id: shiftState.active_shift.id,
                    closing_amount: actual,
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                err.textContent = extractError(json, 'Gagal menutup shift kasir.');
                err.style.display = '';
                btn.disabled = false;
                return;
            }
            closeCloseShiftModal();
            notify(json.message || 'Shift kasir berhasil ditutup.');
            await loadShiftStatus();
            await loadShiftHistory();
        } catch (ex) {
            err.textContent = 'Gagal terhubung ke server.';
            err.style.display = '';
            btn.disabled = false;
        }
    }

    function bindEsc() {
        if (shiftHistoryBound) return;
        shiftHistoryBound = true;
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            const openModal = document.getElementById('openShiftModal');
            const closeModal = document.getElementById('closeShiftModal');
            if (openModal && openModal.classList.contains('active')) closeOpenShiftModal();
            if (closeModal && closeModal.classList.contains('active')) closeCloseShiftModal();
        });
    }

    window.hasActiveCashShift = () => {
        if (!shiftStatusLoaded) return null;
        return shiftState.status === 'open' && Boolean(shiftState.active_shift);
    };
    window.loadShiftStatus = loadShiftStatus;
    window.loadShiftHistory = loadShiftHistory;
    window.openShiftModal = openShiftModal;
    window.closeOpenShiftModal = closeOpenShiftModal;
    window.onShiftOpeningInput = onShiftOpeningInput;
    window.setShiftOpeningAmount = setShiftOpeningAmount;
    window.submitOpenShift = submitOpenShift;
    window.openCloseShiftModal = openCloseShiftModal;
    window.closeCloseShiftModal = closeCloseShiftModal;
    window.onShiftClosingInput = onShiftClosingInput;
    window.setShiftClosingExpected = setShiftClosingExpected;
    window.updateDiscrepancyPreview = updateDiscrepancyPreview;
    window.submitCloseShift = submitCloseShift;

    document.addEventListener('DOMContentLoaded', () => {
        bindEsc();
        loadShiftStatus();
        loadShiftHistory();
    });
})();
