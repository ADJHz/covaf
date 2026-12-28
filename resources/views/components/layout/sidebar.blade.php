@php
    $brandName = config('app.name', 'COVAF');
    $canViewUsers = auth()->check() && auth()->user()->hasPermission('users.view');
    $canViewRoles = auth()->check() && auth()->user()->hasPermission('roles.view');
    $canViewAudit = auth()->check() && auth()->user()->hasPermission('audit.view');
    $canViewSettings = auth()->check() && auth()->user()->hasPermission('settings.view');
    $showControlPanel = $canViewUsers || $canViewRoles || $canViewAudit || $canViewSettings;
    $controlPanelActive =
        request()->routeIs('admin.users') ||
        request()->routeIs('admin.roles') ||
        request()->routeIs('admin.audit') ||
        request()->routeIs('admin.settings');
@endphp

<aside id="desktop-sidebar" class="desktop-sidebar" aria-label="Barra lateral institucional">
    <div class="sidebar-inner">
        <div class="sidebar-brand">
            <a href="{{ route('home') }}" class="brand-link" aria-label="{{ $brandName }} - Inicio">
                <span class="brand-mark" aria-hidden="true">
                    <img src="{{ asset('login-policial.png') }}" alt="" width="40" height="40">
                </span>
                <span class="brand-copy text-white">
                    <strong>{{ $brandName }}</strong>
                    <small>Control Vehicular y Administración de Facturación</small>
                </span>
            </a>
        </div>

        <nav class="sidebar-nav" aria-label="Navegación principal">
            <a href="{{ route('home') }}" aria-label="Inicio" @class(['nav-link', 'is-active' => request()->routeIs('home')])
                @if (request()->routeIs('home')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M3 10.5 12 3l9 7.5M5.5 9.5V21h13V9.5M9 21v-6h6v6" stroke="currentColor" stroke-width="1.7"
                        stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <span>Inicio</span>
            </a>
            @auth
                @if ($showControlPanel)
                    <details class="control-panel" @if ($controlPanelActive) open @endif>
                        <summary class="nav-link control-panel-summary">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M4 4h6v6H4V4Zm10 0h6v6h-6V4ZM4 14h6v6H4v-6Zm10 0h6v6h-6v-6Z" stroke="currentColor"
                                    stroke-width="1.7" stroke-linejoin="round" />
                            </svg>
                            <span>Panel de control / Ajustes</span>
                            <svg class="control-panel-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="m6 8 4 4 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                    stroke-linejoin="round" />
                            </svg>
                        </summary>
                        <div class="control-panel-links">
                            @if ($canViewUsers)
                                <a href="{{ route('admin.users') }}" @class(['nav-link', 'is-active' => request()->routeIs('admin.users')])>
                                    <span>Usuarios</span>
                                </a>
                            @endif
                            @if ($canViewRoles)
                                <a href="{{ route('admin.roles') }}" @class(['nav-link', 'is-active' => request()->routeIs('admin.roles')])>
                                    <span>Roles y permisos</span>
                                </a>
                            @endif
                            @if ($canViewAudit)
                                <a href="{{ route('admin.audit') }}" @class(['nav-link', 'is-active' => request()->routeIs('admin.audit')])>
                                    <span>Auditoría</span>
                                </a>
                            @endif
                            @if ($canViewSettings)
                                <a href="{{ route('admin.settings') }}" @class([
                                    'nav-link',
                                    'is-active' => request()->routeIs('admin.settings'),
                                ])>
                                    <span>Ajustes</span>
                                </a>
                            @endif
                        </div>
                    </details>
                @endif
            @endauth

            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="nav-link w-full justify-center" aria-label="Cerrar sesión"
                        title="Cerrar sesión">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M10 5H5v14h5M14 8l4 4-4 4M18 12H9" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span>Cerrar sesión</span>
                    </button>
                </form>
            @else
                <a href="{{ route('login') }}" @class(['nav-link', 'is-active' => request()->routeIs('login')])>
                    Iniciar sesión
                </a>
            @endauth
        </nav>

        <div class="sidebar-status" aria-label="Estado del entorno">
            <span class="status-dot" aria-hidden="true"></span>
            <span class="status-copy">
                <strong>Entorno disponible</strong>
                <small>Laravel {{ app()->version() }}</small>
            </span>
        </div>
    </div>
</aside>

<div id="mobile-backdrop" class="mobile-backdrop" data-mobile-close hidden aria-hidden="true"></div>

<aside id="mobile-drawer" class="mobile-drawer" aria-label="Menú móvil" aria-hidden="true" inert>
    <div class="mobile-drawer-header">
        <a href="{{ route('home') }}" class="brand-link" aria-label="{{ $brandName }} - Inicio">
            <span class="brand-mark" aria-hidden="true">
                <img src="{{ asset('login-policial.png') }}" alt="" width="40" height="40">
            </span>
            <span class="brand-copy">
                <strong>{{ $brandName }}</strong>
                <small>Control Vehicular y Administración de Facturación</small>
            </span>
        </a>
        <button type="button" class="icon-button" data-mobile-close aria-label="Cerrar menú">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            </svg>
        </button>
    </div>

    <nav class="mobile-nav" aria-label="Navegación principal móvil">
        <a href="{{ route('home') }}" aria-label="Inicio" @class(['nav-link', 'is-active' => request()->routeIs('home')])
            @if (request()->routeIs('home')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M3 10.5 12 3l9 7.5M5.5 9.5V21h13V9.5M9 21v-6h6v6" stroke="currentColor" stroke-width="1.7"
                    stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <span>Inicio</span>
        </a>
        @auth
            @if ($showControlPanel)
                <details class="control-panel" @if ($controlPanelActive) open @endif>
                    <summary class="nav-link control-panel-summary">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M4 4h6v6H4V4Zm10 0h6v6h-6V4ZM4 14h6v6H4v-6Zm10 0h6v6h-6v-6Z" stroke="currentColor"
                                stroke-width="1.7" />
                        </svg>
                        <span>Panel de control / Ajustes</span>
                    </summary>
                    <div class="control-panel-links">
                        @if ($canViewUsers)
                            <a href="{{ route('admin.users') }}" class="nav-link">Usuarios</a>
                        @endif
                        @if ($canViewRoles)
                            <a href="{{ route('admin.roles') }}" class="nav-link">Roles y permisos</a>
                        @endif
                        @if ($canViewAudit)
                            <a href="{{ route('admin.audit') }}" class="nav-link">Auditoría</a>
                        @endif
                        @if ($canViewSettings)
                            <a href="{{ route('admin.settings') }}" class="nav-link">Ajustes</a>
                        @endif
                    </div>
                </details>
            @endif
        @endauth
    </nav>
</aside>
