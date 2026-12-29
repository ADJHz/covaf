<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', config('app.name', 'Laravel'))</title>

        <script>
            (() => {
                let savedTheme = null;
                try {
                    savedTheme = localStorage.getItem('covaf.theme');
                    document.documentElement.dataset.sidebarCollapsed =
                        localStorage.getItem('covaf.sidebarCollapsed') === 'true' ? 'true' : 'false';
                } catch {
                    document.documentElement.dataset.sidebarCollapsed = 'false';
                }

                document.documentElement.dataset.theme = savedTheme === 'dark' ? 'dark' : 'light';
            })();
        </script>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="overflow-x-hidden">
        <a href="#main-content" class="skip-link">Saltar al contenido principal</a>

        <div id="app-shell" class="app-shell min-h-screen">
            <x-layout.sidebar />

            <div class="app-main min-w-0">
                <x-layout.header :title="$title ?? 'Panel'" />

                <main id="main-content" class="main-content mx-auto w-full max-w-7xl" tabindex="-1">
                    {{ $slot ?? '' }}
                    @yield('content')
                </main>

                <x-layout.footer />
            </div>
        </div>
    </body>
</html>
