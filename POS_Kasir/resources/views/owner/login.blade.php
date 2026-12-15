@extends('layouts.app')

@section('title', 'Login Owner - ' . config('app.name'))

@section('body-class', 'portal-login')

@push('head')
<style>
    .portal-login { background: var(--bg-main); color: var(--text-main); font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; }
    .portal-login .portal-shell { min-height: 100vh; min-height: 100dvh; display: flex; align-items: center; justify-content: center; padding: 32px 16px; position: relative; isolation: isolate; overflow: hidden; }
    .portal-shell::before { content: ''; position: absolute; inset: -6px; z-index: -1; background: url('{{ asset('assets/images/ChatGPT-Image-Oct-2_-2026_-09_13_14-PM-1.png') }}') center / cover; opacity: .17; filter: blur(4px); }
    .portal-login .portal-card { background: var(--card-bg); width: 100%; max-width: 440px; padding: 36px 32px; border: 1px solid var(--border-color); border-radius: 18px; box-shadow: 0 16px 40px rgba(37,56,45,.08); }
    .portal-theme-toggle { position: absolute; top: 16px; right: 16px; }
    .portal-heading { text-align: center; margin-bottom: 22px; }
    .portal-logo { display: block; width: 132px; height: auto; margin: -8px auto 10px; }
    .portal-brand { font-size: 11px; font-weight: 700; letter-spacing: .08em; margin-bottom: 4px; }
    .portal-heading h1 { font-size: 24px; line-height: 1.2; font-weight: 700; margin: 0; }
    .portal-heading p { font-size: 13px; line-height: 1.4; color: var(--text-muted); margin: 8px 0 0; }
    .portal-login .form-group { margin-bottom: 16px; }
    .portal-login .form-label { color: var(--text-main); font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    .portal-login .form-control { height: 48px; border: 1px solid var(--border-color); border-radius: 8px; padding: 0 14px; font-size: 14px; background: var(--card-bg); }
    .portal-login .password-field input { padding-right: 48px; }
    .portal-login .password-toggle { color: var(--text-muted); }
    .portal-login .portal-submit { width: 100%; min-height: 50px; margin-top: 4px; border-radius: 8px; background: var(--primary); color: white; font-size: 15px; font-weight: 600; }
    .portal-login .portal-submit.is-loading { opacity: .85; }
    .portal-error { margin-bottom: 12px; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--tint-danger-border); background: var(--tint-danger); color: var(--danger-text); font-size: 13px; }
    .portal-quick { border-top: 1px dashed var(--border-color); margin-top: 20px; padding-top: 18px; text-align: center; }
    .portal-quick-title { font-size: 12px; color: var(--text-muted); margin-bottom: 12px; }
    .portal-quick-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .portal-login .portal-quick-button { min-height: 40px; padding: 8px; background: var(--tint-success); border: 1px solid var(--border-color); border-radius: 8px; color: var(--text-main); font-size: 12px; font-weight: 600; cursor: pointer; }
    .portal-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 5px; background: var(--primary); }
    .portal-back { display: inline-block; margin-top: 24px; color: var(--text-muted); text-decoration: none; font-size: 13px; font-weight: 600; }
    .portal-login button:focus-visible, .portal-login a:focus-visible { outline: 3px solid #496a50; outline-offset: 3px; }
    @media(max-width: 480px) { .portal-login .portal-card { padding: 28px 22px; } }
</style>
@endpush

@section('content')
    <main class="portal-shell">
        <x-theme-toggle class="portal-theme-toggle" />
        <div class="portal-card">
            <div class="portal-heading">
                <x-brand-logo full size="132" alt="Taman Cafe — Coffee &amp; Garden" class="portal-logo" />
                <h1>Portal Owner &amp; Kasir</h1>
                <p>Masuk untuk memantau pesanan real-time, KDS dapur &amp; laporan bisnis.</p>
            </div>

            <div id="loginError" class="portal-error" role="alert" @unless($errors->has('login')) hidden @endunless>{{ $errors->first('login') }}</div>

            <form id="loginForm" method="POST" action="{{ route('login') }}" onsubmit="handleLogin(event)" novalidate>
                @csrf

                <div class="form-group">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" id="username" name="username" class="form-control"
                           value="{{ old('username') }}" placeholder="owner_makanan / admin_kasir / dapur"
                           autocomplete="username" autocapitalize="none" spellcheck="false" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" class="form-control"
                               placeholder="••••••••" autocomplete="current-password" required>
                        <button type="button" class="password-toggle" id="togglePassword"
                                onclick="togglePasswordVisibility()" aria-label="Lihat password"
                                title="Lihat password"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                </div>

                <button type="submit" id="btnLogin" class="btn portal-submit">
                    <span id="btnLoginText">Masuk ke Dashboard</span>
                </button>
            </form>

            <div class="portal-quick">
                <div class="portal-quick-title">ϟ Akses Cepat Demo (1-Click Login):</div>
                <div class="portal-quick-grid" style="grid-template-columns: 1fr 1fr;">
                    <button type="button" class="portal-quick-button" onclick="quickLogin('owner_makanan')">
                        <span class="portal-dot" style="background:#9b641c"></span>Owner Makanan
                    </button>
                    <button type="button" class="portal-quick-button" onclick="quickLogin('owner_minuman')">
                        <span class="portal-dot" style="background:#2f7a4d"></span>Owner Minuman
                    </button>
                    <button type="button" class="portal-quick-button" onclick="quickLogin('admin_kasir')">
                        <span class="portal-dot" style="background:#285c83"></span>Kasir / Admin
                    </button>
                    <button type="button" class="portal-quick-button" onclick="quickLogin('dapur')">
                        <span class="portal-dot" style="background:#7c3aed"></span>Dapur / KDS
                    </button>
                </div>
                <div>
                    <a href="{{ route('menu') }}" class="portal-back">&larr; Kembali ke Menu Pelanggan</a>
                </div>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script>
        function quickLogin(role) {
            document.getElementById('username').value = role;
            document.getElementById('password').value = 'password123';
            document.getElementById('loginForm').requestSubmit();
        }

        function togglePasswordVisibility() {
            const input = document.getElementById('password');
            const btn = document.getElementById('togglePassword');
            const revealed = input.type === 'text';
            const label = revealed ? 'Lihat password' : 'Sembunyikan password';

            input.type = revealed ? 'password' : 'text';
            btn.setAttribute('aria-pressed', String(!revealed));
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
        }

        function showLoginError(message) {
            const box = document.getElementById('loginError');
            box.textContent = message;
            box.hidden = !message;
        }

        function handleLogin(e) {
            const btn = document.getElementById('btnLogin');
            const username = document.getElementById('username');
            const password = document.getElementById('password');

            if (btn.disabled) {
                e.preventDefault();
                return;
            }

            username.value = username.value.trim();
            password.value = password.value.trim();

            if (!username.value || !password.value) {
                e.preventDefault();
                showLoginError('Username dan password wajib diisi.');
                return;
            }

            showLoginError('');
            btn.disabled = true;
            btn.classList.add('is-loading');
            document.getElementById('btnLoginText').textContent = 'Memeriksa...';
        }

        window.addEventListener('pageshow', function () {
            const btn = document.getElementById('btnLogin');
            btn.disabled = false;
            btn.classList.remove('is-loading');
            document.getElementById('btnLoginText').textContent = 'Masuk ke Dashboard';
        });
    </script>
@endpush
