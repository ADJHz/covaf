@php
    $brandName = config('app.name', 'COVAF');
    $canViewUsers = auth()->check() && auth()->user()->hasPermission('users.view');
    $canViewRoles = auth()->check() && auth()->user()->hasPermission('roles.view');
    $canViewAudit = auth()->check() && auth()->user()->hasPermission('audit.view');
    $canViewSettings = auth()->check() && auth()->user()->hasPermission('settings.view');
    $showControlPanel = $canViewUsers || $canViewRoles || $canViewAudit || $canViewSettings;
    $canViewBilling = auth()->check() && auth()->user()->hasPermission('billing.view');
    $canViewBillingDocuments = auth()->check() && auth()->user()->hasPermission('billing.documents.view');
    $showBilling = $canViewBilling || $canViewBillingDocuments;
    $controlPanelActive =
        request()->routeIs('admin.users') ||
        request()->routeIs('admin.roles') ||
        request()->routeIs('admin.audit') ||
        request()->routeIs('admin.settings');
    $billingActive = request()->routeIs('billing.*');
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
                @if ($showBilling)
                    <details class="control-panel" @if ($billingActive) open @endif>
                        <summary class="nav-link control-panel-summary">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M4 5.5h16v13H4zM8 9h8M8 12h8M8 15h5" stroke="currentColor" stroke-width="1.7"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span>Facturación</span>
                            <svg class="control-panel-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="m6 8 4 4 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                    stroke-linejoin="round" />
                            </svg>
                        </summary>
                        <div class="control-panel-links">
                            @if ($canViewBilling)
                                <a href="{{ route('billing.dashboard') }}" @class([
                                    'nav-link',
                                    'is-active' => request()->routeIs('billing.dashboard'),
                                ])>
                                    <span>Resumen</span>
                                </a>
                                <a href="{{ route('billing.imports') }}" @class([
                                    'nav-link',
                                    'is-active' => request()->routeIs('billing.imports'),
                                ])>
                                    <span>Importación Excel</span>
                                </a>
                                {{-- <a href="{{ route('billing.work-orders') }}" @class([
                                    'nav-link',
                                    'is-active' => request()->routeIs('billing.work-orders'),
                                ])>
                                    <span>Órdenes de trabajo</span>
                                </a> --}}
                                <a href="{{ route('billing.records') }}" @class([
                                    'nav-link',
                                    'is-active' => request()->routeIs('billing.records'),
                                ])>
                                    <span>Registro de oficios</span>
                                </a>
                            @endif
                            @if ($canViewBillingDocuments)
                                <a href="{{ route('billing.documents') }}" @class([
                                    'nav-link',
                                    'is-active' => request()->routeIs('billing.documents'),
                                ])>
                                    <span>Documentos</span>
                                </a>
                            @endif
                            <a href="{{ route('billing.catalogs') }}" @class([
                                'nav-link',
                                'is-active' => request()->routeIs('billing.catalogs'),
                            ])>
                                <span>Catálogos</span>
                            </a>
                            </a>
                        </div>
                    </details>
                @endif
            @endauth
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
            @if ($showBilling)
                <details class="control-panel" @if ($billingActive) open @endif>
                    <summary class="nav-link control-panel-summary">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M4 5.5h16v13H4zM8 9h8M8 12h8M8 15h5" stroke="currentColor" stroke-width="1.7"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <span>Facturación</span>
                    </summary>
                    <div class="control-panel-links">
                        @if ($canViewBilling)
                            <a href="{{ route('billing.dashboard') }}" @class([
                                'nav-link',
                                'is-active' => request()->routeIs('billing.dashboard'),
                            ])>Resumen</a>
                            <a href="{{ route('billing.imports') }}" @class([
                                'nav-link',
                                'is-active' => request()->routeIs('billing.imports'),
                            ])>Importación Excel</a>
                            <a href="{{ route('billing.work-orders') }}" @class([
                                'nav-link',
                                'is-active' => request()->routeIs('billing.work-orders'),
                            ])>Órdenes de
                                trabajo</a>
                            <a href="{{ route('billing.catalogs') }}" @class([
                                'nav-link',
                                'is-active' => request()->routeIs('billing.catalogs'),
                            ])>Catálogos</a>
                            <a href="{{ route('billing.records') }}" @class([
                                'nav-link',
                                'is-active' => request()->routeIs('billing.records'),
                            ])>Registro de oficios</a>
                        @endif
                        @if ($canViewBillingDocuments)
                            <a href="{{ route('billing.documents') }}" @class([
                                'nav-link',
                                'is-active' => request()->routeIs('billing.documents'),
                            ])>Documentos</a>
                        @endif
                    </div>
                </details>
            @endif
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
