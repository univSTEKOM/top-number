<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk | {{ config('app.name', 'Top Number') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=manrope:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .login-page { min-height: 100vh; min-height: 100dvh; display: flex; align-items: center; justify-content: center; padding: 32px 0 32px 56%; background: #1c1a70 url('{{ asset('images/background-login-d.png') }}') center / cover no-repeat; font-family: 'Manrope', sans-serif; }
        .login-card { width: calc(100% - 48px); max-width: 420px; padding: 38px; border: 1px solid rgba(255,255,255,.26); border-radius: 24px; background: rgba(16, 22, 72, .88); color: #fff; box-shadow: 0 24px 70px rgba(8, 10, 55, .35); backdrop-filter: blur(16px); }
        .login-logo { display: block; width: 190px; max-width: 100%; height: auto; margin-bottom: 30px; }
        .login-card h1 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -.03em; }
        .login-subtitle { margin: 8px 0 28px; color: #c9d2f5; font-size: 14px; line-height: 1.6; }
        .login-field { margin-bottom: 18px; }
        .login-card label { display: block; margin-bottom: 8px; color: #edf1ff; font-size: 13px; font-weight: 700; }
        .login-card .login-input { display: block; width: 100%; min-height: 48px; padding: 11px 14px; border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; color: #172554; }
        .login-card .login-input:focus { border-color: #719cff; box-shadow: 0 0 0 4px rgba(113,156,255,.25); outline: none; }
        .login-input::placeholder { color: transparent; }
        .login-input-wrap { position: relative; }
        .login-input-icon { display: none; }
        .login-card .login-input-password { padding-right: 52px; }
        .password-toggle { position: absolute; right: 4px; top: 50%; transform: translateY(-50%); display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; padding: 0; border: 0; background: transparent; color: #64748b; cursor: pointer; }
        .password-toggle svg { width: 20px; height: 20px; }
        .password-toggle .eye-slash { display: block; }
        .password-toggle[aria-pressed="true"] .eye-slash { display: none; }
        .password-toggle:focus-visible { outline: 2px solid #315fbc; outline-offset: 2px; border-radius: 4px; }
        .login-options { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin: 6px 0 24px; font-size: 13px; }
        .login-options .remember-label { display: inline-flex; align-items: center; gap: 8px; margin: 0; font-weight: 500; }
        .login-options input { width: 16px; height: 16px; padding: 0; accent-color: #ff8a16; }
        .login-options a { color: #dbe6ff; text-decoration: underline; text-underline-offset: 3px; }
        .login-button { width: 100%; min-height: 48px; border: 0; border-radius: 12px; background: linear-gradient(110deg, #ff9b22, #ff6b10); color: #fff; font: inherit; font-weight: 800; cursor: pointer; box-shadow: 0 8px 20px rgba(255, 109, 16, .25); }
        .login-button:hover { filter: brightness(1.08); }
        .login-button:active { filter: brightness(.82); }
        .login-button:disabled { filter: brightness(.82); cursor: wait; }
        .login-button:focus-visible, .login-options a:focus-visible { outline: 3px solid #fff; outline-offset: 3px; }
        .login-errors { margin-top: 7px; color: #fecaca; font-size: 13px; }
        .login-status { margin-bottom: 18px; color: #bbf7d0; font-size: 13px; }
        @media (max-width: 640px) { .login-page { justify-content: center; padding: 24px 18px; background-image: url('{{ asset('images/background-login-m.png') }}'); background-position: center; } .login-card { width: 100%; padding: 28px 24px; background: rgba(16, 22, 72, .93); } .login-card .login-field > label { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; } .login-card .login-input { padding-left: 44px; } .login-input::placeholder { color: #64748b; opacity: 1; } .login-input-icon { display: block; position: absolute; left: 14px; top: 50%; width: 19px; height: 19px; transform: translateY(-50%); color: #64748b; pointer-events: none; } }
    </style>
</head>
<body>
    <main class="login-page">
        <section class="login-card" aria-labelledby="login-title">
            <img class="login-logo" src="{{ asset('images/topnumber-refined-dark.png') }}" alt="Top Number">
            <h1 id="login-title">Selamat datang</h1>
            <p class="login-subtitle">Masuk ke akun Anda untuk melanjutkan.</p>

            <x-auth-session-status class="login-status" :status="session('status')" />
            <form id="login-form" method="POST" action="{{ route('login') }}">
                @csrf
                <div class="login-field">
                    <label for="email">Email</label>
                    <div class="login-input-wrap">
                        <svg class="login-input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        <input class="login-input" id="email" type="email" name="email" value="{{ old('email') }}" placeholder="Email" required autofocus autocomplete="username">
                    </div>
                    <x-input-error :messages="$errors->get('email')" class="login-errors" />
                </div>
                <div class="login-field">
                    <label for="password">Password</label>
                    <div class="login-input-wrap">
                        <svg class="login-input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                        <input class="login-input login-input-password" id="password" type="password" name="password" placeholder="Password" required autocomplete="current-password">
                        <button class="password-toggle" type="button" aria-controls="password" aria-label="Tampilkan password" aria-pressed="false">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="M3 3 21 21" stroke-width="2.5"/></svg>
                        </button>
                    </div>
                    <x-input-error :messages="$errors->get('password')" class="login-errors" />
                </div>
                <div class="login-options">
                    <label class="remember-label" for="remember_me">
                        <input id="remember_me" type="checkbox" name="remember">
                        <span>Ingat saya</span>
                    </label>
                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}">Lupa password?</a>
                    @endif
                </div>
                <button class="login-button" type="submit">Masuk</button>
            </form>
        </section>
    </main>
    <script>
        const passwordInput = document.getElementById('password');
        const passwordToggle = document.querySelector('.password-toggle');
        const loginForm = document.getElementById('login-form');
        const loginButton = loginForm.querySelector('.login-button');
        passwordToggle.addEventListener('click', () => {
            const isVisible = passwordInput.type === 'password';
            passwordInput.type = isVisible ? 'text' : 'password';
            passwordToggle.setAttribute('aria-label', isVisible ? 'Sembunyikan password' : 'Tampilkan password');
            passwordToggle.setAttribute('aria-pressed', String(isVisible));
        });
        loginForm.addEventListener('submit', () => {
            loginButton.disabled = true;
            loginButton.textContent = 'Memproses...';
            loginButton.setAttribute('aria-busy', 'true');
        });
        window.addEventListener('pageshow', () => {
            loginButton.disabled = false;
            loginButton.textContent = 'Masuk';
            loginButton.removeAttribute('aria-busy');
        });
    </script>
</body>
</html>


