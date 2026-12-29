@props(['title' => 'Panel'])

@php
    $user = auth()->user();
    $userName = $user?->name ?? '';
    $userEmail = $user?->email ?? '';
    $userId = (string) ($user?->id ?? '');
    $userAvatar = $user?->avatar_path ? asset('storage/'.$user->avatar_path) : '';
    $userInitial = mb_strtoupper(mb_substr($userName, 0, 1));
@endphp

<div
    id="app-header"
    class="app-header-mount"
    data-title="{{ $title }}"
    data-user-name="{{ $userName }}"
    data-user-email="{{ $userEmail }}"
    data-user-id="{{ $userId }}"
    data-user-avatar="{{ $userAvatar }}"
>
    <header class="institutional-header">
        <div class="header-inner">
            <div class="header-leading">
                <button
                    type="button"
                    class="icon-button mobile-menu-button"
                    data-mobile-open
                    aria-controls="mobile-drawer"
                    aria-expanded="false"
                    aria-label="Abrir menú principal"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                    </svg>
                </button>
                <button
                    type="button"
                    class="icon-button desktop-sidebar-toggle"
                    data-sidebar-toggle
                    aria-controls="desktop-sidebar"
                    aria-expanded="false"
                    aria-label="Contraer barra lateral"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2.5" stroke="currentColor" stroke-width="1.8" />
                        <path d="M9 4v16M14 9l-3 3 3 3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                </button>
                <div class="header-title">
                    <span>Panel institucional</span>
                    <h1>{{ $title }}</h1>
                </div>
            </div>
            <div class="header-actions">
                <button
                    type="button"
                    class="icon-button theme-toggle"
                    data-theme-toggle
                    aria-pressed="false"
                    aria-label="Cambiar tema"
                >
                    <svg class="theme-icon theme-icon-light" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="1.8" />
                        <path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <svg class="theme-icon theme-icon-dark" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M20 15.1A8.5 8.5 0 0 1 8.9 4a8.5 8.5 0 1 0 11.1 11.1Z" stroke="currentColor" stroke-width="1.8" />
                    </svg>
                </button>
                <span class="environment-badge hidden sm:inline-flex">
                    <span aria-hidden="true"></span>
                    Disponible
                </span>
                <button type="button" class="icon-button relative" aria-expanded="false" aria-label="Notificaciones">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
                <button
                    type="button"
                    class="flex items-center gap-2 rounded-lg p-1 text-white"
                    aria-expanded="false"
                    aria-haspopup="menu"
                >
                    <span class="inline-grid h-8 w-8 shrink-0 place-items-center overflow-hidden rounded-full bg-institution-soft text-xs font-bold text-institution-strong">
                        @if ($userAvatar)
                            <img src="{{ $userAvatar }}" alt="" width="32" height="32" decoding="async" />
                        @else
                            {{ $userInitial ?: 'U' }}
                        @endif
                    </span>
                    <span class="hidden max-w-32 truncate text-sm font-semibold md:block">{{ $userName ?: 'Usuario' }}</span>
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="m5 7 5 5 5-5H5Z" />
                    </svg>
                </button>
            </div>
        </div>
    </header>
</div>
