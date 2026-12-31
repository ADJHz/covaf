@extends('layouts.app')

@section('title', 'Facturación - ' . config('app.name', 'COVAF'))

@section('content')
    @php
        $billingPages = [
            'dashboard' => [
                'title' => 'Resumen de facturación',
                'description' => 'Consulta el estado de la matriz, los registros y los documentos generados.',
            ],
            'imports' => [
                'title' => 'Importación del libro Excel',
                'description' => 'Valida el libro de trabajo y revisa el resultado de cada importación.',
            ],
            'work-orders' => [
                'title' => 'Órdenes de trabajo',
                'description' => 'Busca y consulta las órdenes de trabajo importadas desde la hoja OT.',
            ],
            'catalogs' => [
                'title' => 'Catálogos de facturación',
                'description' => 'Administra los catálogos importados y sus registros.',
            ],
            'records' => [
                'title' => 'Registro de oficios',
                'description' => '',
            ],
            'documents' => [
                'title' => 'Documentos oficiales',
                'description' => 'Genera oficios y solicitudes conservando el formato de la plantilla original.',
            ],
        ];
        $billingPage = $billingPages[$page] ?? [
            'title' => 'Facturación',
            'description' => '',
        ];
    @endphp

    <div class="grid gap-6">
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="grid gap-1">
                <p class="text-xs font-bold uppercase tracking-wider text-institution">
                    Módulo de facturación
                </p>
                <h1 class="text-2xl font-bold text-slate-950 dark:text-white">
                    {{ $billingPage['title'] }}
                </h1>
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ $billingPage['description'] }}</p>
            </div>
            <div id="billing-page-actions" class="min-h-10 min-w-32"></div>
        </header>

        <div id="billing-page" class="{{ $page === 'documents' ? 'min-h-screen' : 'min-h-64' }}" data-page="{{ $page }}"
            data-can-view-billing="{{ auth()->user()->hasPermission('billing.view') ? 'true' : 'false' }}"
            data-can-import="{{ auth()->user()->hasPermission('billing.import') ? 'true' : 'false' }}"
            data-can-manage-catalogs="{{ auth()->user()->hasPermission('billing.catalogs.manage') ? 'true' : 'false' }}"
            data-can-manage-records="{{ auth()->user()->hasPermission('billing.records.manage') ? 'true' : 'false' }}"
            data-can-generate-documents="{{ auth()->user()->hasPermission('billing.documents.generate') ? 'true' : 'false' }}">
        </div>
    </div>
@endsection
