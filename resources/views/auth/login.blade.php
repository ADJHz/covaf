@extends('layouts.auth')

@section('title', 'Iniciar sesión - COVAF')

@section('content')
    <div class="login-shell">
        <section class="login-visual" aria-label="Identidad institucional">
            <div class="login-visual-content">
                <p class="login-eyebrow">Acceso seguro</p>
                <h1>{{ config('app.name', 'COVAF') }}</h1>
                <p class="login-full-name">Control Vehicular y Administración de Facturación</p>
                <p>Plataforma institucional para operaciones internas y consulta de información autorizada.</p>
                <img src="{{ asset('login-policial.png') }}" alt="Escudo institucional de la Secretaría de Seguridad del Estado de México" width="280" height="280">
            </div>
        </section>

        <section class="login-panel" aria-labelledby="login-title">
            <div class="login-card">
                <div>
                    <p class="login-kicker">Bienvenido</p>
                    <h2 id="login-title">Iniciar sesión</h2>
                    <p class="login-description">Ingresa tus credenciales para continuar.</p>
                </div>

                <form method="POST" action="{{ route('login.store.alias') }}" class="login-form">
                    @csrf

                    <div class="form-field">
                        <label for="email">Correo electrónico</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email') }}"
                            autocomplete="email"
                            required
                            autofocus
                            placeholder="usuario@dominio.gob.mx"
                            aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                        >
                        @error('email')
                            <p class="form-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="form-field">
                        <label for="password">Contraseña</label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            autocomplete="current-password"
                            required
                            placeholder="Ingresa tu contraseña"
                            aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                        >
                        @error('password')
                            <p class="form-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="login-options">
                        <label class="remember-option">
                            <input type="checkbox" name="remember" value="1">
                            <span>Recordar sesión</span>
                        </label>
                    </div>

                    <button type="submit" class="primary-button">Ingresar al sistema</button>
                </form>
            </div>
        </section>
    </div>
@endsection
