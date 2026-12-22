<?php

use App\Http\Controllers\SuperAdmin\CompanyController;
use App\Http\Controllers\SuperAdmin\DashboardController;
use App\Http\Controllers\SuperAdmin\FeedbackController;
use App\Http\Controllers\SuperAdmin\SupportUserController;
use App\Http\Controllers\TenantManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'super.admin', 'tenant.audit'])->prefix('super-admin')->name('super-admin.')->group(function () {

    // Dashboard super-admin
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Avis des testeurs
    Route::get('/feedback', [FeedbackController::class, 'index'])->name('feedback.index');
    Route::post('/feedback/{feedback}/status', [FeedbackController::class, 'updateStatus'])->name('feedback.status');

    Route::get('/support-users', [SupportUserController::class, 'index'])->name('support-users.index');
    Route::post('/support-users', [SupportUserController::class, 'store'])->name('support-users.store');
    Route::post('/support-users/{user}/toggle', [SupportUserController::class, 'toggle'])->name('support-users.toggle');
    Route::post('/support-users/{user}/resend-activation', [SupportUserController::class, 'resendActivation'])->name('support-users.resend-activation');
    Route::get('/cabinets', [TenantManagementController::class, 'cabinetsIndex'])->name('cabinets.index');
    Route::post('/cabinets', [TenantManagementController::class, 'createCabinet'])->name('cabinets.create');
    Route::post('/cabinets/{cabinet}/initialize-workspace', [TenantManagementController::class, 'initializeCabinetWorkspace'])->name('cabinets.initialize-workspace');
    Route::post('/cabinets/{cabinet}/members', [TenantManagementController::class, 'addCabinetMember'])->name('cabinets.members.add');
    Route::delete('/cabinets/{cabinet}/members/{member}', [TenantManagementController::class, 'removeCabinetMember'])->name('cabinets.members.remove');

    // Entreprises (tenants)
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
    Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
    Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
    Route::post('/companies/{company}/toggle-active', [CompanyController::class, 'toggleActive'])->name('companies.toggle');
    Route::post('/companies/{company}/subscription', [CompanyController::class, 'updateSubscription'])->name('companies.subscription');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
});
