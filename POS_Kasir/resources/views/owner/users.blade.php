@extends('layouts.app')

@section('title', 'Manajemen Pengguna - ' . config('app.name'))

@section('content')
    @include('owner.partials.navbar', [
        'current' => 'users',
        'title'   => 'Manajemen Pengguna',
    ])

    <style>
        .usr-page { padding: 24px 0 40px; }
        .usr-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }
        .usr-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--text-main);
            letter-spacing: -0.02em;
            line-height: 1.2;
        }
        .usr-sub {
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-top: 3px;
            font-weight: 500;
        }
        .usr-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
        }
        .usr-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
        }
        .usr-table th {
            padding: 10px 14px;
            text-align: left;
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--text-muted);
            border-bottom: 1.5px solid var(--border-color);
            background: var(--surface-2);
            white-space: nowrap;
        }
        .usr-table td {
            padding: 12px 14px;
            border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
            color: var(--text-main);
        }
        .usr-table tbody tr:last-child td { border-bottom: none; }
        .usr-table tbody tr:hover { background: var(--surface-2); }
        .usr-actions {
            display: flex;
            gap: 6px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }
        .usr-badge-role {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .usr-badge-admin {
            background: var(--tint-info, #dbeafe);
            color: var(--info-text, #1d4ed8);
        }
        .usr-badge-makanan {
            background: var(--tint-warning, #fef3c7);
            color: var(--warning-text, #b45309);
        }
        .usr-badge-minuman {
            background: var(--tint-success, #dcfce7);
            color: var(--success-text, #15803d);
        }
        .usr-badge-dapur {
            background: var(--surface-2);
            color: var(--text-muted);
        }
        .usr-self-tag {
            font-size: 0.68rem;
            font-weight: 700;
            color: var(--text-muted);
            margin-left: 6px;
        }
        .usr-alert {
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 0.82rem;
            font-weight: 600;
            margin-bottom: 16px;
            display: none;
        }
        .usr-alert.is-visible { display: block; }
        .usr-alert.is-success {
            background: var(--tint-success);
            color: var(--success-text);
            border: 1px solid var(--success-text);
        }
        .usr-alert.is-error {
            background: var(--tint-danger);
            color: var(--danger-text);
            border: 1px solid var(--danger-text);
        }
        .usr-form-error {
            background: var(--tint-danger);
            color: var(--danger-text);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 12px;
            display: none;
        }
        .usr-form-error.is-visible { display: block; }
        .usr-hint {
            font-size: 0.72rem;
            color: var(--text-muted);
            margin-top: 4px;
        }
    </style>

    <main class="container usr-page">
        <div class="usr-header">
            <div>
                <div class="usr-title">Manajemen Pengguna</div>
                <div class="usr-sub">Kelola akun Admin/Kasir, Owner Makanan, Owner Minuman, dan Dapur.</div>
            </div>
            <button type="button" id="btnAddUser" class="btn btn-primary btn-sm" onclick="openUserModal()"
                    style="display:inline-flex; align-items:center; gap:7px; padding:8px 16px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Tambah Pengguna
            </button>
        </div>

        <div id="userAlert" class="usr-alert" role="status" aria-live="polite"></div>

        <div class="usr-card">
            <div style="overflow-x:auto;">
                <table class="usr-table">
                    <thead>
                        <tr>
                            <th style="width:64px;">ID</th>
                            <th>Username</th>
                            <th>Nama Lengkap</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th style="text-align:right; width:170px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="userTableBody">
                        <tr>
                            <td colspan="6" style="text-align:center; padding:32px; color:var(--text-faint);">
                                Memuat data pengguna…
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    {{-- Modal Tambah / Edit Pengguna --}}
    <div class="modal-overlay" id="userModal" onclick="if (event.target === this) closeUserModal()">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="userModalTitle">
            <div class="modal-sheet-handle"></div>
            <div class="modal-header">
                <h3 id="userModalTitle" style="font-weight:800; font-size:1.15rem; color:var(--text-main);">Tambah Pengguna</h3>
                <button type="button" class="btn btn-outline modal-close-btn" onclick="closeUserModal()" aria-label="Tutup">&times;</button>
            </div>
            <form id="userForm" onsubmit="saveUser(event)">
                <div class="modal-body">
                    <input type="hidden" id="user_id">
                    <div id="userFormError" class="usr-form-error" role="alert"></div>

                    <div class="form-group">
                        <label class="form-label" for="user_username">Username</label>
                        <input type="text" id="user_username" class="form-control" maxlength="50" required autocomplete="off" placeholder="contoh: kasir1">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="user_name">Nama Lengkap</label>
                        <input type="text" id="user_name" class="form-control" maxlength="100" required autocomplete="off" placeholder="contoh: Budi Santoso">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="user_email">Email</label>
                        <input type="email" id="user_email" class="form-control" maxlength="100" required autocomplete="off" placeholder="contoh: budi@tamankafe.id">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="user_password" id="userPasswordLabel">Password</label>
                        <input type="password" id="user_password" class="form-control" minlength="6" autocomplete="new-password" placeholder="Minimal 6 karakter">
                        <div id="userPasswordHint" class="usr-hint">Wajib diisi minimal 6 karakter.</div>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="user_role">Role</label>
                        <select id="user_role" class="form-control" required>
                            <option value="admin">Admin/Kasir</option>
                            <option value="owner_makanan">Owner Makanan</option>
                            <option value="owner_minuman">Owner Minuman</option>
                            <option value="dapur">Dapur</option>
                        </select>
                        <div id="userRoleHint" class="usr-hint" style="display:none;"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeUserModal()">Batal</button>
                    <button type="submit" id="btnSaveUser" class="btn btn-primary" style="flex:1;">Simpan Pengguna</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        const userListUrl          = @js(route('owner.users.list'));
        const userStoreUrl         = @js(route('owner.users.store'));
        const userUpdateUrlPattern = @js(route('owner.users.update', ['id' => '__ID__']));
        const userDeleteUrlPattern = @js(route('owner.users.destroy', ['id' => '__ID__']));
        const currentUserId        = @js(auth()->id());
        const csrfToken            = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        const roleMeta = {
            admin:         { label: 'Admin/Kasir',   cls: 'usr-badge-admin' },
            owner_makanan: { label: 'Owner Makanan', cls: 'usr-badge-makanan' },
            owner_minuman: { label: 'Owner Minuman', cls: 'usr-badge-minuman' },
            dapur:         { label: 'Dapur',         cls: 'usr-badge-dapur' },
        };

        let users = [];

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, ch => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[ch]));
        }

        function showAlert(message, type = 'success') {
            const el = document.getElementById('userAlert');
            el.textContent = message;
            el.className = `usr-alert is-visible ${type === 'error' ? 'is-error' : 'is-success'}`;
            clearTimeout(window._userAlertTimer);
            window._userAlertTimer = setTimeout(() => {
                el.classList.remove('is-visible');
            }, 4500);
        }

        function showFormError(message) {
            const el = document.getElementById('userFormError');
            if (!message) {
                el.textContent = '';
                el.classList.remove('is-visible');
                return;
            }
            el.textContent = message;
            el.classList.add('is-visible');
        }

        function firstApiError(data, fallback) {
            if (data && data.errors && typeof data.errors === 'object') {
                const first = Object.values(data.errors).flat()[0];
                if (first) return first;
            }
            return (data && data.message) ? data.message : fallback;
        }

        function jsonHeaders(isMutating = false) {
            const headers = { 'Accept': 'application/json' };
            if (isMutating) {
                headers['Content-Type'] = 'application/json';
                if (csrfToken) headers['X-CSRF-TOKEN'] = csrfToken;
            }
            return headers;
        }

        async function loadUsers() {
            const tbody = document.getElementById('userTableBody');
            try {
                const res = await fetch(userListUrl, {
                    method: 'GET',
                    headers: jsonHeaders(false),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:28px; color:var(--danger-text);">${escapeHtml(firstApiError(data, 'Gagal memuat daftar pengguna.'))}</td></tr>`;
                    return;
                }
                users = Array.isArray(data.data?.users) ? data.data.users : [];
                renderUsers();
            } catch (err) {
                tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:28px; color:var(--danger-text);">Gagal memuat data pengguna: ${escapeHtml(err.message)}</td></tr>`;
            }
        }

        function renderUsers() {
            const tbody = document.getElementById('userTableBody');
            if (!users.length) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" style="text-align:center; padding:36px; color:var(--text-faint);">
                            Belum ada akun pengguna terdaftar.
                        </td>
                    </tr>`;
                return;
            }

            const adminCount = users.filter(u => u.role === 'admin').length;

            tbody.innerHTML = users.map(u => {
                const meta = roleMeta[u.role] || { label: u.role, cls: 'usr-badge-dapur' };
                const isSelf = Number(u.id) === Number(currentUserId);
                const isLastAdmin = u.role === 'admin' && adminCount <= 1;
                const deleteDisabled = isSelf || isLastAdmin;
                const deleteTitle = isSelf
                    ? 'Tidak dapat menghapus akun yang sedang login'
                    : (isLastAdmin ? 'Tidak dapat menghapus akun Admin terakhir' : 'Hapus pengguna');

                return `
                    <tr>
                        <td style="color:var(--text-faint); font-weight:700;">#${escapeHtml(u.id)}</td>
                        <td style="font-weight:700;">
                            ${escapeHtml(u.username)}
                            ${isSelf ? '<span class="usr-self-tag">(Anda)</span>' : ''}
                        </td>
                        <td>${escapeHtml(u.name)}</td>
                        <td style="color:var(--text-muted);">${escapeHtml(u.email)}</td>
                        <td><span class="usr-badge-role ${meta.cls}">${escapeHtml(meta.label)}</span></td>
                        <td>
                            <div class="usr-actions">
                                <button type="button" class="btn btn-outline btn-sm" onclick="openUserModal(${Number(u.id)})"
                                        style="display:inline-flex; align-items:center; gap:5px;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                    Edit
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm"
                                        onclick="deleteUser(${Number(u.id)})"
                                        ${deleteDisabled ? 'disabled' : ''}
                                        title="${escapeHtml(deleteTitle)}"
                                        style="display:inline-flex; align-items:center; gap:5px; ${deleteDisabled ? 'opacity:.5; cursor:not-allowed;' : ''}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                    Hapus
                                </button>
                            </div>
                        </td>
                    </tr>`;
            }).join('');
        }

        function openUserModal(id = null) {
            const user = id !== null ? users.find(u => Number(u.id) === Number(id)) : null;
            const isEdit = Boolean(user);

            document.getElementById('userModalTitle').textContent = isEdit
                ? `Edit Pengguna: ${user.username}`
                : 'Tambah Pengguna';
            document.getElementById('user_id').value = isEdit ? user.id : '';
            document.getElementById('user_username').value = isEdit ? user.username : '';
            document.getElementById('user_name').value = isEdit ? user.name : '';
            document.getElementById('user_email').value = isEdit ? user.email : '';
            document.getElementById('user_password').value = '';
            document.getElementById('user_role').value = isEdit ? user.role : 'owner_makanan';

            const roleSelect = document.getElementById('user_role');
            const roleHint = document.getElementById('userRoleHint');
            const adminCount = users.filter(u => u.role === 'admin').length;
            const isSelfAdmin = isEdit && Number(user.id) === Number(currentUserId) && user.role === 'admin';
            const isLastAdmin = isEdit && user.role === 'admin' && adminCount <= 1;

            if (isSelfAdmin) {
                roleSelect.disabled = true;
                roleHint.textContent = 'Admin tidak dapat mengubah role akunnya sendiri.';
                roleHint.style.display = 'block';
            } else if (isLastAdmin) {
                roleSelect.disabled = true;
                roleHint.textContent = 'Role Admin terakhir tidak dapat diubah agar sistem tidak kehilangan akses.';
                roleHint.style.display = 'block';
            } else {
                roleSelect.disabled = false;
                roleHint.textContent = '';
                roleHint.style.display = 'none';
            }

            const pwdInput = document.getElementById('user_password');
            const pwdLabel = document.getElementById('userPasswordLabel');
            const pwdHint = document.getElementById('userPasswordHint');

            if (isEdit) {
                pwdInput.required = false;
                pwdLabel.textContent = 'Password Baru (Opsional)';
                pwdHint.textContent = 'Kosongkan jika tidak ingin mengubah password lama.';
            } else {
                pwdInput.required = true;
                pwdLabel.textContent = 'Password';
                pwdHint.textContent = 'Wajib diisi minimal 6 karakter.';
            }

            document.getElementById('btnSaveUser').textContent = isEdit ? 'Simpan Perubahan' : 'Simpan Pengguna';
            showFormError('');

            document.getElementById('userModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeUserModal() {
            document.getElementById('userModal').classList.remove('active');
            document.body.style.overflow = '';
            showFormError('');
        }

        async function saveUser(e) {
            e.preventDefault();
            showFormError('');

            const id = document.getElementById('user_id').value.trim();
            const isEdit = id !== '';
            const password = document.getElementById('user_password').value;

            const payload = {
                username: document.getElementById('user_username').value.trim(),
                name: document.getElementById('user_name').value.trim(),
                email: document.getElementById('user_email').value.trim(),
                role: document.getElementById('user_role').value,
            };

            if (!isEdit || password !== '') {
                payload.password = password;
            }

            const url = isEdit
                ? userUpdateUrlPattern.replace('__ID__', encodeURIComponent(id))
                : userStoreUrl;
            const method = isEdit ? 'PUT' : 'POST';

            const btn = document.getElementById('btnSaveUser');
            btn.disabled = true;

            try {
                const res = await fetch(url, {
                    method,
                    headers: jsonHeaders(true),
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    showFormError(firstApiError(data, 'Gagal menyimpan data pengguna.'));
                    return;
                }
                closeUserModal();
                showAlert(isEdit ? 'Data pengguna berhasil diperbarui.' : 'Pengguna baru berhasil ditambahkan.');
                await loadUsers();
            } catch (err) {
                showFormError('Terjadi kesalahan jaringan: ' + err.message);
            } finally {
                btn.disabled = false;
            }
        }

        async function deleteUser(id) {
            const user = users.find(u => Number(u.id) === Number(id));
            if (!user) return;

            if (Number(user.id) === Number(currentUserId)) {
                showAlert('Tidak dapat menghapus akun yang sedang digunakan untuk login.', 'error');
                return;
            }

            const adminCount = users.filter(u => u.role === 'admin').length;
            if (user.role === 'admin' && adminCount <= 1) {
                showAlert('Tidak dapat menghapus akun Admin terakhir.', 'error');
                return;
            }

            if (!confirm(`Hapus akun "${user.username}" (${user.name})? Tindakan ini tidak dapat dibatalkan.`)) {
                return;
            }

            try {
                const url = userDeleteUrlPattern.replace('__ID__', encodeURIComponent(id));
                const res = await fetch(url, {
                    method: 'DELETE',
                    headers: jsonHeaders(true),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    showAlert(firstApiError(data, 'Gagal menghapus pengguna.'), 'error');
                    return;
                }
                showAlert(`Akun "${user.username}" berhasil dihapus.`);
                await loadUsers();
            } catch (err) {
                showAlert('Terjadi kesalahan jaringan: ' + err.message, 'error');
            }
        }

        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeUserModal(); });
        document.addEventListener('DOMContentLoaded', loadUsers);
    </script>
@endpush
