@php
    $crudUser        = $user ?? auth()->user();
    $crudIsAdmin     = $isAdmin ?? ($crudUser?->isAdmin() ?? false);
    $crudOwnerType   = $ownerType ?? ($crudUser?->ownerType ?? 'makanan');
    $crudScopeLabel  = $scopeLabel ?? ($crudUser?->scopeLabel() ?? 'Menu');
    $crudCategories  = $categories ?? collect();
    $crudShowHeader  = $showHeader ?? true;
    $crudEmbedded    = $embedded ?? false;
    $crudIsDrink     = !$crudIsAdmin && $crudOwnerType === 'minuman';
    $crudAddLabel    = $crudIsAdmin ? 'Tambah Menu (Admin)' : ('Tambah Menu ' . $crudScopeLabel);
    $crudHeading     = $sectionTitle ?? ($crudIsAdmin ? 'Daftar Semua Menu' : ('Menu ' . $crudScopeLabel . ' Saya'));
    $crudSubheading  = $sectionSubtitle ?? ($crudIsAdmin
        ? 'Pantau & kelola seluruh menu. Penambahan menu utama dilakukan mandiri oleh Owner Makanan & Owner Minuman.'
        : ('Kelola menu ' . strtolower($crudScopeLabel) . ' Anda secara mandiri — langsung aktif tanpa approval admin.'));
    $crudLockedCat   = !$crudIsAdmin && $crudCategories->count() === 1 ? $crudCategories->first() : null;
    $crudOnChanged   = $onChangedCallback ?? null;
    $crudNamePH      = $crudIsDrink ? 'Contoh: Es Kopi Susu Gula Aren' : 'Contoh: Nasi Goreng Spesial';
    $crudDescPH      = $crudIsDrink ? 'Contoh: Espresso, susu segar & gula aren asli' : 'Contoh: Nasi goreng dengan telur, ayam suwir & kerupuk';
@endphp

<style>
    .menu-crud-section {
        margin-top: {{ $crudEmbedded ? '24px' : '0' }};
    }
    .menu-crud-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 14px;
    }
    .menu-crud-title {
        font-size: 1.15rem;
        font-weight: 800;
        color: var(--text-main);
        letter-spacing: -0.02em;
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .menu-crud-sub {
        font-size: 0.8rem;
        color: var(--text-muted);
        margin-top: 3px;
        font-weight: 500;
    }
    .menu-auto-active-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.68rem;
        font-weight: 700;
        padding: 3px 9px;
        border-radius: 999px;
        background: var(--tint-success);
        color: var(--success-text);
        letter-spacing: 0.01em;
    }
    .menu-locked-cat {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 12px;
        border-radius: var(--radius-md, 10px);
        border: 1.5px solid var(--border-color);
        background: var(--surface-2);
        color: var(--text-main);
        font-weight: 700;
        font-size: 0.9rem;
    }
    .menu-locked-cat-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.7rem;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 999px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        color: var(--text-muted);
    }
    .menu-crud-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }
    .menu-crud-controls {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }
    .menu-crud-stats {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        font-size: 0.75rem;
        font-weight: 700;
        color: var(--text-muted);
    }
    .menu-stat-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 9px;
        border-radius: 999px;
        background: var(--surface-2);
        color: var(--text-main);
        font-size: 0.72rem;
    }
    .menu-stat-chip.ok {
        background: var(--tint-success);
        color: var(--success-text);
    }
    .menu-stat-chip.warn {
        background: var(--tint-warning);
        color: var(--warning-text);
    }
    .menu-confirm-body {
        padding: 20px 22px;
        text-align: center;
    }
    .menu-confirm-icon {
        width: 52px;
        height: 52px;
        border-radius: 50%;
        margin: 0 auto 14px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .menu-confirm-icon.danger {
        background: var(--tint-danger);
        color: var(--danger-text);
    }
    .menu-confirm-icon.warning {
        background: var(--tint-warning);
        color: var(--warning-text);
    }
    .menu-admin-note {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 12px 14px;
        border-radius: 12px;
        background: var(--surface-2);
        border: 1px solid var(--border-color);
        font-size: 0.8rem;
        color: var(--text-muted);
        margin-bottom: 14px;
        line-height: 1.45;
    }
    .menu-admin-note svg {
        flex-shrink: 0;
        margin-top: 1px;
        color: var(--primary-text);
    }
    .menu-card-desc {
        font-size: 0.74rem;
        color: var(--text-muted);
        margin-top: 3px;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        line-height: 1.35;
    }
    .toast-error {
        background: var(--danger, #b91c1c) !important;
        color: #fff !important;
    }
</style>

<section class="menu-crud-section" id="menuCrudSection">
    @if ($crudShowHeader)
        <div class="menu-crud-header">
            <div>
                <div class="menu-crud-title">
                    <span>{{ $crudHeading }}</span>
                    @if (!$crudIsAdmin)
                        <span class="menu-auto-active-pill">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            Langsung Aktif &bull; Tanpa Approval Admin
                        </span>
                    @endif
                </div>
                <div class="menu-crud-sub">{{ $crudSubheading }}</div>
            </div>
            <button type="button"
                    class="btn {{ $crudIsAdmin ? 'btn-outline' : 'btn-primary' }} btn-sm"
                    onclick="openProductModal()"
                    style="display:inline-flex; align-items:center; gap:7px; padding:8px 16px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                {{ $crudAddLabel }}
            </button>
        </div>
    @endif

    @if ($crudIsAdmin)
        <div class="menu-admin-note">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <div>
                <strong style="color:var(--text-main);">Pengelolaan menu kini mandiri oleh masing-masing Owner.</strong>
                Owner Makanan dan Owner Minuman dapat menambah, mengubah, mengaktifkan, dan menghapus menu mereka langsung dari dashboard tanpa menunggu approval admin.
            </div>
        </div>
    @endif

    <!-- Toolbar: Count Summary + Search + Filter -->
    <div class="card p-3 mb-4 menu-crud-toolbar">
        <div class="menu-crud-stats">
            <span style="text-transform:uppercase; font-size:0.7rem; letter-spacing:0.04em;">
                Daftar Menu — {{ $crudScopeLabel }}
            </span>
            <span class="menu-stat-chip" id="menuCountTotal">0 menu</span>
            <span class="menu-stat-chip ok" id="menuCountActive">0 aktif</span>
            <span class="menu-stat-chip warn" id="menuCountLow" style="display:none;">0 kritis</span>
        </div>
        <div class="menu-crud-controls">
            <div style="position:relative;">
                <svg style="position:absolute; left:10px; top:50%; transform:translateY(-50%); color:var(--text-faint); pointer-events:none;" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="ownerProductSearch" class="form-control" placeholder="Cari nama menu..." oninput="filterOwnerProducts()" style="padding-left:34px; max-width:210px;">
            </div>
            <select id="stockFilter" class="form-select" style="max-width:165px;" onchange="filterOwnerProducts()">
                <option value="all">Semua Menu</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
                <option value="low">Stok Kritis (≤5)</option>
                <option value="empty">Stok Habis (0)</option>
            </select>
        </div>
    </div>

    <!-- Products Grid -->
    <div id="productGridList" class="owner-products-grid">
        <div style="text-align:center; padding:36px 20px; background:var(--card-bg); border-radius:16px; border:1px solid var(--border-color); grid-column:1/-1; color:var(--text-muted); font-size:0.85rem;">
            Memuat daftar menu {{ strtolower($crudScopeLabel) }}…
        </div>
    </div>
</section>

<!-- Modal Form Tambah / Edit Menu -->
<div class="modal-overlay" id="productModal" onclick="if(event.target.id==='productModal') closeProductModal()">
    <div class="modal-box modal-bottom-sheet" role="dialog" aria-modal="true" aria-labelledby="modalProductTitle" onclick="event.stopPropagation()">
        <div class="modal-sheet-handle"></div>
        <div class="modal-header">
            <div>
                <h3 id="modalProductTitle" style="font-weight:800; font-size:1.15rem; color:var(--text-main);">{{ $crudAddLabel }}</h3>
                @if (!$crudIsAdmin)
                    <p style="font-size:0.74rem; color:var(--text-muted); margin-top:2px;">
                        Kategori terkunci ke <strong>{{ $crudScopeLabel }}</strong> &bull; langsung aktif tanpa approval admin
                    </p>
                @endif
            </div>
            <button type="button" class="btn btn-outline modal-close-btn" onclick="closeProductModal()" aria-label="Tutup">&times;</button>
        </div>
        <form id="productForm" onsubmit="saveProduct(event)">
            <div class="modal-body">
                <input type="hidden" id="prod_id">

                <div class="form-group">
                    <label class="form-label" for="prod_category">
                        Kategori Menu
                        @if (!$crudIsAdmin)
                            <span style="font-size:0.7rem; font-weight:600; color:var(--text-muted); margin-left:4px;">(Terkunci sesuai role)</span>
                        @endif
                    </label>
                    @if ($crudLockedCat)
                        <input type="hidden" id="prod_category" value="{{ $crudLockedCat->id }}">
                        <div class="menu-locked-cat">
                            <span>{{ $crudLockedCat->name }}</span>
                            <span class="menu-locked-cat-badge">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                {{ strtoupper($crudOwnerType) }}
                            </span>
                        </div>
                    @else
                        <select id="prod_category" class="form-control" required></select>
                        @if (!$crudIsAdmin)
                            <small class="form-hint">Hanya menampilkan kategori bertipe {{ $crudScopeLabel }}.</small>
                        @endif
                    @endif
                </div>

                <div class="form-group">
                    <label class="form-label" for="prod_name">Nama Menu</label>
                    <input type="text" id="prod_name" class="form-control" maxlength="150" placeholder="{{ $crudNamePH }}" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="prod_desc">Deskripsi Menu <span class="form-hint" style="display:inline;">(opsional)</span></label>
                    <textarea id="prod_desc" class="form-control" rows="2" placeholder="{{ $crudDescPH }}"></textarea>
                    <small class="form-hint">Kalau dikosongkan, tidak ada teks deskripsi tambahan di kartu menu pelanggan.</small>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div class="form-group">
                        <label class="form-label" for="prod_price">Harga (Rp)</label>
                        <input type="number" id="prod_price" class="form-control" min="1" step="any" placeholder="{{ $crudIsDrink ? '18000' : '25000' }}" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="prod_stock">Stok Harian</label>
                        <input type="number" id="prod_stock" class="form-control" min="0" value="50" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="prod_photo">Foto Menu</label>
                    <input type="file" id="prod_photo" class="form-control"
                           accept="image/jpeg,image/png,image/webp" onchange="previewPhoto(this)">
                    <small class="form-hint">JPG/PNG/WebP, maksimal 4 MB. Foto otomatis dikecilkan jadi 900px. Kalau kosong, menu menampilkan ikon kategori.</small>
                </div>

                <div style="display:flex; gap:14px; align-items:flex-start; margin-bottom:14px;">
                    <div id="photoPreviewBox"
                         style="width:96px; height:96px; border-radius:12px; border:1px solid var(--border-color); background:var(--surface-2); overflow:hidden; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    </div>
                    <div style="flex:1; min-width:0;">
                        <div id="photoCurrentNote" style="font-size:0.75rem; color:var(--text-faint); margin-bottom:6px;"></div>
                        <label style="display:flex; align-items:center; gap:6px; font-size:0.8rem; color:var(--text-muted); cursor:pointer;">
                            <input type="checkbox" id="prod_remove_photo" style="width:auto;" onchange="syncPhotoPreview()"> Hapus foto yang ada
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="prod_image">Atau pakai URL Foto (opsional)</label>
                    <input type="url" id="prod_image" class="form-control" placeholder="https://..." oninput="syncPhotoPreview()">
                    <small class="form-hint">Kalau upload file di atas, URL ini diabaikan.</small>
                </div>

                <div class="form-group">
                    <label class="form-label">Status Publikasi</label>
                    <div style="display:flex; gap:16px; margin-top:4px; flex-wrap:wrap;">
                        <label style="display:flex; align-items:center; gap:7px; cursor:pointer; font-size:0.9rem;">
                            <input type="radio" name="prod_is_active" id="prod_active_yes" value="1" checked
                                   style="width:auto; accent-color:#2f7a4d;">
                            <span style="color:var(--success-text); font-weight:600;">Aktif</span>
                            <span style="color:var(--text-muted); font-size:0.8rem;">(langsung tampil ke pelanggan)</span>
                        </label>
                        <label style="display:flex; align-items:center; gap:7px; cursor:pointer; font-size:0.9rem;">
                            <input type="radio" name="prod_is_active" id="prod_active_no" value="0"
                                   style="width:auto; accent-color:#ad3e39;">
                            <span style="color:var(--danger-text); font-weight:600;">Nonaktif</span>
                            <span style="color:var(--text-muted); font-size:0.8rem;">(disembunyikan)</span>
                        </label>
                    </div>
                    <small class="form-hint">Perubahan status dan menu baru berlaku seketika tanpa memerlukan persetujuan admin.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeProductModal()">Batal</button>
                <button type="submit" id="btnSaveProduct" class="btn btn-primary" style="flex:1;">Simpan Menu</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Konfirmasi Hapus Menu -->
<div class="modal-overlay" id="deleteProductModal" onclick="if(event.target.id==='deleteProductModal') closeDeleteModal()">
    <div class="modal-box" role="alertdialog" aria-modal="true" aria-labelledby="deleteModalTitle" style="max-width:420px;" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3 id="deleteModalTitle" style="font-weight:800; font-size:1.05rem; color:var(--text-main);">Konfirmasi Hapus Menu</h3>
            <button type="button" class="btn btn-outline modal-close-btn" onclick="closeDeleteModal()" aria-label="Tutup">&times;</button>
        </div>
        <div class="menu-confirm-body">
            <div id="deleteModalIcon" class="menu-confirm-icon danger">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
            </div>
            <div id="deleteModalMessage" style="font-size:0.9rem; color:var(--text-main); line-height:1.5;"></div>
            <div id="deleteModalHint" style="font-size:0.78rem; color:var(--text-muted); margin-top:8px; line-height:1.45;"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeDeleteModal()">Batal</button>
            <button type="button" id="btnDeactivateInstead" class="btn btn-outline" style="display:none;" onclick="deactivatePendingProduct()">Nonaktifkan Saja</button>
            <button type="button" id="btnConfirmDeleteProduct" class="btn btn-danger" style="flex:1;" onclick="confirmDeleteProduct()">Ya, Hapus Menu</button>
        </div>
    </div>
</div>

@push('scripts')
<script>
    const menuCrudConfig = {
        productsUrl: @js(route('owner.products.index')),
        productsSaveUrl: @js(route('owner.products.save')),
        productsToggleUrl: @js(route('owner.products.toggle')),
        productsDeleteUrl: @js(url('/api/owner/products')),
        isAdmin: @js($crudIsAdmin),
        ownerType: @js($crudOwnerType),
        scopeLabel: @js($crudScopeLabel),
        lockedCategoryId: @js($crudLockedCat?->id),
        onChangedCallback: @js($crudOnChanged),
    };

    let categoriesList = @js($crudCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'owner_type' => $c->owner_type])->values());
    let productsList = [];
    let currentProduct = null;
    let pendingDeleteProduct = null;

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function showMenuToast(message, isError = false) {
        let container = document.getElementById('toastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toastContainer';
            container.className = 'toast-container';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.className = 'toast' + (isError ? ' toast-error' : '');
        const ico = isError
            ? `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>`
            : `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><polyline points="20 6 9 17 4 12"/></svg>`;
        toast.innerHTML = `${ico} <span>${escapeHtml(message)}</span>`;
        container.appendChild(toast);

        setTimeout(() => toast.remove(), 3500);
    }

    function notifyMenuChanged() {
        const cb = menuCrudConfig.onChangedCallback;
        if (cb && typeof window[cb] === 'function') {
            window[cb]();
        }
    }

    function productFallback(product) {
        const isDrink = product
            ? product.owner_type === 'minuman'
            : (!menuCrudConfig.isAdmin && menuCrudConfig.ownerType === 'minuman');
        const bg   = isDrink ? 'linear-gradient(135deg,#ecfeff,#a5f3fc)' : 'linear-gradient(135deg,#fff7ed,#fed7aa)';
        const icon = isDrink
            ? `<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#0369a1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 8h1a4 4 0 0 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V8z"/><line x1="6" y1="2" x2="6" y2="4"/><line x1="10" y1="2" x2="10" y2="4"/><line x1="14" y1="2" x2="14" y2="4"/></svg>`
            : `<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#c2410c" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2l1.5 10h15L21 2"/><path d="M5 12v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8"/><path d="M9 7h6"/></svg>`;
        return `<div class="prod-cover-fallback" style="background:${bg};">${icon}</div>`;
    }

    function productCover(product) {
        if (product && product.image_url) {
            return `<img src="${escapeHtml(product.image_url)}" alt="${escapeHtml(product.name)}"
                         style="width:100%;height:100%;object-fit:cover;"
                         onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                    <div style="display:none;">${productFallback(product)}</div>`;
        }
        return productFallback(product);
    }

    function updatePhotoPreview(src, note) {
        const box = document.getElementById('photoPreviewBox');
        const noteEl = document.getElementById('photoCurrentNote');
        if (!box) return;

        if (src) {
            box.innerHTML = `<img src="${escapeHtml(src)}" style="width:100%;height:100%;object-fit:cover;" alt="preview">`;
        } else {
            const isDrink = currentProduct
                ? currentProduct.owner_type === 'minuman'
                : (!menuCrudConfig.isAdmin && menuCrudConfig.ownerType === 'minuman');
            const icon = isDrink
                ? `<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#0369a1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 8h1a4 4 0 0 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V8z"/><line x1="6" y1="2" x2="6" y2="4"/><line x1="10" y1="2" x2="10" y2="4"/><line x1="14" y1="2" x2="14" y2="4"/></svg>`
                : `<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#c2410c" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2l1.5 10h15L21 2"/><path d="M5 12v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8"/><path d="M9 7h6"/></svg>`;
            box.innerHTML = `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--surface-2);">${icon}</div>`;
        }

        if (noteEl) noteEl.textContent = note || '';
    }

    function previewPhoto(input) {
        const file = input.files && input.files[0];
        if (!file) return;

        if (file.size > 4 * 1024 * 1024) {
            showMenuToast('Ukuran foto ' + (file.size / 1048576).toFixed(1) + ' MB, maksimal 4 MB.', true);
            input.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = e => {
            updatePhotoPreview(e.target.result, 'Foto baru akan dipakai: ' + file.name);
            document.getElementById('prod_remove_photo').checked = false;
        };
        reader.readAsDataURL(file);
    }

    function syncPhotoPreview() {
        const url = document.getElementById('prod_image').value.trim();
        const remove = document.getElementById('prod_remove_photo').checked;

        if (remove) {
            updatePhotoPreview(null, 'Foto akan dihapus');
            return;
        }

        if (url) {
            updatePhotoPreview(url, 'Memakai URL foto');
        } else if (currentProduct && currentProduct.image_url && !currentProduct.image_external) {
            updatePhotoPreview(currentProduct.image_url, 'Foto saat ini, tidak berubah');
        } else {
            updatePhotoPreview(null, 'Tanpa foto, menu memakai ikon kategori');
        }
    }

    function populateCategoryField(selectedId = null) {
        const catField = document.getElementById('prod_category');
        if (!catField) return;

        if (catField.tagName === 'INPUT') {
            if (menuCrudConfig.lockedCategoryId) {
                catField.value = menuCrudConfig.lockedCategoryId;
            } else if (categoriesList.length > 0) {
                catField.value = categoriesList[0].id;
            }
            return;
        }

        catField.innerHTML = categoriesList
            .map(c => `<option value="${escapeHtml(c.id)}" ${selectedId && c.id == selectedId ? 'selected' : ''}>${escapeHtml(c.name)}</option>`)
            .join('');
    }

    function updateMenuCountChips() {
        const totalEl = document.getElementById('menuCountTotal');
        const activeEl = document.getElementById('menuCountActive');
        const lowEl = document.getElementById('menuCountLow');

        const total = productsList.length;
        const active = productsList.filter(p => p.is_active == 1).length;
        const low = productsList.filter(p => p.stock <= 5).length;

        if (totalEl) totalEl.textContent = `${total} menu`;
        if (activeEl) activeEl.textContent = `${active} aktif`;
        if (lowEl) {
            lowEl.textContent = `${low} stok kritis`;
            lowEl.style.display = low > 0 ? 'inline-flex' : 'none';
        }
    }

    async function loadProducts() {
        try {
            const res = await fetch(menuCrudConfig.productsUrl);
            const data = await res.json();
            if (data.success) {
                categoriesList = data.data.categories;
                productsList = data.data.products;
                updateMenuCountChips();
                filterOwnerProducts();
            } else {
                showMenuToast(data.message || 'Gagal memuat daftar menu', true);
            }
        } catch (e) {
            console.error(e);
            showMenuToast('Gagal memuat daftar menu', true);
        }
    }

    function filterOwnerProducts() {
        const filter = document.getElementById('stockFilter')?.value || 'all';
        renderProducts(filter);
    }

    function renderProducts(filter = 'all') {
        const container = document.getElementById('productGridList');
        if (!container) return;

        const search = (document.getElementById('ownerProductSearch')?.value || '').toLowerCase().trim();

        const filtered = productsList.filter(p => {
            const matchSearch = !search
                || p.name.toLowerCase().includes(search)
                || (p.category_name || '').toLowerCase().includes(search)
                || (p.description || '').toLowerCase().includes(search);
            if (!matchSearch) return false;

            if (filter === 'active') return p.is_active == 1;
            if (filter === 'inactive') return p.is_active != 1;
            if (filter === 'low') return p.stock <= 5;
            if (filter === 'empty') return p.stock <= 0;
            return true;
        });

        if (filtered.length === 0) {
            const emptyMsg = productsList.length === 0
                ? `Belum ada menu ${escapeHtml(menuCrudConfig.scopeLabel.toLowerCase())}. Klik "${escapeHtml(menuCrudConfig.isAdmin ? 'Tambah Menu' : 'Tambah Menu ' + menuCrudConfig.scopeLabel)}" untuk menambahkan.`
                : 'Tidak ada menu yang cocok dengan pencarian atau filter.';
            container.innerHTML = `
                <div style="text-align:center; padding:44px 20px; background:var(--card-bg); border-radius:16px; border:1px dashed var(--border-strong); grid-column:1/-1;">
                    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin:0 auto 10px; display:block;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <div style="font-size:0.88rem; font-weight:600; color:var(--text-faint); max-width:380px; margin:0 auto;">${emptyMsg}</div>
                </div>`;
            return;
        }

        const icoCheck = `<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>`;
        const icoOff   = `<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>`;
        const icoEdit  = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>`;
        const icoDel   = `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>`;
        const icoBox   = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>`;

        let html = '';
        filtered.forEach(p => {
            const isActive  = p.is_active == 1;
            const isFood    = p.owner_type !== 'minuman';
            const stockLow  = p.stock <= 5;
            const canDelete = p.sold_count == 0;

            html += `
            <div class="card owner-prod-card">
                <div class="prod-status-ribbon ${isActive ? 'active' : 'inactive'}">
                    ${isActive ? icoCheck : icoOff}
                    ${isActive ? 'Aktif' : 'Nonaktif'}
                </div>

                <div class="prod-cover">
                    ${productCover(p)}
                </div>

                <div class="prod-body">
                    <div class="prod-category-badge ${isFood ? 'food' : 'drink'}">
                        ${escapeHtml(p.category_name)}
                    </div>
                    <div class="prod-name">${escapeHtml(p.name)}</div>
                    ${p.description ? `<div class="menu-card-desc">${escapeHtml(p.description)}</div>` : ''}
                    <div class="prod-price">${formatMenuRupiah(p.price)}</div>
                </div>

                <div class="prod-stock-row">
                    ${icoBox}
                    <span>Stok:</span>
                    <span class="prod-stock-val ${stockLow ? 'low' : ''}">${p.stock}</span>
                    ${p.stock <= 0
                        ? `<span style="font-size:0.68rem; color:var(--danger-text); font-weight:700; margin-left:2px;">— Habis</span>`
                        : (stockLow ? `<span style="font-size:0.68rem; color:var(--danger-text); font-weight:700; margin-left:2px;">— Kritis</span>` : '')}
                </div>

                <div class="prod-actions">
                    <button type="button"
                            class="prod-action-btn ${isActive ? 'toggle-active' : 'toggle-inactive'}"
                            onclick="toggleActive(${p.id}, ${isActive ? 0 : 1})"
                            title="${isActive ? 'Nonaktifkan menu' : 'Aktifkan menu'}">
                        ${isActive ? icoCheck : icoOff}
                        ${isActive ? 'Aktif' : 'Nonaktif'}
                    </button>
                    <button type="button" class="prod-action-btn edit-btn" onclick="editProduct(${p.id})" title="Edit menu">
                        ${icoEdit} Edit
                    </button>
                    <button type="button" class="prod-action-btn delete-btn"
                            onclick="openDeleteModal(${p.id})"
                            title="${canDelete ? 'Hapus menu ini' : 'Sudah pernah terjual, klik untuk lihat opsi'}"
                            aria-label="Hapus ${escapeHtml(p.name)}"
                            ${canDelete ? '' : 'style="opacity:.5;"'}>
                        ${icoDel}
                    </button>
                </div>
            </div>`;
        });
        container.innerHTML = html;
    }

    function openProductModal() {
        const title = menuCrudConfig.isAdmin
            ? 'Tambah Menu Baru (Admin)'
            : 'Tambah Menu ' + menuCrudConfig.scopeLabel;
        document.getElementById('modalProductTitle').innerText = title;
        document.getElementById('prod_id').value = '';
        document.getElementById('prod_name').value = '';
        document.getElementById('prod_desc').value = '';
        document.getElementById('prod_price').value = '';
        document.getElementById('prod_stock').value = '50';
        document.getElementById('prod_image').value = '';
        document.getElementById('prod_photo').value = '';
        document.getElementById('prod_remove_photo').checked = false;
        currentProduct = null;

        document.getElementById('prod_active_yes').checked = true;
        populateCategoryField(null);

        updatePhotoPreview(null, 'Tanpa foto, menu memakai ikon kategori');
        document.getElementById('productModal').classList.add('active');
    }

    function editProduct(id) {
        const p = productsList.find(item => item.id == id);
        if (!p) return;

        document.getElementById('modalProductTitle').innerText = 'Edit Menu: ' + p.name;
        document.getElementById('prod_id').value = p.id;
        document.getElementById('prod_name').value = p.name;
        document.getElementById('prod_desc').value = p.description || '';
        document.getElementById('prod_price').value = p.price;
        document.getElementById('prod_stock').value = p.stock;
        document.getElementById('prod_image').value = p.image_external ? (p.image || '') : '';
        document.getElementById('prod_photo').value = '';
        document.getElementById('prod_remove_photo').checked = false;
        currentProduct = p;

        const activeRadio = document.querySelector(`input[name="prod_is_active"][value="${p.is_active ? '1' : '0'}"]`);
        if (activeRadio) activeRadio.checked = true;

        populateCategoryField(p.category_id);

        syncPhotoPreview();
        document.getElementById('productModal').classList.add('active');
    }

    function closeProductModal() {
        document.getElementById('productModal').classList.remove('active');
    }

    async function saveProduct(e) {
        e.preventDefault();

        const submitBtn = document.getElementById('btnSaveProduct');
        const originalLabel = submitBtn.innerText;
        submitBtn.disabled = true;
        submitBtn.innerText = 'Menyimpan...';

        const form = new FormData();
        form.append('id', document.getElementById('prod_id').value);
        form.append('category_id', document.getElementById('prod_category').value);
        form.append('name', document.getElementById('prod_name').value.trim());
        form.append('description', document.getElementById('prod_desc').value.trim());
        form.append('price', document.getElementById('prod_price').value);
        form.append('stock', document.getElementById('prod_stock').value);
        form.append('image', document.getElementById('prod_image').value.trim());
        form.append('remove_photo', document.getElementById('prod_remove_photo').checked ? '1' : '0');
        form.append('is_active', document.querySelector('input[name="prod_is_active"]:checked')?.value ?? '1');

        const fileInput = document.getElementById('prod_photo');
        if (fileInput.files && fileInput.files[0]) {
            form.append('photo', fileInput.files[0]);
        }

        try {
            const res = await fetch(menuCrudConfig.productsSaveUrl, { method: 'POST', body: form });
            const data = await res.json();

            if (data.success) {
                closeProductModal();
                await loadProducts();
                notifyMenuChanged();
                showMenuToast(data.message || 'Menu tersimpan');
            } else {
                const first = data.errors ? Object.values(data.errors).flat()[0] : null;
                showMenuToast('Gagal: ' + (first || data.message || 'tidak diketahui'), true);
            }
        } catch (err) {
            showMenuToast('Gagal: ' + err.message, true);
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerText = originalLabel;
        }
    }

    async function toggleActive(id, newStatus) {
        try {
            const res = await fetch(menuCrudConfig.productsToggleUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id, is_active: newStatus }),
            });
            const data = await res.json();
            if (data.success) {
                await loadProducts();
                notifyMenuChanged();
                showMenuToast(newStatus ? 'Menu diaktifkan & tampil ke pelanggan' : 'Menu dinonaktifkan');
            } else {
                showMenuToast(data.message || 'Gagal mengubah status menu', true);
            }
        } catch (e) {
            showMenuToast('Gagal mengubah status menu', true);
        }
    }

    function openDeleteModal(id) {
        const p = productsList.find(item => item.id == id);
        if (!p) return;

        pendingDeleteProduct = p;
        const iconEl = document.getElementById('deleteModalIcon');
        const msgEl = document.getElementById('deleteModalMessage');
        const hintEl = document.getElementById('deleteModalHint');
        const confirmBtn = document.getElementById('btnConfirmDeleteProduct');
        const deactivateBtn = document.getElementById('btnDeactivateInstead');
        const titleEl = document.getElementById('deleteModalTitle');

        if (p.sold_count > 0) {
            titleEl.textContent = 'Menu Tidak Dapat Dihapus';
            iconEl.className = 'menu-confirm-icon warning';
            msgEl.innerHTML = `Menu <strong>${escapeHtml(p.name)}</strong> sudah memiliki riwayat penjualan (<strong>${p.sold_count} item</strong>).`;
            hintEl.textContent = 'Menghapus menu ini akan merusak riwayat laporan penjualan. Anda dapat menonaktifkannya agar tidak tampil ke pelanggan.';
            confirmBtn.style.display = 'none';
            deactivateBtn.style.display = p.is_active == 1 ? '' : 'none';
        } else {
            titleEl.textContent = 'Konfirmasi Hapus Menu';
            iconEl.className = 'menu-confirm-icon danger';
            msgEl.innerHTML = `Hapus menu <strong>${escapeHtml(p.name)}</strong> secara permanen?`;
            hintEl.textContent = 'Tindakan ini tidak dapat dibatalkan dan menu akan langsung hilang dari daftar.';
            confirmBtn.style.display = '';
            confirmBtn.disabled = false;
            confirmBtn.textContent = 'Ya, Hapus Menu';
            deactivateBtn.style.display = 'none';
        }

        document.getElementById('deleteProductModal').classList.add('active');
    }

    function closeDeleteModal() {
        document.getElementById('deleteProductModal').classList.remove('active');
        pendingDeleteProduct = null;
    }

    async function deactivatePendingProduct() {
        if (!pendingDeleteProduct) return;
        const id = pendingDeleteProduct.id;
        closeDeleteModal();
        await toggleActive(id, 0);
    }

    async function confirmDeleteProduct() {
        if (!pendingDeleteProduct) return;

        const btn = document.getElementById('btnConfirmDeleteProduct');
        btn.disabled = true;
        btn.textContent = 'Menghapus...';

        try {
            const res = await fetch(menuCrudConfig.productsDeleteUrl + '/' + pendingDeleteProduct.id, { method: 'DELETE' });
            const data = await res.json();

            if (data.success) {
                closeDeleteModal();
                await loadProducts();
                notifyMenuChanged();
                showMenuToast(data.message || 'Menu berhasil dihapus');
            } else {
                showMenuToast(data.message || 'Gagal menghapus menu', true);
                btn.disabled = false;
                btn.textContent = 'Ya, Hapus Menu';
            }
        } catch (e) {
            showMenuToast('Gagal hapus menu: ' + e.message, true);
            btn.disabled = false;
            btn.textContent = 'Ya, Hapus Menu';
        }
    }

    function formatMenuRupiah(num) {
        return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(num);
    }

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            closeProductModal();
            closeDeleteModal();
        }
    });

    document.addEventListener('DOMContentLoaded', loadProducts);
</script>
@endpush
