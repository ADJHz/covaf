<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', config('app.name', 'COVAF'))</title>

        <script>
            (() => {
                const savedTheme = localStorage.getItem('covaf.theme');
                const theme = savedTheme === 'dark' ? 'dark' : 'light';
                document.documentElement.dataset.theme = theme;
            })();
        </script>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="auth-page overflow-x-hidden">
        <a href="#main-content" class="skip-link">Saltar al contenido principal</a>

        <header class="auth-header">
            <a href="{{ route('home') }}" class="auth-brand" aria-label="{{ config('app.name', 'COVAF') }} - Inicio">
                <img src="{{ asset('login-policial.png') }}" alt="" width="52" height="52">
                <span>
                    <strong>{{ config('app.name', 'COVAF') }}</strong>
                    <small>Control Vehicular y Administración de Facturación</small>
                </span>
            </a>

            <button type="button" class="icon-button" data-theme-toggle aria-label="Cambiar tema">
                <svg class="theme-icon theme-icon-light" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="1.8"/>
                    <path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                <svg class="theme-icon theme-icon-dark" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M20 15.1A8.5 8.5 0 0 1 8.9 4a8.5 8.5 0 1 0 11.1 11.1Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                </svg>
            </button>
        </header>

        <main id="main-content" tabindex="-1">
            @yield('content')
        </main>
    </body>
</html>
