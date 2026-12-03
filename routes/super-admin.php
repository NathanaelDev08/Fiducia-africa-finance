<?php

use App\Http\Controllers\SuperAdmin\CompanyController;
use App\Http\Controllers\SuperAdmin\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'super.admin'])->prefix('super-admin')->name('super-admin.')->group(function () {

    // Dashboard super-admin
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/support-users', [\App\Http\Controllers\SuperAdmin\SupportUserController::class, 'index'])->name('support-users.index');
    Route::post('/support-users', [\App\Http\Controllers\SuperAdmin\SupportUserController::class, 'store'])->name('support-users.store');
    Route::post('/support-users/{user}/toggle', [\App\Http\Controllers\SuperAdmin\SupportUserController::class, 'toggle'])->name('support-users.toggle');
    Route::post('/support-users/{user}/resend-activation', [\App\Http\Controllers\SuperAdmin\SupportUserController::class, 'resendActivation'])->name('support-users.resend-activation');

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
