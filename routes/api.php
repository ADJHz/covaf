<?php

use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\NotificationController;
use App\Http\Controllers\Api\Admin\PermissionController;
use App\Http\Controllers\Api\Admin\ProfileController;
use App\Http\Controllers\Api\Admin\RoleController;
use App\Http\Controllers\Api\Admin\SettingController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Billing\BillingCatalogController;
use App\Http\Controllers\Api\Billing\BillingDashboardController;
use App\Http\Controllers\Api\Billing\BillingDocumentController;
use App\Http\Controllers\Api\Billing\BillingImportController;
use App\Http\Controllers\Api\Billing\BillingRecordController;
use App\Http\Controllers\Api\Billing\BillingWorkOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware(['web', 'auth', 'active', 'throttle:intranet'])->group(function (): void {
    Route::get('users', [UserController::class, 'index'])->middleware('permission:users.view');
    Route::post('users', [UserController::class, 'store'])->middleware('permission:users.create');
    Route::get('users/{user}', [UserController::class, 'show'])->middleware('permission:users.view');
    Route::put('users/{user}', [UserController::class, 'update'])->middleware('permission:users.update');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete');
    Route::post('users/{user}/avatar', [UserController::class, 'avatar'])->middleware('permission:users.update');

    Route::get('roles', [RoleController::class, 'index'])->middleware('permission:roles.view');
    Route::post('roles', [RoleController::class, 'store'])->middleware('permission:roles.create');
    Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('permission:roles.view');
    Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete');

    Route::get('permissions', [PermissionController::class, 'index'])->middleware('permission:permissions.view');
    Route::post('permissions', [PermissionController::class, 'store'])->middleware('permission:permissions.create');
    Route::get('permissions/{permission}', [PermissionController::class, 'show'])->middleware('permission:permissions.view');
    Route::put('permissions/{permission}', [PermissionController::class, 'update'])->middleware('permission:permissions.update');
    Route::delete('permissions/{permission}', [PermissionController::class, 'destroy'])->middleware('permission:permissions.delete');

    Route::get('profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);
    Route::put('profile/password', [ProfileController::class, 'password']);
    Route::post('profile/avatar', [ProfileController::class, 'avatar']);
    Route::delete('profile/avatar', [ProfileController::class, 'removeAvatar']);

    Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.view');
    Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->middleware('permission:audit.view');

    Route::get('settings', [SettingController::class, 'index'])->middleware('permission:settings.view');
    Route::put('settings', [SettingController::class, 'update'])->middleware('permission:settings.update');

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead']);
});

Route::prefix('billing')->middleware(['web', 'auth', 'active', 'throttle:intranet'])->group(function (): void {
    Route::get('dashboard', BillingDashboardController::class)->middleware('permission:billing.view');

    Route::post('imports/preview', [BillingImportController::class, 'preview'])->middleware('permission:billing.import');
    Route::post('imports/{billingImport}/confirm', [BillingImportController::class, 'confirm'])->middleware('permission:billing.import');
    Route::get('imports', [BillingImportController::class, 'index'])->middleware('permission:billing.view');
    Route::get('imports/{billingImport}', [BillingImportController::class, 'show'])->middleware('permission:billing.view');
    Route::get('imports/{billingImport}/errors', [BillingImportController::class, 'errors'])->middleware('permission:billing.view');

    Route::get('catalogs', [BillingCatalogController::class, 'index'])->middleware('permission:billing.view');
    Route::post('catalogs', [BillingCatalogController::class, 'store'])->middleware('permission:billing.catalogs.manage');
    Route::put('catalogs/{billingCatalogItem}', [BillingCatalogController::class, 'update'])->middleware('permission:billing.catalogs.manage');
    Route::delete('catalogs/{billingCatalogItem}', [BillingCatalogController::class, 'destroy'])->middleware('permission:billing.catalogs.manage');

    Route::get('work-orders', [BillingWorkOrderController::class, 'index'])->middleware('permission:billing.view');
    Route::get('work-orders/{billingWorkOrder}', [BillingWorkOrderController::class, 'show'])->middleware('permission:billing.view');

    Route::get('records', [BillingRecordController::class, 'index'])->middleware('permission:billing.view');
    Route::put('work-orders/{billingWorkOrder}/record', [BillingRecordController::class, 'store'])->middleware('permission:billing.records.manage');

    Route::get('documents', [BillingDocumentController::class, 'index'])->middleware('permission:billing.documents.view');
    Route::get('documents/drafts', [BillingDocumentController::class, 'indexDrafts'])->middleware('permission:billing.documents.view');
    Route::post('documents', [BillingDocumentController::class, 'store'])->middleware('permission:billing.documents.generate');
    Route::post('documents/drafts', [BillingDocumentController::class, 'storeDraft'])->middleware('permission:billing.documents.generate');
    Route::get('documents/drafts/{draft}', [BillingDocumentController::class, 'showDraft'])->middleware('permission:billing.documents.view');
    Route::put('documents/drafts/{draft}', [BillingDocumentController::class, 'updateDraft'])->middleware('permission:billing.documents.generate');
    Route::post('documents/drafts/{draft}/publish', [BillingDocumentController::class, 'publishDraft'])->middleware('permission:billing.documents.generate');
    Route::post('documents/{billingDocument}/draft', [BillingDocumentController::class, 'createDraftFromDocument'])->middleware('permission:billing.documents.generate');
    Route::get('documents/{billingDocument}/pdf', [BillingDocumentController::class, 'pdf'])->middleware('permission:billing.documents.view');
    Route::get('documents/{billingDocument}/download', [BillingDocumentController::class, 'download'])->middleware('permission:billing.documents.view');
});
