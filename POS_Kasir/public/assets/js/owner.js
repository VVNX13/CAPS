let lastSeenOrderId = 0;
let pollingInterval = null;
let soundEnabled = true;
let currentOrdersCache = [];
let activeOrderFilter = 'all';
let startWorkingLabel = 'Mulai Masak';
let dashboardLoadInFlight = false;
let previousSalesStatusMap = new Map();
let lastOrderFingerprint = '';

// Web Audio API Synthesizer (Bip/Chime 2-tone untuk Pesanan Baru Masuk: D5 -> A5)
function playBeepSound() {
  if (!soundEnabled) return;
  try {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) return;
    const ctx = new AudioContext();

    const now = ctx.currentTime;
    const osc1 = ctx.createOscillator();
    const gain1 = ctx.createGain();
    osc1.type = 'sine';
    osc1.frequency.setValueAtTime(587.33, now); // D5
    osc1.frequency.setValueAtTime(880.00, now + 0.15); // A5
    gain1.gain.setValueAtTime(0.3, now);
    gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.6);
    osc1.connect(gain1);
    gain1.connect(ctx.destination);

    osc1.start(now);
    osc1.stop(now + 0.6);
  } catch (e) {
    console.log('Audio notification error:', e);
  }
}

// Web Audio API Synthesizer (Chime 3-tone Melodis untuk Pesanan Selesai Masak Dapur: G5 -> B5 -> D6)
function playOrderDoneSound() {
  if (!soundEnabled) return;
  try {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) return;
    const ctx = new AudioContext();

    const now = ctx.currentTime;
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = 'triangle'; // Nada hangat bel siap saji
    osc.frequency.setValueAtTime(783.99, now);         // G5
    osc.frequency.setValueAtTime(987.77, now + 0.12);  // B5
    osc.frequency.setValueAtTime(1174.66, now + 0.24); // D6

    gain.gain.setValueAtTime(0.35, now);
    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.8);
    osc.connect(gain);
    gain.connect(ctx.destination);

    osc.start(now);
    osc.stop(now + 0.8);
  } catch (e) {
    console.log('Audio notification error:', e);
  }
}

function initOwnerPolling(ownerTypes, workingLabel) {
  if (workingLabel) {
    startWorkingLabel = workingLabel;
  }

  loadDashboardData();

  // Tutup modal kalkulator kembalian dengan tombol Esc
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && cashModalState) closeCashModal();
    if (e.key === 'Escape' && voidModalState) closeVoidModal();
    if (e.key === 'Escape' && discountModalState) closeDiscountModal();
  });

  // Polling setiap 5 detik saat tab aktif
  if (pollingInterval) clearInterval(pollingInterval);
  pollingInterval = setInterval(() => {
    if (document.visibilityState === 'visible') {
      loadDashboardData();
    }
  }, 5000);

  // Sync instan saat kembali ke tab kasir
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
      loadDashboardData();
    }
  });

  // Setup sound switch button
  setupSoundToggle();
}

function setupSoundToggle() {
  const soundBtn = document.getElementById('btnToggleSound');
  if (!soundBtn || soundBtn.dataset.bound) return;
  soundBtn.dataset.bound = 'true';

  const svgOn  = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/></svg> Audio`;
  const svgOff = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="23" y1="9" x2="17" y2="15"/><line x1="17" y1="9" x2="23" y2="15"/></svg> Mute`;

  soundBtn.innerHTML = soundEnabled ? svgOn : svgOff;
  soundBtn.addEventListener('click', () => {
    soundEnabled = !soundEnabled;
    soundBtn.innerHTML = soundEnabled ? svgOn : svgOff;
    soundBtn.classList.toggle('btn-primary', soundEnabled);
    soundBtn.classList.toggle('btn-outline', !soundEnabled);
    soundBtn.title = soundEnabled ? 'Suara Notifikasi Aktif' : 'Suara Notifikasi Dimatikan';
    if (soundEnabled) playOrderDoneSound();
  });
}

// Auto-bind sound button saat DOM selesai dimuat
document.addEventListener('DOMContentLoaded', setupSoundToggle);

// ===== Filter Tanggal Antrean (default: Hari Ini agar bebas clutter) =====
let activeDateMode = 'today'; // 'today' | 'date' | 'all'
let activeCustomDate = '';

function getOrderDateQueryParam() {
  if (activeDateMode === 'all') return 'all';
  if (activeDateMode === 'date' && activeCustomDate) return activeCustomDate;
  return 'today';
}

function changeOrderDateMode(mode) {
  activeDateMode = mode || 'today';
  const picker = document.getElementById('orderDatePicker');
  const select = document.getElementById('orderDateMode');
  if (select && select.value !== activeDateMode) select.value = activeDateMode;

  if (picker) {
    if (activeDateMode === 'date') {
      picker.style.display = '';
      if (!activeCustomDate) activeCustomDate = picker.value || new Date().toISOString().slice(0, 10);
      picker.value = activeCustomDate;
    } else {
      picker.style.display = 'none';
    }
  }

  // Reset table filter saat pindah tanggal agar tidak tertahan di meja kosong
  activeTableFilter = 'all';
  loadDashboardData();
}

function changeOrderCustomDate(dateVal) {
  if (!dateVal) return;
  activeCustomDate = dateVal;
  activeDateMode = 'date';
  activeTableFilter = 'all';
  loadDashboardData();
}

async function loadDashboardData() {
  // Cegah request tumpang tindih
  if (dashboardLoadInFlight) return;
  dashboardLoadInFlight = true;

  try {
    const dateParam = encodeURIComponent(getOrderDateQueryParam());
    const res = await fetch(`/api/owner/orders?date=${dateParam}`);
    const data = await res.json();
    if (data.success) {
      const newOrders = data.data.orders || [];
      const newLastId = Number(data.data.last_id) || 0;

      // --- 1. Deteksi Pesanan Baru Masuk ---
      if (lastSeenOrderId > 0 && newLastId > lastSeenOrderId) {
        playBeepSound();
        showToast('Pesanan Baru Masuk dari Pelanggan!', 'info');

        const prevTitle = document.title;
        document.title = '🔔 Pesanan Baru Masuk! — Kasir';
        setTimeout(() => { document.title = prevTitle; }, 3500);
      }

      // --- 2. Deteksi Pesanan Selesai Dimasak Dapur ---
      const currentSalesMap = new Map();
      newOrders.forEach(item => {
        if (!currentSalesMap.has(item.sale_id)) {
          currentSalesMap.set(item.sale_id, {
            sale_id: item.sale_id,
            invoice_number: item.invoice_number,
            customer_name: item.customer_name,
            service_type: item.service_type,
            table_number: item.table_number,
            items: []
          });
        }
        currentSalesMap.get(item.sale_id).items.push(item);
      });

      const getSaleStatus = (sale) => {
        const hasP = sale.items.some(i => i.item_status === 'pending');
        const hasC = sale.items.some(i => i.item_status === 'cooking');
        return hasP ? 'pending' : hasC ? 'cooking' : 'done';
      };

      if (previousSalesStatusMap.size > 0) {
        let hasAnyDone = false;
        currentSalesMap.forEach((sale, saleId) => {
          const prevStatus = previousSalesStatusMap.get(saleId);
          const currStatus = getSaleStatus(sale);

          // Transisi ke done (selesai proses masaknya)
          if (prevStatus && prevStatus !== 'done' && currStatus === 'done') {
            hasAnyDone = true;
            const tableText = sale.service_type === 'dine_in' && sale.table_number
              ? ` (Meja ${sale.table_number})`
              : ' (Takeaway)';
            showToast(`Pesanan ${sale.invoice_number}${tableText} selesai dimasak!`, 'success');
          }
        });

        if (hasAnyDone) {
          playOrderDoneSound();
          const prevTitle = document.title;
          document.title = '🔔 Pesanan Selesai Masak! — Kasir';
          setTimeout(() => { document.title = prevTitle; }, 4000);
        }
      }

      // Update state peta status penjualan
      currentSalesMap.forEach((sale, saleId) => {
        previousSalesStatusMap.set(saleId, getSaleStatus(sale));
      });

      lastSeenOrderId = Math.max(lastSeenOrderId, newLastId);

      // --- 3. Render Kartu & Metrik ---
      const fingerprint = newOrders.map(o => `${o.item_id}:${o.item_status}:${o.payment_status}`).join('|');
      if (fingerprint !== lastOrderFingerprint) {
        lastOrderFingerprint = fingerprint;
        currentOrdersCache = newOrders;
        renderOrderCards(currentOrdersCache);
      }

      renderKPIStats(data.data.stats);
    }
  } catch (e) {
    console.error('Error fetching dashboard:', e);
  } finally {
    dashboardLoadInFlight = false;
  }
}

async function checkNewOrdersPolling(ownerTypes) {
  // Diserap langsung ke dalam loadDashboardData() di atas
  await loadDashboardData();
}

function renderKPIStats(stats) {
  if (!stats) return;
  const pendingEl = document.getElementById('kpiPending');
  const cookingEl = document.getElementById('kpiCooking');
  const doneEl = document.getElementById('kpiDone');
  const revEl = document.getElementById('kpiRevenue');

  if (pendingEl) pendingEl.innerText = stats.pending_count || 0;
  if (cookingEl) cookingEl.innerText = stats.cooking_count || 0;
  if (doneEl) doneEl.innerText = stats.done_today || 0;
  if (revEl) revEl.innerText = formatRupiah(stats.revenue_today || 0);
}

function filterOrderStatus(status) {
  activeOrderFilter = status;
  document.querySelectorAll('.filter-chip').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.status === status);
  });
  renderOrderCards(currentOrdersCache);
}

// ===== Pencarian & Filter Nomor Meja antrean =====
let orderSearchQuery = '';
let activeTableFilter = 'all'; // 'all' | '__takeaway__' | '<TABLE_NUMBER>'

function searchOrders(value) {
  orderSearchQuery = String(value || '').trim().toLowerCase();
  renderOrderCards(currentOrdersCache);
}

function filterOrderTable(tableKey) {
  activeTableFilter = tableKey || 'all';
  const select = document.getElementById('orderTableFilter');
  if (select && select.value !== activeTableFilter) {
    select.value = activeTableFilter;
  }
  renderOrderCards(currentOrdersCache);
}

function renderTableFilterControls(allSales) {
  const select = document.getElementById('orderTableFilter');
  const chipsBox = document.getElementById('tableFilterChips');
  if (!select && !chipsBox) return;

  // Hitung jumlah pesanan per meja & takeaway dari semua antrean aktif
  const tableCounts = new Map();
  let takeawayCount = 0;

  allSales.forEach(sale => {
    if (sale.service_type === 'dine_in' && sale.table_number) {
      const key = String(sale.table_number).trim().toUpperCase();
      tableCounts.set(key, (tableCounts.get(key) || 0) + 1);
    } else {
      takeawayCount++;
    }
  });

  // Urutkan nomor meja secara natural (1, 2, 10, A1, A3, A10)
  const sortedTables = [...tableCounts.keys()].sort((a, b) =>
    a.localeCompare(b, 'id', { numeric: true, sensitivity: 'base' })
  );

  // Pastikan opsi terpilih tetap ada di dropdown jika sedang aktif
  const options = [{ value: 'all', label: `Semua Meja (${allSales.length})` }];
  sortedTables.forEach(tbl => {
    options.push({ value: tbl, label: `Meja ${tbl} (${tableCounts.get(tbl)})` });
  });
  if (takeawayCount > 0) {
    options.push({ value: '__takeaway__', label: `Takeaway (${takeawayCount})` });
  }
  if (activeTableFilter !== 'all' && !options.some(o => o.value === activeTableFilter)) {
    const customLabel = activeTableFilter === '__takeaway__' ? 'Takeaway (0)' : `Meja ${activeTableFilter} (0)`;
    options.push({ value: activeTableFilter, label: customLabel });
  }

  if (select) {
    select.innerHTML = options.map(o =>
      `<option value="${escapeHtml(o.value)}" ${o.value === activeTableFilter ? 'selected' : ''}>${escapeHtml(o.label)}</option>`
    ).join('');
  }

  if (chipsBox) {
    if (sortedTables.length === 0 && takeawayCount === 0) {
      chipsBox.style.display = 'none';
      chipsBox.innerHTML = '';
      return;
    }

    chipsBox.style.display = 'flex';
    chipsBox.innerHTML = options.map(o => {
      const isActive = o.value === activeTableFilter;
      const safeVal = escapeHtml(o.value).replace(/'/g, '&#39;');
      return `<button type="button" class="filter-chip ${isActive ? 'active' : ''}" onclick="filterOrderTable('${safeVal}')" style="font-size:0.76rem; padding:4px 11px;">${escapeHtml(o.label)}</button>`;
    }).join('');
  }
}

function matchesOrderSearch(order) {
  if (!orderSearchQuery) return true;

  const haystack = [
    order.table_number ? `meja ${order.table_number}` : '',
    order.invoice_number,
    order.customer_name,
    order.customer_phone,
    order.product_name,
  ].join(' ').toLowerCase();

  // Semua kata harus cocok, contoh: "budi kopi"
  return orderSearchQuery.split(/\s+/).every(word => haystack.includes(word));
}

function renderOrderCards(orders) {
  const container = document.getElementById('ordersContainer');
  if (!container) return;

  // --- Step 1: Group semua items berdasarkan sale_id ---
  const allItems = orders || [];
  const salesMap = new Map();
  allItems.forEach(item => {
    if (!salesMap.has(item.sale_id)) {
      salesMap.set(item.sale_id, {
        sale_id: item.sale_id,
        invoice_number: item.invoice_number,
        customer_name: item.customer_name,
        customer_phone: item.customer_phone,
        service_type: item.service_type,
        table_number: item.table_number,
        payment_method: item.payment_method,
        payment_status: item.payment_status,
        discount_amount: item.discount_amount,
        discount_note: item.discount_note,
        total_amount: item.total_amount,
        notes: item.notes,
        items: []
      });
    }
    salesMap.get(item.sale_id).items.push(item);
  });

  // --- Step 2: Determine overall status per sale ---
  const getOverallStatus = (sale) => {
    const hasP = sale.items.some(i => i.item_status === 'pending');
    const hasC = sale.items.some(i => i.item_status === 'cooking');
    return hasP ? 'pending' : hasC ? 'cooking' : 'done';
  };

  let allSales = [...salesMap.values()];
  renderTableFilterControls(allSales);

  let sales = allSales;
  if (activeOrderFilter !== 'all') {
    sales = sales.filter(sale => sale.items.some(i => i.item_status === activeOrderFilter));
  }

  // --- Step 2b: Filter by Nomor Meja / Takeaway ---
  if (activeTableFilter !== 'all') {
    if (activeTableFilter === '__takeaway__') {
      sales = sales.filter(sale => sale.service_type !== 'dine_in' || !sale.table_number);
    } else {
      sales = sales.filter(sale =>
        sale.service_type === 'dine_in'
        && String(sale.table_number || '').trim().toUpperCase() === activeTableFilter
      );
    }
  }

  // --- Step 3: Filter by search ---
  if (orderSearchQuery) {
    sales = sales.filter(sale => {
      const haystack = [
        sale.table_number ? `meja ${sale.table_number}` : '',
        sale.invoice_number,
        sale.customer_name,
        sale.customer_phone,
        ...sale.items.map(i => i.product_name)
      ].join(' ').toLowerCase();
      return orderSearchQuery.split(/\s+/).every(word => haystack.includes(word));
    });
  }

  const hasActiveFilter = Boolean(orderSearchQuery) || activeTableFilter !== 'all';
  const countEl = document.getElementById('orderSearchCount');
  if (countEl) countEl.textContent = hasActiveFilter ? `${sales.length} hasil` : '';

  if (sales.length === 0) {
    const tableDesc = activeTableFilter === '__takeaway__' ? 'Takeaway' : `Meja ${escapeHtml(activeTableFilter)}`;
    const title = orderSearchQuery
      ? `Tidak ada pesanan yang cocok dengan "${escapeHtml(orderSearchQuery)}"`
      : (activeTableFilter !== 'all'
        ? `Tidak ada pesanan untuk ${tableDesc}`
        : `Tidak ada antrean pesanan ${activeOrderFilter !== 'all' ? '(' + activeOrderFilter + ')' : 'aktif'}`);
    const hint = hasActiveFilter
      ? 'Coba pilih meja lain atau reset filter untuk melihat semua antrean.'
      : 'Pesanan pelanggan yang masuk akan otomatis muncul di sini.';

    const resetBtn = activeTableFilter !== 'all'
      ? `<button type="button" class="btn btn-outline btn-sm" onclick="filterOrderTable('all')" style="margin-top:12px;">Tampilkan Semua Meja</button>`
      : (activeDateMode !== 'all'
        ? `<button type="button" class="btn btn-outline btn-sm" onclick="changeOrderDateMode('all')" style="margin-top:12px;">Lihat / Cari di Semua Tanggal</button>`
        : '');

    const emptyIcon = hasActiveFilter
      ? `<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>`
      : `<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1" ry="1"/></svg>`;

    container.innerHTML = `
      <div style="text-align:center; padding:48px 20px; background:var(--card-bg); border-radius:16px; border:1px dashed var(--border-strong); grid-column:1/-1;">
        <div style="width:52px;height:52px;border-radius:14px;background:var(--surface-2);display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
          ${emptyIcon}
        </div>
        <h3 style="color:var(--text-muted); font-size:1rem; font-weight:700; margin-bottom:4px;">${title}</h3>
        <p style="color:var(--text-faint); font-size:0.82rem; margin-top:0;">${hint}</p>
        ${resetBtn}
      </div>
    `;
    return;
  }

  // --- Step 4: Render satu card per sale ---
  // SVG icons reused across cards
  const iconDineIn   = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6h3l-1 11h3l-1-11h1z"/></svg>`;
  const iconTakeaway = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>`;
  const iconNote     = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="11" y2="17"/></svg>`;
  const iconPrint    = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>`;
  const iconVoid     = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>`;
  const iconDiscount = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>`;
  const iconCash     = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>`;
  const iconCheck    = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>`;

  let html = '';
  sales.forEach(sale => {
    const overallStatus = getOverallStatus(sale);
    const isDineIn = sale.service_type === 'dine_in';

    const statusColors = {
      pending: { bg: '#fff4e6', color: '#c05c00', label: 'Menunggu' },
      cooking: { bg: '#fef3c7', color: '#d97706', label: 'Dimasak'  },
      done:    { bg: '#e6f4ea', color: '#1e7e34', label: 'Selesai'  },
    };
    const sc = statusColors[overallStatus] || statusColors.done;
    const statusBadge = `<span class="brand-badge" style="background:${sc.bg}; color:${sc.color};">${sc.label}</span>`;
    const paymentBadge = sale.payment_status === 'paid'
      ? `<span class="brand-badge" style="background:var(--tint-success); color:var(--success-text);">Lunas · ${(sale.payment_method || '').toUpperCase()}</span>`
      : `<span class="brand-badge" style="background:var(--tint-danger); color:var(--danger-text);">Belum Bayar</span>`;

    // Per-item rows
    const itemsHtml = sale.items.map(item => {
      const isc = statusColors[item.item_status] || statusColors.done;
      const itemBadge = `<span style="font-size:0.65rem; background:${isc.bg}; color:${isc.color}; padding:1px 7px; border-radius:99px; font-weight:700;">${isc.label}</span>`;

      return `
        <div style="display:flex; justify-content:space-between; align-items:flex-start; padding:10px 12px; background:var(--surface-2); border-radius:10px; margin-bottom:6px; gap:10px;">
          <div style="flex:1; min-width:0;">
            <div style="font-weight:700; font-size:0.92rem; color:var(--text-main); margin-bottom:3px;">${escapeHtml(item.product_name)}</div>
            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:5px;">
              <span style="font-size:0.8rem; color:var(--text-muted); font-weight:600;">${item.quantity}×</span>
              ${item.category_name ? `<span class="brand-badge ${item.owner_type === 'minuman' ? 'badge-drink' : 'badge-food'}" style="font-size:0.62rem; padding:1px 5px;">${escapeHtml(item.category_name)}</span>` : ''}
              ${itemBadge}
            </div>
            ${item.item_notes ? `<div class="order-item-note" style="margin-top:4px; display:flex; align-items:center; gap:4px;">${iconNote} <span>${escapeHtml(item.item_notes)}</span></div>` : ''}
          </div>
          <div style="text-align:right; flex-shrink:0;">
            <div style="font-weight:800; color:var(--text-main); font-size:0.88rem;">${formatRupiah(item.subtotal)}</div>
            ${item.item_status === 'cooking' ? `
              <button onclick="updateStatus(${item.item_id}, 'done')" class="btn btn-success btn-sm" style="margin-top:5px; font-size:0.72rem; padding:3px 9px; display:flex; align-items:center; gap:4px;">
                ${iconCheck} Selesai
              </button>
            ` : ''}
          </div>
        </div>
      `;
    }).join('');

    html += `
      <div class="order-card" id="card-sale-${sale.sale_id}">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
          <div>
            <div style="display:flex; align-items:center; gap:7px; font-weight:800; font-size:1rem; color:var(--text-main);">
              <span style="display:flex; align-items:center; justify-content:center; width:26px; height:26px; border-radius:7px; background:var(--surface-2); color:var(--text-muted);">
                ${isDineIn ? iconDineIn : iconTakeaway}
              </span>
              ${isDineIn ? 'Makan di Tempat' : 'Takeaway / Bungkus'}
              ${sale.table_number ? `<span class="brand-badge" style="font-weight:700;">Meja ${escapeHtml(sale.table_number)}</span>` : ''}
            </div>
            <div style="font-size:0.76rem; color:var(--text-muted); margin-top:4px; letter-spacing:0.01em;">
              <span style="font-weight:600; color:var(--text-main);">${escapeHtml(sale.invoice_number)}</span>
              &ensp;·&ensp;${escapeHtml(sale.customer_name || '-')}
            </div>
          </div>
          <div style="display:flex; flex-direction:column; align-items:flex-end; gap:4px; flex-shrink:0;">
            ${statusBadge}
            ${paymentBadge}
          </div>
        </div>

        <div style="margin-bottom:10px;">
          ${itemsHtml}
        </div>

        ${Number(sale.discount_amount) > 0 ? `
          <div class="order-discount-note" style="display:flex; align-items:center; gap:5px;">
            ${iconDiscount}
            ${escapeHtml(sale.discount_note || 'Diskon')}: &minus;${formatRupiah(sale.discount_amount)}
            &ensp;·&ensp; Total Tagihan <strong>${formatRupiah(sale.total_amount)}</strong>
          </div>` : ''}

        ${sale.notes ? `
          <div style="font-size:0.8rem; background:var(--tint-warning); padding:7px 10px; border-radius:8px; margin-bottom:10px; color:var(--warning-text); display:flex; align-items:flex-start; gap:5px;">
            ${iconNote}
            <span>Catatan: ${escapeHtml(sale.notes)}</span>
          </div>` : ''}

        <div style="display:flex; gap:7px; justify-content:flex-end; flex-wrap:wrap; padding-top:10px; border-top:1px solid var(--border-color); margin-top:4px;">
          <a class="btn btn-outline btn-sm" href="/receipt/${encodeURIComponent(sale.invoice_number)}?print=1"
             target="_blank" rel="noopener" title="Cetak struk" style="display:flex; align-items:center; gap:5px;">
            ${iconPrint} Struk
          </a>
          ${!(sale.payment_method === 'qris' && sale.payment_status === 'paid') ? `
            <button class="btn btn-outline-danger btn-sm" onclick="openVoidModal(${sale.sale_id})" title="Batalkan seluruh pesanan" style="display:flex; align-items:center; gap:5px;">
              ${iconVoid} Batalkan
            </button>
          ` : ''}
          ${sale.payment_status === 'unpaid' ? `
            <button class="btn btn-outline btn-sm" onclick="openDiscountModal(${sale.sale_id})" title="Potongan harga" style="display:flex; align-items:center; gap:5px;">
              ${iconDiscount} Diskon
            </button>
            <button class="btn btn-warning btn-sm" onclick="confirmPayment(${sale.sale_id})" style="display:flex; align-items:center; gap:5px;">
              ${iconCash} Terima Bayar
            </button>
          ` : ''}
        </div>
      </div>
    `;
  });

  container.innerHTML = html;
}

async function updateStatus(itemId, newStatus) {
  try {
    const res = await fetch('/api/owner/item/status', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ item_id: itemId, status: newStatus })
    });
    const result = await res.json();
    if (result.success) {
      showToast(result.message);
      loadDashboardData();
    } else {
      alert(result.message);
    }
  } catch (e) {
    alert('Gagal update status: ' + e.message);
  }
}

// ===== Kalkulator Uang Kembalian (pembayaran tunai) =====
let cashModalState = null; // { saleId, total }

function confirmPayment(saleId) {
  const order = currentOrdersCache.find(o => o.sale_id === saleId);

  // Pesanan tunai: buka kalkulator kembalian. Selain itu cukup konfirmasi biasa.
  if (order && order.payment_method === 'cash' && document.getElementById('cashModal')) {
    openCashModal(order);
    return;
  }

  if (!confirm('Konfirmasi pelanggan sudah membayar tunai / QRIS di kasir?')) return;
  markSalePaid(saleId);
}

function openCashModal(order) {
  const total = Math.round(Number(order.total_amount) || 0);
  cashModalState = { saleId: order.sale_id, total };

  document.getElementById('cashModalInvoice').textContent =
    `Inv: ${order.invoice_number} • ${order.customer_name}`;
  document.getElementById('cashTotal').textContent = formatRupiah(total);

  const input = document.getElementById('cashReceived');
  input.value = '';

  const shiftClosed = typeof window.hasActiveCashShift === 'function' && window.hasActiveCashShift() === false;
  const shiftWarn = document.getElementById('cashShiftWarning');
  if (shiftWarn) shiftWarn.style.display = shiftClosed ? '' : 'none';

  renderCashQuickButtons(total);
  updateCashChange();

  document.getElementById('cashModal').classList.add('active');
  document.body.style.overflow = 'hidden';
  setTimeout(() => input.focus(), 50);
}

function closeCashModal() {
  document.getElementById('cashModal').classList.remove('active');
  document.body.style.overflow = '';
  cashModalState = null;
}

// Saran nominal cepat: uang pas + pembulatan ke pecahan uang kertas umum.
function renderCashQuickButtons(total) {
  const amounts = [total];
  [5000, 10000, 20000, 50000, 100000].forEach(step => {
    const rounded = Math.ceil(total / step) * step;
    if (rounded > total && !amounts.includes(rounded)) amounts.push(rounded);
  });

  document.getElementById('cashQuickButtons').innerHTML = amounts.slice(0, 5).map((amount, i) => `
    <button type="button" class="btn btn-outline btn-sm" onclick="setCashReceived(${amount})">
      ${i === 0 ? 'Uang Pas' : formatRupiah(amount)}
    </button>
  `).join('');
}

function parseCashValue(text) {
  return Number(String(text).replace(/\D/g, '')) || 0;
}

function onCashInput(input) {
  const value = parseCashValue(input.value);
  input.value = value ? value.toLocaleString('id-ID') : '';
  updateCashChange();
}

function setCashReceived(amount) {
  document.getElementById('cashReceived').value = amount.toLocaleString('id-ID');
  updateCashChange();
}

function updateCashChange() {
  if (!cashModalState) return;

  const received = parseCashValue(document.getElementById('cashReceived').value);
  const diff = received - cashModalState.total;
  const box = document.getElementById('cashChangeBox');
  const enough = received > 0 && diff >= 0;
  const shiftClosed = typeof window.hasActiveCashShift === 'function' && window.hasActiveCashShift() === false;

  document.getElementById('cashChangeLabel').textContent = diff < 0 && received > 0 ? 'Uang Kurang' : 'Kembalian';
  document.getElementById('cashChange').textContent = formatRupiah(received > 0 ? Math.abs(diff) : 0);
  box.classList.toggle('is-short', received > 0 && diff < 0);
  box.classList.toggle('is-ok', enough);
  document.getElementById('btnCashSubmit').disabled = !enough || shiftClosed;
}

async function submitCashPayment(e) {
  e.preventDefault();
  if (!cashModalState) return;

  const received = parseCashValue(document.getElementById('cashReceived').value);
  const change = received - cashModalState.total;
  if (change < 0) return;

  const btn = document.getElementById('btnCashSubmit');
  btn.disabled = true;

  const ok = await markSalePaid(cashModalState.saleId,
    `Lunas • Kembalian ${formatRupiah(change)}`, received);

  if (ok) {
    closeCashModal();
  } else {
    btn.disabled = false;
  }
}

async function markSalePaid(saleId, successMessage, cashReceived = null) {
  const payload = { sale_id: saleId, payment_status: 'paid' };
  if (cashReceived !== null) payload.cash_received = cashReceived;

  try {
    const res = await fetch('/api/owner/payment/status', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const result = await res.json();
    if (result.success) {
      showToast(successMessage || 'Status pembayaran berhasil diubah ke LUNAS');
      loadDashboardData();
      if (typeof window.loadShiftStatus === 'function') window.loadShiftStatus();
      return true;
    }
    alert('Error: ' + result.message);
  } catch (e) {
    alert('Error: ' + e.message);
  }
  return false;
}

// ===== Potongan Harga / Diskon =====
let discountModalState = null; // { saleId, subtotal, mode }

function openDiscountModal(saleId) {
  const order = currentOrdersCache.find(o => o.sale_id === saleId);
  if (!order) return;

  const subtotal = Math.round(Number(order.subtotal_amount ?? order.total_amount) || 0);
  const current = Math.round(Number(order.discount_amount) || 0);
  discountModalState = { saleId, subtotal, mode: 'manual' };

  document.getElementById('discountModalInvoice').textContent =
    `Inv: ${order.invoice_number} • ${order.customer_name}`;
  document.getElementById('discountSubtotal').textContent = formatRupiah(subtotal);

  const currentBox = document.getElementById('discountCurrent');
  currentBox.style.display = current > 0 ? '' : 'none';
  currentBox.textContent = current > 0
    ? `Diskon saat ini: ${order.discount_note || 'Diskon'} (-${formatRupiah(current)}). Diskon baru akan menggantikannya.`
    : '';
  document.getElementById('btnDiscountRemove').style.display = current > 0 ? '' : 'none';

  document.getElementById('discountAmount').value = '';
  document.getElementById('discountNote').value = '';
  document.getElementById('discountCode').value = '';
  renderDiscountQuickButtons(subtotal);
  setDiscountMode(order.promo_code ? 'promo' : 'manual');

  document.getElementById('discountModal').classList.add('active');
  document.body.style.overflow = 'hidden';
}

function closeDiscountModal() {
  document.getElementById('discountModal').classList.remove('active');
  document.body.style.overflow = '';
  discountModalState = null;
}

function setDiscountMode(mode) {
  if (!discountModalState) return;
  discountModalState.mode = mode;
  document.getElementById('btnDiscountManual').classList.toggle('active', mode === 'manual');
  document.getElementById('btnDiscountPromo').classList.toggle('active', mode === 'promo');
  document.getElementById('discountManualFields').style.display = mode === 'manual' ? '' : 'none';
  document.getElementById('discountPromoFields').style.display = mode === 'promo' ? '' : 'none';
  document.getElementById('discountPreviewBox').style.display = mode === 'manual' ? '' : 'none';
  updateDiscountPreview();
  setTimeout(() => document.getElementById(mode === 'manual' ? 'discountAmount' : 'discountCode').focus(), 50);
}

// Saran cepat: 5%, 10%, 20% dari total, dibulatkan ke bawah ke ribuan.
function renderDiscountQuickButtons(subtotal) {
  const amounts = [5, 10, 20]
    .map(pct => ({ pct, amount: Math.floor(subtotal * pct / 100 / 1000) * 1000 }))
    .filter(x => x.amount > 0);

  document.getElementById('discountQuickButtons').innerHTML = amounts.map(x => `
    <button type="button" class="btn btn-outline btn-sm" onclick="setDiscountAmount(${x.amount})">
      ${x.pct}% • ${formatRupiah(x.amount)}
    </button>
  `).join('');
}

function onDiscountInput(input) {
  const value = parseCashValue(input.value);
  input.value = value ? value.toLocaleString('id-ID') : '';
  updateDiscountPreview();
}

function setDiscountAmount(amount) {
  document.getElementById('discountAmount').value = amount.toLocaleString('id-ID');
  updateDiscountPreview();
}

function updateDiscountPreview() {
  if (!discountModalState) return;
  const { subtotal, mode } = discountModalState;
  const btn = document.getElementById('btnDiscountSubmit');

  if (mode === 'promo') {
    btn.disabled = document.getElementById('discountCode').value.trim() === '';
    return;
  }

  const amount = parseCashValue(document.getElementById('discountAmount').value);
  const valid = amount > 0 && amount <= subtotal;
  const box = document.getElementById('discountPreviewBox');
  document.getElementById('discountPreview').textContent =
    amount > subtotal ? 'Melebihi total' : formatRupiah(subtotal - amount);
  box.classList.toggle('is-ok', valid);
  box.classList.toggle('is-short', amount > subtotal);
  btn.disabled = !valid;
}

async function sendDiscount(payload) {
  try {
    const res = await fetch('/api/owner/order/discount', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(payload)
    });
    const result = await res.json();
    if (result.success) {
      closeDiscountModal();
      showToast(escapeHtml(result.message));
      loadDashboardData();
      return true;
    }
    const firstError = result.errors ? Object.values(result.errors).flat()[0] : null;
    alert(firstError || result.message);
  } catch (err) {
    alert('Gagal menyimpan diskon: ' + err.message);
  }
  return false;
}

async function submitDiscount(e) {
  e.preventDefault();
  if (!discountModalState) return;

  const { saleId, mode } = discountModalState;
  const payload = mode === 'promo'
    ? { sale_id: saleId, mode, code: document.getElementById('discountCode').value.trim().toUpperCase() }
    : {
        sale_id: saleId,
        mode,
        amount: parseCashValue(document.getElementById('discountAmount').value),
        note: document.getElementById('discountNote').value.trim()
      };

  const btn = document.getElementById('btnDiscountSubmit');
  btn.disabled = true;
  if (!(await sendDiscount(payload))) btn.disabled = false;
}

async function removeDiscount() {
  if (!discountModalState) return;
  if (!confirm('Hapus diskon dari tagihan ini?')) return;
  await sendDiscount({ sale_id: discountModalState.saleId, mode: 'remove' });
}

// ===== Batal Pesanan (Void Order) =====
let voidModalState = null; // { saleId }

function openVoidModal(saleId) {
  const lines = currentOrdersCache.filter(o => o.sale_id === saleId);
  if (lines.length === 0) return;
  const order = lines[0];
  if (order.payment_method === 'qris' && order.payment_status === 'paid') {
    alert('Pesanan QRIS yang sudah LUNAS tidak dapat dibatalkan.');
    return;
  }
  voidModalState = { saleId };

  document.getElementById('voidModalInvoice').textContent =
    `Inv: ${order.invoice_number} • ${order.customer_name}${order.table_number ? ' • Meja ' + order.table_number : ''}`;
  document.getElementById('voidItemList').innerHTML = lines.map(l => `
    <li><span>${escapeHtml(l.product_name)} &times; ${l.quantity}</span><span>${formatRupiah(l.subtotal)}</span></li>
  `).join('');
  document.getElementById('voidTotal').textContent = formatRupiah(order.total_amount);
  document.getElementById('voidPaidWarning').style.display = order.payment_status === 'paid' ? '' : 'none';

  const reason = document.getElementById('voidReason');
  reason.value = '';
  updateVoidSubmit();

  document.getElementById('voidModal').classList.add('active');
  document.body.style.overflow = 'hidden';
  setTimeout(() => reason.focus(), 50);
}

function closeVoidModal() {
  document.getElementById('voidModal').classList.remove('active');
  document.body.style.overflow = '';
  voidModalState = null;
}

function setVoidReason(text) {
  document.getElementById('voidReason').value = text.trim();
  updateVoidSubmit();
}

function updateVoidSubmit() {
  const reason = document.getElementById('voidReason').value.trim();
  document.getElementById('btnVoidSubmit').disabled = reason.length < 3;
}

async function submitVoidOrder(e) {
  e.preventDefault();
  if (!voidModalState) return;

  const reason = document.getElementById('voidReason').value.trim();
  if (reason.length < 3) return;

  const btn = document.getElementById('btnVoidSubmit');
  btn.disabled = true;

  try {
    const res = await fetch('/api/owner/order/cancel', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify({ sale_id: voidModalState.saleId, reason })
    });
    const result = await res.json();
    if (result.success) {
      closeVoidModal();
      showToast(escapeHtml(result.message));
      loadDashboardData();
      if (typeof window.loadShiftStatus === 'function') window.loadShiftStatus();
      return;
    }
    alert('Gagal membatalkan: ' + result.message);
  } catch (err) {
    alert('Gagal membatalkan: ' + err.message);
  }
  btn.disabled = false;
}

function formatRupiah(num) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(num);
}

function showToast(msg, type = 'info') {
  let container = document.getElementById('toastContainer');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toastContainer';
    container.className = 'toast-container';
    document.body.appendChild(container);
  }

  const iconSvg = type === 'success'
    ? `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#4ade80" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>`
    : `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>`;

  const toast = document.createElement('div');
  toast.className = 'toast';
  toast.innerHTML = `<span style="display:inline-flex;align-items:center;flex-shrink:0;">${iconSvg}</span> <span>${escapeHtml(msg)}</span>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.remove();
  }, 4000);
}

function escapeHtml(value) {
  if (value === null || value === undefined) return '';
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}