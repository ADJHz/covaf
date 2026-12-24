@extends('layouts.app')

@section('title', 'Inicio - ' . config('app.name', 'COVAF'))

@section('content')
    <section class="welcome-page" aria-labelledby="welcome-title">
        <div class="welcome-hero">
            <div>
                <p class="eyebrow">Panel general</p>
                <h2 id="welcome-title">Bienvenido al entorno institucional</h2>
                <p class="hero-copy">
                    Acceda a los módulos disponibles y consulte la información relevante desde una interfaz clara, segura y adaptable.
                </p>
            </div>
            <div class="hero-date" aria-label="Información de sesión">
                <span>Entorno</span>
                <strong>Plataforma activa</strong>
            </div>
        </div>

        <div class="summary-grid" aria-label="Resumen general">
            <article class="summary-card">
                <div class="summary-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M4 19V5m0 14h16M7.5 16v-4m4 4V8m4 8v-6m4 6V6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                </div>
                <div>
                    <p>Estado del sistema</p>
                    <strong>Operativo</strong>
                </div>
            </article>

            <article class="summary-card">
                <div class="summary-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z" stroke="currentColor" stroke-width="1.7"/>
                        <path d="M12 7v5l3 2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <div>
                    <p>Última actualización</p>
                    <strong>Reciente</strong>
                </div>
            </article>

            <article class="summary-card">
                <div class="summary-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 3 5 6v5c0 4.4 2.8 8.4 7 10 4.2-1.6 7-5.6 7-10V6l-7-3Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                        <path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <div>
                    <p>Acceso</p>
                    <strong>Protección activa</strong>
                </div>
            </article>
        </div>

        <div class="content-grid">
            <section class="panel-card" aria-labelledby="modules-title">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">Navegación</p>
                        <h3 id="modules-title">Módulos principales</h3>
                    </div>
                </div>
                <div class="module-list">
                    <a href="{{ route('home') }}" class="module-item" aria-current="page">
                        <span class="module-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M3 10.5 12 3l9 7.5M5.5 9.5V21h13V9.5M9 21v-6h6v6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span>
                            <strong>Inicio</strong>
                            <small>Resumen y acceso principal</small>
                        </span>
                        <svg class="module-arrow" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m9 5 7 7-7 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </a>
                </div>
            </section>

            <section class="panel-card information-panel" aria-labelledby="information-title">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">Información</p>
                        <h3 id="information-title">Acerca de este entorno</h3>
                    </div>
                </div>
                <p>
                    Esta interfaz presenta una estructura institucional adaptable. Los módulos y datos reales deben conectarse posteriormente a las rutas y servicios autorizados de la aplicación.
                </p>
                <div id="example-card"></div>
            </section>
        </div>
    </section>
@endsection
