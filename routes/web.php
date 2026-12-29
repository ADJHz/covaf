<?php

use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if (Auth::check()) {
        return view('welcome');
    }

    return app(AuthenticatedSessionController::class)->create();
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('/', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store.alias');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware(['auth', 'active'])
    ->name('logout');

Route::middleware(['auth', 'active'])->prefix('admin')->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('admin.notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('admin.notifications.unread-count');
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('admin.notifications.read-all');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('admin.notifications.read');
    Route::post('/notifications/{notification}/archive', [NotificationController::class, 'archive'])->name('admin.notifications.archive');
});

Route::middleware(['auth', 'active'])->prefix('facturacion')->group(function (): void {
    Route::get('/dashboard', fn () => view('billing.page', ['page' => 'dashboard']))
        ->middleware('permission:billing.view')
        ->name('billing.dashboard');
    Route::get('/importacion', fn () => view('billing.page', ['page' => 'imports']))
        ->middleware('permission:billing.view')
        ->name('billing.imports');
    Route::get('/ordenes', fn () => view('billing.page', ['page' => 'work-orders']))
        ->middleware('permission:billing.view')
        ->name('billing.work-orders');
    Route::get('/catalogos', fn () => view('billing.page', ['page' => 'catalogs']))
        ->middleware('permission:billing.view')
        ->name('billing.catalogs');
    Route::get('/registro-oficios', fn () => view('billing.page', ['page' => 'records']))
        ->middleware('permission:billing.view')
        ->name('billing.records');
    Route::get('/documentos', fn () => view('billing.page', ['page' => 'documents']))
        ->middleware('permission:billing.documents.view')
        ->name('billing.documents');
});

Route::middleware(['auth', 'active'])->prefix('admin')->group(function (): void {
    Route::get('/users', fn () => view('admin.users'))->name('admin.users');
    Route::get('/roles', fn () => view('admin.roles'))->name('admin.roles');
    Route::get('/audit', fn () => view('admin.audit'))->name('admin.audit');
    Route::get('/settings', fn () => view('admin.settings'))->name('admin.settings');
});
