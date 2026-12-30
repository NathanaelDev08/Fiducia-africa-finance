<?php

use App\Http\Controllers\Auth\AccountActivationController;
use App\Http\Controllers\AppLauncherController;
use App\Http\Controllers\Auth\FirstLoginOtpController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\CompanySwitchController;
use App\Http\Controllers\CabinetWorkspaceController;
use App\Http\Controllers\TenantManagementController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ErpDashboardController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\Inertia\ComptabiliteController;
use App\Http\Controllers\Inertia\FiscaliteController;
use App\Http\Controllers\Inertia\PaieController;
use App\Http\Controllers\Inertia\RapportsController;
use App\Http\Controllers\Inertia\RhController;
use App\Http\Controllers\ProfileAvatarController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecordActivityController;
use App\Http\Controllers\Settings\SupportAccessRequestController;
use App\Http\Controllers\SuperAdmin\UserManagementController;
use App\Http\Controllers\Support\SupportController;
use App\Http\Controllers\TelemetryController;
use App\Http\Controllers\AdvancedErpController;
use App\Http\Controllers\ModuleTraceController;
use App\Modules\Accounting\Http\Controllers\AccountingController;
use App\Modules\Assets\Http\Controllers\AssetsController;
use App\Modules\Hr\Http\Controllers\EmployeeController;
use App\Modules\Hr\Http\Controllers\HrCrudController;
use App\Modules\Hr\Http\Controllers\ReferentialController;
use App\Modules\Inventory\Http\Controllers\InventoryController;
use App\Modules\Payroll\Http\Controllers\PayrollController;
use App\Modules\Purchasing\Http\Controllers\PurchasingController;
use App\Modules\Reporting\Http\Controllers\ReportingController;
use App\Modules\Sales\Http\Controllers\SalesController;
use App\Modules\Settings\Http\Controllers\SettingsController;
use App\Modules\Settings\Http\Controllers\CustomFieldController;
use App\Modules\System\Http\Controllers\SystemController;
use App\Modules\Tax\Http\Controllers\TaxController;
use App\Modules\Treasury\Http\Controllers\CashController;
use App\Modules\Treasury\Http\Controllers\TreasuryController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
    ]);
});

// Page de secours : purge le cache et le service worker du navigateur, puis
// renvoie vers la connexion. Servie par Laravel (et non par nginx) pour que
// l'en-tête Clear-Site-Data soit toujours envoyé, quel que soit l'hébergeur.
Route::get('/reparer', function () {
    return response(file_get_contents(public_path('reparer.html')), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Clear-Site-Data' => '"cache", "storage"',
        'Cache-Control' => 'no-store',
    ]);
})->name('repair');

Route::get('/activation/{user}/{token}', [AccountActivationController::class, 'show'])
    ->middleware('throttle:10,1')
    ->name('activation.show');
Route::post('/activation/{user}', [AccountActivationController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('activation.store');

Route::middleware(['auth'])->group(function () {
    Route::get('/otp', [FirstLoginOtpController::class, 'show'])->name('otp.challenge');
    Route::post('/otp/verify', [FirstLoginOtpController::class, 'verify'])
        ->middleware('throttle:5,1')
        ->name('otp.verify');
    Route::post('/otp/resend', [FirstLoginOtpController::class, 'resend'])
        ->middleware('throttle:3,1')
        ->name('otp.resend');
});

Route::middleware(['auth', 'support.account'])->prefix('support')->name('support.')->group(function () {
    Route::get('/dashboard', [SupportController::class, 'dashboard'])->name('dashboard');
    Route::post('/companies/{company}/requests', [SupportController::class, 'requestAccess'])->name('request');
    Route::post('/requests/{supportRequest}/start', [SupportController::class, 'startSession'])->name('start');
    Route::post('/requests/{supportRequest}/resume', [SupportController::class, 'resumeSession'])->name('resume');
    Route::post('/end', [SupportController::class, 'endSession'])->name('end');
});

Route::middleware(['auth', 'verified', 'company.required'])->group(function () {
    Route::get('/dashboard', ErpDashboardController::class)->name('dashboard');
    Route::get('/applications', AppLauncherController::class)->name('applications.index');
    Route::patch('/dashboard/preferences', [ErpDashboardController::class, 'updatePreferences'])->name('dashboard.preferences');

    // Comptabilité
    Route::get('/comptabilite', [ComptabiliteController::class, 'ecritures'])->name('accounting.index');
    Route::get('/comptabilite/ecritures/nouvelle', [ComptabiliteController::class, 'createEcriture'])->name('accounting.ecritures.create');
    Route::post('/comptabilite/ecritures', [ComptabiliteController::class, 'storeEcriture'])->name('accounting.ecritures.store');
    Route::post('/comptabilite/ecritures/{entry}/valider', [ComptabiliteController::class, 'validateEcriture'])->name('accounting.ecritures.validate');
    Route::post('/comptabilite/ecritures/{entry}/contre-passer', [ComptabiliteController::class, 'reverseEcriture'])->name('accounting.ecritures.reverse');
    Route::get('/comptabilite/plan-comptable', [ComptabiliteController::class, 'planComptable'])->name('accounting.plan');
    Route::get('/comptabilite/journaux', [ComptabiliteController::class, 'journaux'])->name('accounting.journals');
    Route::get('/comptabilite/journaux/{journal}', [ComptabiliteController::class, 'showJournal'])->name('accounting.journals.show');
    Route::post('/comptabilite/journaux/{journal}/pieces', [ComptabiliteController::class, 'storeJournalPiece'])->name('accounting.journals.store-piece');
    Route::get('/comptabilite/balance', [ComptabiliteController::class, 'balance'])->name('accounting.balance');
    Route::get('/comptabilite/grand-livre', [ComptabiliteController::class, 'grandLivre'])->name('accounting.grand-livre');
    Route::get('/comptabilite/analyse', [ComptabiliteController::class, 'analyse'])->name('accounting.analyse');

    // RH
    Route::get('/hr', [EmployeeController::class, 'hub'])->name('hr.index');
    Route::get('/rh/employes/nouveau', [RhController::class, 'createEmploye'])->name('hr.employes.create');
    Route::post('/rh/employes', [RhController::class, 'storeEmploye'])->name('hr.employes.store');
    Route::get('/rh/contrats', [RhController::class, 'contrats'])->name('hr.contrats');
    Route::get('/rh/departements', [RhController::class, 'departements'])->name('hr.departements');
    Route::get('/rh/conges', [RhController::class, 'conges'])->name('hr.conges');

    // Paie

    // Fiscalité
    Route::get('/fiscalite', [FiscaliteController::class, 'declarations'])->name('tax.index');
    Route::get('/fiscalite/echeancier', [FiscaliteController::class, 'echeancier'])->name('tax.echeancier');
    Route::get('/fiscalite/parametres', [FiscaliteController::class, 'parametres'])->name('tax.parametres');

    // Rapports
    Route::get('/rapports/rh', [RapportsController::class, 'rh'])->name('reports.rh');
    Route::get('/rapports/paie', [RapportsController::class, 'paie'])->name('reports.paie');
    Route::get('/rapports/fiscaux', [RapportsController::class, 'fiscaux'])->name('reports.fiscaux');

});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

// ===== États financiers (Reporting) =====
Route::middleware(['auth', 'verified', 'company.required'])->prefix('rapports')->name('reporting.')->group(function () {
    Route::get('/', [ReportingController::class, 'index'])->name('index');
    Route::get('/balance', [ReportingController::class, 'trialBalance'])->name('trial-balance');
    Route::get('/resultat', [ReportingController::class, 'profitAndLoss'])->name('profit-and-loss');
    Route::get('/bilan', [ReportingController::class, 'balanceSheet'])->name('balance-sheet');
});

// ===== Exports CSV Reporting =====
Route::middleware(['auth', 'verified', 'company.required'])->prefix('rapports')->name('reporting.')->group(function () {
    Route::get('/export/balance', [ReportingController::class, 'exportTrialBalance'])->name('export-balance');
    Route::get('/export/resultat', [ReportingController::class, 'exportProfitAndLoss'])->name('export-resultat');
    Route::get('/export/bilan', [ReportingController::class, 'exportBalanceSheet'])->name('export-bilan');
});

// ===== Module Paie (complet) =====
Route::middleware(['auth', 'set_active_company', 'company.required'])->prefix('paie')->name('payroll.')->group(function () {
    Route::get('/', [PayrollController::class, 'index'])->name('index');
    Route::get('/create', [PayrollController::class, 'create'])->name('create');
    Route::post('/', [PayrollController::class, 'store'])->name('store');
    Route::get('/{payRun}', [PayrollController::class, 'show'])->name('show')->where('payRun', '[0-9]+');
    Route::post('/{payRun}/calculate', [PayrollController::class, 'calculate'])->name('calculate');
    Route::post('/{payRun}/variables', [PayrollController::class, 'storeVariable'])->name('variables.store');
    Route::delete('/{payRun}/variables/{variable}', [PayrollController::class, 'destroyVariable'])->name('variables.destroy');
    Route::post('/{payRun}/payments', [PayrollController::class, 'storePayment'])->name('payments.store');
    Route::post('/{payRun}/validate', [PayrollController::class, 'validateRun'])->name('validate');
    Route::post('/{payRun}/post', [PayrollController::class, 'postToAccounting'])->name('post');
    Route::post('/{payRun}/lock', [PayrollController::class, 'lock'])->name('lock');
});

// ===== Onglets Paie (données spécifiques) =====
Route::middleware(['auth', 'set_active_company', 'company.required'])->prefix('paie')->name('payroll.')->group(function () {
    Route::get('/bulletins', [PayrollController::class, 'bulletins'])->name('bulletins');
    Route::get('/calculs', [PayrollController::class, 'calculs'])->name('calculs');
    Route::get('/integration', [PayrollController::class, 'integration'])->name('integration');
    Route::get('/rubriques', [PaieController::class, 'rubriques'])->name('rubriques');
    Route::get('/journal', [PaieController::class, 'journalPaie'])->name('journal');
});

// ===== CRUD Employés (RH) =====
Route::middleware(['auth', 'company.required'])->prefix('hr')->name('hr.')->group(function () {
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show')->where('employee', '[0-9]+');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
    Route::post('/employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])->name('employees.deactivate');
    Route::post('/employees/{employee}/activate', [EmployeeController::class, 'activate'])->name('employees.activate');
    Route::post('/employees/{employee}/photo', [EmployeeController::class, 'storePhoto'])->name('employees.photo.store');
});

Route::middleware(['auth', 'set_active_company', 'company.required'])->prefix('record-activities')->name('record-activities.')->group(function () {
    Route::get('/{entityType}/{recordId}', [RecordActivityController::class, 'index'])
        ->where(['entityType' => 'employee|client|supplier|sales_invoice|purchase_invoice|pay_run|cash_register', 'recordId' => '[0-9]+'])
        ->name('index');
    Route::post('/{entityType}/{recordId}', [RecordActivityController::class, 'store'])
        ->where(['entityType' => 'employee|client|supplier|sales_invoice|purchase_invoice|pay_run|cash_register', 'recordId' => '[0-9]+'])
        ->name('store');
});

// ===== CRUD Référentiels RH =====
Route::middleware(['auth', 'company.required'])->prefix('hr')->name('hr.')->group(function () {
    Route::get('/referentials', [ReferentialController::class, 'index'])->name('referentials.index');
    Route::post('/referentials/departments', [ReferentialController::class, 'storeDepartment'])->name('referentials.departments.store');
    Route::put('/referentials/departments/{department}', [ReferentialController::class, 'updateDepartment'])->name('referentials.departments.update');
    Route::delete('/referentials/departments/{department}', [ReferentialController::class, 'destroyDepartment'])->name('referentials.departments.destroy');
    Route::post('/referentials/positions', [ReferentialController::class, 'storePosition'])->name('referentials.positions.store');
    Route::put('/referentials/positions/{position}', [ReferentialController::class, 'updatePosition'])->name('referentials.positions.update');
    Route::delete('/referentials/positions/{position}', [ReferentialController::class, 'destroyPosition'])->name('referentials.positions.destroy');
    Route::post('/referentials/contract-types', [ReferentialController::class, 'storeContractType'])->name('referentials.contract-types.store');
    Route::put('/referentials/contract-types/{contractType}', [ReferentialController::class, 'updateContractType'])->name('referentials.contract-types.update');
    Route::delete('/referentials/contract-types/{contractType}', [ReferentialController::class, 'destroyContractType'])->name('referentials.contract-types.destroy');
});

// Route temporaire pour visualiser le nouveau CRUD Employés
Route::middleware(['auth', 'company.required'])->get('/hr/crud', [EmployeeController::class, 'index'])->name('hr.crud');

// Redirige l'ancienne URL /rh vers /hr
Route::redirect('/rh', '/hr');

// ===== CRUD Comptabilité =====
Route::middleware(['auth', 'company.required'])->prefix('accounting')->name('accounting.')->group(function () {
    Route::get('/accounts/export', [AccountingController::class, 'exportAccounts'])->name('accounts.export');
    Route::post('/accounts', [AccountingController::class, 'storeAccount'])->name('accounts.store');
    Route::post('/accounts/import', [AccountingController::class, 'importAccounts'])->name('accounts.import');
    Route::put('/accounts/{account}', [AccountingController::class, 'updateAccount'])->name('accounts.update');
    Route::delete('/accounts/{account}', [AccountingController::class, 'destroyAccount'])->name('accounts.destroy');
    Route::post('/journals', [AccountingController::class, 'storeJournal'])->name('journals.store');
    Route::put('/journals/{journal}', [AccountingController::class, 'updateJournal'])->name('journals.update');
    Route::delete('/journals/{journal}', [AccountingController::class, 'destroyJournal'])->name('journals.destroy');
    Route::post('/taxes', [AccountingController::class, 'storeTax'])->name('taxes.store');
    Route::put('/taxes/{tax}', [AccountingController::class, 'updateTax'])->name('taxes.update');
    Route::delete('/taxes/{tax}', [AccountingController::class, 'destroyTax'])->name('taxes.destroy');
    Route::post('/asset-categories', [AccountingController::class, 'storeAssetCategory'])->name('asset-categories.store');
    Route::put('/asset-categories/{assetCategory}', [AccountingController::class, 'updateAssetCategory'])->name('asset-categories.update');
    Route::delete('/asset-categories/{assetCategory}', [AccountingController::class, 'destroyAssetCategory'])->name('asset-categories.destroy');
    Route::post('/payment-methods', [AccountingController::class, 'storePaymentMethod'])->name('payment-methods.store');
    Route::put('/payment-methods/{paymentMethod}', [AccountingController::class, 'updatePaymentMethod'])->name('payment-methods.update');
    Route::delete('/payment-methods/{paymentMethod}', [AccountingController::class, 'destroyPaymentMethod'])->name('payment-methods.destroy');
    Route::post('/fiscal-years', [AccountingController::class, 'storeFiscalYear'])->name('fiscal-years.store');
    Route::post('/fiscal-years/{fiscalYear}/close', [AccountingController::class, 'closeFiscalYear'])->name('fiscal-years.close');
    Route::post('/periods/{period}/close', [AccountingController::class, 'closePeriod'])->name('periods.close');
    Route::post('/periods/{period}/reopen', [AccountingController::class, 'reopenPeriod'])->name('periods.reopen');
});

// ===== CRUD Contrats / Congés / Documents =====
Route::middleware(['auth', 'company.required'])->prefix('hr')->name('hr.')->group(function () {
    Route::post('/contracts', [HrCrudController::class, 'storeContract'])->name('contracts.store');
    Route::put('/contracts/{contract}', [HrCrudController::class, 'updateContract'])->name('contracts.update');
    Route::delete('/contracts/{contract}', [HrCrudController::class, 'destroyContract'])->name('contracts.destroy');
    Route::post('/leaves', [HrCrudController::class, 'storeLeave'])->name('leaves.store');
    Route::post('/leaves/{leave}/approve', [HrCrudController::class, 'approveLeave'])->name('leaves.approve');
    Route::post('/leaves/{leave}/reject', [HrCrudController::class, 'rejectLeave'])->name('leaves.reject');
    Route::delete('/leaves/{leave}', [HrCrudController::class, 'destroyLeave'])->name('leaves.destroy');
    Route::post('/documents', [HrCrudController::class, 'storeDocument'])->name('documents.store');
    Route::delete('/documents/{document}', [HrCrudController::class, 'destroyDocument'])->name('documents.destroy');
    Route::post('/children', [HrCrudController::class, 'storeChild'])->name('children.store');
    Route::delete('/children/{child}', [HrCrudController::class, 'destroyChild'])->name('children.destroy');
});

// ===== Module Achats =====
Route::middleware(['auth', 'company.required'])->prefix('achats')->name('purchasing.')->group(function () {
    Route::get('/', [PurchasingController::class, 'index'])->name('index');
    Route::post('/suppliers', [PurchasingController::class, 'storeSupplier'])->name('suppliers.store');
    Route::put('/suppliers/{supplier}', [PurchasingController::class, 'updateSupplier'])->name('suppliers.update');
    Route::delete('/suppliers/{supplier}', [PurchasingController::class, 'destroySupplier'])->name('suppliers.destroy');
    Route::post('/orders', [PurchasingController::class, 'storeOrder'])->name('orders.store');
    Route::put('/orders/{order}/status', [PurchasingController::class, 'updateOrderStatus'])->name('orders.status');
    Route::delete('/orders/{order}', [PurchasingController::class, 'destroyOrder'])->name('orders.destroy');
    Route::post('/invoices', [PurchasingController::class, 'storeInvoice'])->name('invoices.store');
    Route::post('/invoices/{invoice}/submit', [PurchasingController::class, 'submitInvoice'])->name('invoices.submit');
    Route::post('/invoices/{invoice}/approve', [PurchasingController::class, 'approveInvoice'])->name('invoices.approve');
    Route::post('/invoices/{invoice}/reject', [PurchasingController::class, 'rejectInvoice'])->name('invoices.reject');
    Route::post('/invoices/{invoice}/cancel', [PurchasingController::class, 'cancelInvoice'])->name('invoices.cancel');
    Route::post('/invoices/{invoice}/post', [PurchasingController::class, 'postInvoice'])->name('invoices.post');
    Route::post('/invoices/{invoice}/credit-note', [PurchasingController::class, 'createCreditNote'])->name('invoices.credit-note');
    Route::delete('/invoices/{invoice}', [PurchasingController::class, 'destroyInvoice'])->name('invoices.destroy');
    Route::post('/payments', [PurchasingController::class, 'storePayment'])->name('payments.store');
    Route::post('/payments/{payment}/post', [PurchasingController::class, 'postPayment'])->name('payments.post');
    Route::delete('/payments/{payment}', [PurchasingController::class, 'destroyPayment'])->name('payments.destroy');
});

// ===== Module Ventes =====
Route::middleware(['auth', 'company.required'])->prefix('ventes')->name('sales.')->group(function () {
    Route::get('/', [SalesController::class, 'index'])->name('index');
    Route::post('/clients', [SalesController::class, 'storeClient'])->name('clients.store');
    Route::put('/clients/{client}', [SalesController::class, 'updateClient'])->name('clients.update');
    Route::delete('/clients/{client}', [SalesController::class, 'destroyClient'])->name('clients.destroy');
    Route::post('/orders', [SalesController::class, 'storeOrder'])->name('orders.store');
    Route::post('/orders/{order}/convert', [SalesController::class, 'convertOrder'])->name('orders.convert');
    Route::put('/orders/{order}/status', [SalesController::class, 'updateOrderStatus'])->name('orders.status');
    Route::delete('/orders/{order}', [SalesController::class, 'destroyOrder'])->name('orders.destroy');
    Route::post('/invoices', [SalesController::class, 'storeInvoice'])->name('invoices.store');
    Route::post('/invoices/{invoice}/submit', [SalesController::class, 'submitInvoice'])->name('invoices.submit');
    Route::post('/invoices/{invoice}/approve', [SalesController::class, 'approveInvoice'])->name('invoices.approve');
    Route::post('/invoices/{invoice}/reject', [SalesController::class, 'rejectInvoice'])->name('invoices.reject');
    Route::post('/invoices/{invoice}/cancel', [SalesController::class, 'cancelInvoice'])->name('invoices.cancel');
    Route::post('/invoices/{invoice}/post', [SalesController::class, 'postInvoice'])->name('invoices.post');
    Route::post('/invoices/{invoice}/sent', [SalesController::class, 'markInvoiceSent'])->name('invoices.sent');
    Route::post('/invoices/{invoice}/viewed', [SalesController::class, 'markInvoiceViewed'])->name('invoices.viewed');
    Route::post('/invoices/{invoice}/credit-note', [SalesController::class, 'createCreditNote'])->name('invoices.credit-note');
    Route::delete('/invoices/{invoice}', [SalesController::class, 'destroyInvoice'])->name('invoices.destroy');
    Route::post('/payments', [SalesController::class, 'storePayment'])->name('payments.store');
    Route::post('/payments/{payment}/post', [SalesController::class, 'postPayment'])->name('payments.post');
    Route::delete('/payments/{payment}', [SalesController::class, 'destroyPayment'])->name('payments.destroy');
});

// ===== Module Immobilisations =====
Route::middleware(['auth', 'company.required'])->prefix('immobilisations')->name('assets.')->group(function () {
    Route::get('/', [AssetsController::class, 'index'])->name('index');
    Route::post('/assets', [AssetsController::class, 'storeAsset'])->name('store');
    Route::put('/assets/{asset}', [AssetsController::class, 'updateAsset'])->name('update');
    Route::delete('/assets/{asset}', [AssetsController::class, 'destroyAsset'])->name('destroy');
    Route::post('/generate', [AssetsController::class, 'generate'])->name('generate');
    Route::post('/depreciations/{depreciation}/post', [AssetsController::class, 'postDepreciation'])->name('post');
});

// ===== Module Stock & Inventaire =====
Route::middleware(['auth', 'company.required'])->prefix('stock')->name('inventory.')->group(function () {
    Route::get('/', [InventoryController::class, 'index'])->name('index');
    Route::post('/items', [InventoryController::class, 'storeItem'])->name('items.store');
    Route::put('/items/{item}', [InventoryController::class, 'updateItem'])->name('items.update');
    Route::delete('/items/{item}', [InventoryController::class, 'destroyItem'])->name('items.destroy');
    Route::post('/movements', [InventoryController::class, 'storeMovement'])->name('movements.store');
    Route::post('/warehouses', [InventoryController::class, 'storeWarehouse'])->name('warehouses.store');
});

// ===== Module Trésorerie =====
Route::middleware(['auth', 'company.required'])->get('/caisse', [CashController::class, 'index'])->name('cash.index');

Route::middleware(['auth', 'company.required'])->prefix('tresorerie')->name('treasury.')->group(function () {
    Route::get('/', [TreasuryController::class, 'index'])->name('index');
    Route::post('/statements', [TreasuryController::class, 'storeStatement'])->name('store');
    Route::post('/statements/import', [TreasuryController::class, 'importStatement'])->name('import');
    Route::delete('/statements/{statement}', [TreasuryController::class, 'destroyStatement'])->name('destroy');
    Route::post('/statements/{statement}/reconcile', [TreasuryController::class, 'reconcile'])->name('reconcile');
    Route::post('/lines', [TreasuryController::class, 'storeLine'])->name('lines.store');
    Route::post('/lines/{line}/match', [TreasuryController::class, 'matchLine'])->name('lines.match');
    Route::post('/lines/{line}/unmatch', [TreasuryController::class, 'unmatchLine'])->name('lines.unmatch');
    Route::delete('/lines/{line}', [TreasuryController::class, 'destroyLine'])->name('lines.destroy');

    Route::post('/cash/registers', [CashController::class, 'storeRegister'])->name('cash.registers.store');
    Route::post('/cash/registers/{register}/close', [CashController::class, 'closeRegister'])->name('cash.registers.close');
    Route::delete('/cash/registers/{register}', [CashController::class, 'destroyRegister'])->name('cash.registers.destroy');
    Route::post('/cash/transactions', [CashController::class, 'storeTransaction'])->name('cash.transactions.store');
    Route::delete('/cash/transactions/{transaction}', [CashController::class, 'destroyTransaction'])->name('cash.transactions.destroy');
    Route::post('/cash/import', [CashController::class, 'importTransactions'])->name('cash.import');
    Route::get('/cash/export/{format}', [CashController::class, 'exportTransactions'])->name('cash.export');
});

// ===== Fonctions transverses =====
Route::middleware(['auth', 'set_active_company', 'company.required'])->group(function () {
    Route::get('/devises', [SystemController::class, 'currencies'])->name('currencies.index');
    Route::post('/devises', [SystemController::class, 'storeRate'])->name('currencies.store');
    Route::delete('/devises/{rate}', [SystemController::class, 'destroyRate'])->name('currencies.destroy');
    Route::get('/notifications', [SystemController::class, 'notifications'])->name('notifications.index');
    Route::post('/notifications/read-all', [SystemController::class, 'markNotificationsRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [SystemController::class, 'markNotificationRead'])->name('notifications.read');
    Route::get('/audit', [SystemController::class, 'audit'])->name('audit.index');
    Route::get('/audit/export', [SystemController::class, 'exportAudit'])->name('audit.export');
    Route::get('/integration', [ModuleTraceController::class, 'index'])->name('modules.trace.index');
    Route::get('/integration/{entityType}/{recordId}', [ModuleTraceController::class, 'show'])
        ->whereNumber('recordId')
        ->name('modules.trace');
    Route::get('/imports', [SystemController::class, 'importIndex'])->name('import.index');
    Route::get('/imports/templates/{template}', [SystemController::class, 'downloadImportTemplate'])->name('imports.templates.download');
    Route::post('/imports/employees', [SystemController::class, 'importEmployees'])->name('import.employees');
    Route::post('/imports/journal', [SystemController::class, 'importJournal'])->name('import.journal');
    Route::get('/operations-avancees', [AdvancedErpController::class, 'index'])->name('advanced.index');
    Route::post('/operations-avancees/forecast', [AdvancedErpController::class, 'forecast'])->name('advanced.forecast');
    Route::post('/operations-avancees/refunds', [AdvancedErpController::class, 'storeRefund'])->name('advanced.refunds.store');
    Route::post('/operations-avancees/refunds/{refund}/post', [AdvancedErpController::class, 'postRefund'])->name('advanced.refunds.post');
    Route::post('/operations-avancees/notifications', [AdvancedErpController::class, 'storeNotificationSettings'])->name('advanced.notifications.store');
    Route::post('/operations-avancees/approval-rules', [AdvancedErpController::class, 'storeApprovalRule'])->name('advanced.approval-rules.store');
    Route::post('/operations-avancees/delegations', [AdvancedErpController::class, 'storeDelegation'])->name('advanced.delegations.store');
    Route::post('/operations-avancees/quotations/{quotation}/sign', [AdvancedErpController::class, 'signQuotation'])->name('advanced.quotations.sign');
    Route::post('/operations-avancees/mobile/barcode', [AdvancedErpController::class, 'barcodeLookup'])->name('advanced.mobile.barcode');
    Route::post('/operations-avancees/mobile/offline-sync', [AdvancedErpController::class, 'syncOffline'])->name('advanced.mobile.offline-sync');
});

// ===== Formulaire Employé (création / édition) =====
Route::middleware(['auth', 'company.required'])->group(function () {
    Route::get('/hr/employees/create', [EmployeeController::class, 'create'])->name('hr.employees.create');
    Route::get('/hr/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('hr.employees.edit');
});

// ===== Changement d'entreprise =====
Route::middleware(['auth', 'tenant.audit'])->group(function () {
    Route::get('/companies', [CompanySwitchController::class, 'index'])->name('companies.index');
    Route::get('/companies/select', [CompanySwitchController::class, 'choose'])->name('companies.choose');
    Route::post('/companies/{company}/switch', [CompanySwitchController::class, 'switch'])->name('companies.switch');
});

Route::middleware(['auth', 'verified', 'tenant.audit', 'cabinet.member'])
    ->prefix('cabinet')
    ->name('cabinet.')
    ->group(function () {
        Route::get('/', [CabinetWorkspaceController::class, 'index'])->name('dashboard');
        Route::get('/companies/create', [CabinetWorkspaceController::class, 'create'])->name('companies.create');
        Route::get('/companies/{company}/edit', [CabinetWorkspaceController::class, 'edit'])->name('companies.edit');
        Route::put('/companies/{company}', [CabinetWorkspaceController::class, 'update'])->name('companies.update');
        Route::post('/companies/{company}/archive', [CabinetWorkspaceController::class, 'archive'])->name('companies.archive');
        Route::post('/companies/{company}/restore', [CabinetWorkspaceController::class, 'restore'])->name('companies.restore');
    });

Route::middleware(['auth', 'verified', 'tenant.audit'])->group(function () {
    Route::get('/me/companies', [TenantManagementController::class, 'companies'])->name('tenant.companies');
    Route::post('/companies', [TenantManagementController::class, 'createCompany'])->name('tenant.companies.create');
    Route::post('/companies/{company}/members', [TenantManagementController::class, 'addCompanyMember'])
        ->middleware('company.required')
        ->name('tenant.companies.members.add');
    Route::delete('/companies/{company}/members/{member}', [TenantManagementController::class, 'removeCompanyMember'])
        ->middleware('company.required')
        ->name('tenant.companies.members.remove');
    Route::post('/cabinet/companies/{company}/link', [TenantManagementController::class, 'linkCabinet'])
        ->name('tenant.cabinet.link');
    Route::delete('/cabinet/companies/{company}/link', [TenantManagementController::class, 'unlinkCabinet'])
        ->name('tenant.cabinet.unlink');
    Route::post('/auth/switch-company', [TenantManagementController::class, 'switchCompany'])
        ->name('tenant.company.switch');
});

// ===== Recherche globale =====
Route::middleware(['auth', 'company.required'])->group(function () {
    Route::get('/recherche', [SystemController::class, 'searchPage'])->name('search');
    Route::get('/recherche/json', [SystemController::class, 'search'])->name('search.json');
});

// ===== Upload avatar =====
Route::middleware(['auth'])->patch('/profile/avatar', [ProfileAvatarController::class, 'update'])->name('profile.avatar');

// ===== Avis des testeurs =====
Route::middleware(['auth'])->group(function () {
    Route::get('/feedback', [FeedbackController::class, 'index'])->name('feedback.index');
    Route::post('/feedback', [FeedbackController::class, 'store'])->name('feedback.store');
});

// ===== Module Paramétrage (Settings) =====
Route::middleware(['auth', 'company.required'])->prefix('parametrage')->name('settings.')->group(function () {
    Route::get('/', [SettingsController::class, 'index'])->name('index');
    Route::post('/custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
    Route::delete('/custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');
    Route::post('/support-requests/{supportRequest}/approve', [SupportAccessRequestController::class, 'approve'])->name('support-requests.approve');
    Route::post('/support-requests/{supportRequest}/deny', [SupportAccessRequestController::class, 'deny'])->name('support-requests.deny');
    Route::post('/support-requests/{supportRequest}/revoke', [SupportAccessRequestController::class, 'revoke'])->name('support-requests.revoke');
    Route::post('/users', [UserManagementController::class, 'storeForCompany'])->name('users.store');
    Route::put('/users/{user}', [UserManagementController::class, 'updateForCompany'])->name('users.update');
    Route::post('/users/{user}/toggle', [UserManagementController::class, 'toggleForCompany'])->name('users.toggle');
    Route::post('/users/{user}/reset-password', [UserManagementController::class, 'resetPasswordForCompany'])->name('users.reset');
    Route::post('/users/{user}/resend-activation', [UserManagementController::class, 'resendActivationForCompany'])->name('users.resend-activation');
    Route::post('/taxes', [SettingsController::class, 'storeTax'])->name('taxes.store');
    Route::put('/taxes/{tax}', [SettingsController::class, 'updateTax'])->name('taxes.update');
    Route::delete('/taxes/{tax}', [SettingsController::class, 'destroyTax'])->name('taxes.destroy');
});

// ===== Bulletin : aperçu (stream) + suppression =====
Route::middleware(['auth', 'company.required'])->group(function () {
    Route::delete('/paie/bulletins/{payslip}', [PayrollController::class, 'payslipDestroy'])->name('payroll.payslip.destroy');
});

// ===== Routes bulletin PDF et aperçu =====
Route::middleware(['auth', 'company.required'])->group(function () {
    Route::get('/paie/bulletins/{payslip}/pdf', [PayrollController::class, 'payslipPdf'])->name('payroll.payslip.pdf');
    Route::get('/paie/bulletins/{payslip}/apercu', [PayrollController::class, 'payslipView'])->name('payroll.payslip.view');
});

// ===== Fiscalité : onglets + actions =====
Route::middleware(['auth', 'company.required'])->prefix('fiscalite')->name('tax.')->group(function () {
    Route::get('/', [TaxController::class, 'index'])->name('index');
    Route::post('/taxes', [TaxController::class, 'storeTax'])->name('taxes.store');
    Route::put('/taxes/{tax}', [TaxController::class, 'updateTax'])->name('taxes.update');
    Route::delete('/taxes/{tax}', [TaxController::class, 'destroyTax'])->name('taxes.destroy');
    Route::post('/taxes/{tax}/taux', [TaxController::class, 'storeRate'])->name('rates.store');
    Route::get('/declarations/{id}/its/voir', [TaxController::class, 'viewItsDeclaration'])
        ->whereNumber('id')
        ->name('declarations.its.view');
    Route::get('/declarations/{id}/its/imprimer', [TaxController::class, 'printItsDeclaration'])
        ->whereNumber('id')
        ->name('declarations.its.print');
    Route::put('/declarations/{id}/its', [TaxController::class, 'updateItsDeclaration'])
        ->whereNumber('id')
        ->name('declarations.its.update');
    Route::post('/declarations/generer', [TaxController::class, 'generate'])->name('declarations.generate');
    Route::post('/declarations/regime', [TaxController::class, 'generateRegimeDeclaration'])->name('declarations.regime.generate');
    Route::put('/declarations/{id}/regime', [TaxController::class, 'updateRegimeDeclaration'])
        ->whereNumber('id')
        ->name('declarations.regime.update');
    Route::get('/declarations/{id}/regime/pdf', [TaxController::class, 'downloadRegimeDeclarationPdf'])
        ->whereNumber('id')
        ->name('declarations.regime.pdf');
    Route::get('/declarations/documents/{documentId}', [TaxController::class, 'downloadDeclarationDocument'])
        ->whereNumber('documentId')
        ->name('declarations.documents.download');
    Route::put('/declarations/{id}/statut', [TaxController::class, 'updateStatus'])->name('declarations.status');
    Route::post('/echeances', [TaxController::class, 'storeDeadline'])->name('deadlines.store');
    Route::post('/echeances/generer', [TaxController::class, 'generateRegimeDeadlines'])->name('deadlines.generate');
    Route::put('/echeances/{id}', [TaxController::class, 'updateDeadline'])->name('deadlines.update');
});

// ===== Documents : factures + reçus PDF =====
Route::middleware(['auth', 'company.required'])->prefix('documents')->name('documents.')->group(function () {
    Route::post('/pieces-jointes', [\App\Http\Controllers\FinancialAttachmentController::class, 'store'])->name('attachments.store');
    Route::get('/pieces-jointes/{attachmentId}', [\App\Http\Controllers\FinancialAttachmentController::class, 'download'])->whereNumber('attachmentId')->name('attachments.download');
    Route::get('/factures/{id}/apercu', [DocumentController::class, 'invoiceView'])->name('invoice.view');
    Route::get('/factures/{id}/pdf', [DocumentController::class, 'invoicePdf'])->name('invoice.pdf');
    Route::get('/achats/{id}/apercu', [DocumentController::class, 'purchaseView'])->name('purchase.view');
    Route::get('/achats/{id}/pdf', [DocumentController::class, 'purchasePdf'])->name('purchase.pdf');
    Route::get('/recus/{id}/apercu', [DocumentController::class, 'receiptView'])->name('receipt.view');
    Route::get('/recus/{id}/pdf', [DocumentController::class, 'receiptPdf'])->name('receipt.pdf');
    Route::get('/recus-fournisseur/{id}/apercu', [DocumentController::class, 'supplierReceiptView'])->name('supplier_receipt.view');
    Route::get('/recus-fournisseur/{id}/pdf', [DocumentController::class, 'supplierReceiptPdf'])->name('supplier_receipt.pdf');
});

// ===== Centre des documents + devis/commandes =====
Route::middleware(['auth', 'company.required'])->prefix('documents')->name('documents.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->name('index');
    Route::get('/devis/{id}/apercu', [DocumentController::class, 'orderView'])->name('order.view');
    Route::get('/devis/{id}/pdf', [DocumentController::class, 'orderPdf'])->name('order.pdf');
    Route::get('/commandes/{id}/apercu', [DocumentController::class, 'purchaseOrderView'])->name('purchase_order.view');
    Route::get('/commandes/{id}/pdf', [DocumentController::class, 'purchaseOrderPdf'])->name('purchase_order.pdf');
});

// ===== TÉLÉMÉTRIE (PROPRIÉTAIRE UNIQUEMENT — ne jamais lier dans l'UI) =====
Route::get('/._fiducia/insights/{token}', [TelemetryController::class, 'index'])->middleware('throttle:60,1')->name('telemetry.view');
Route::get('/._fiducia/insights/{token}/json', [TelemetryController::class, 'json'])->middleware('throttle:60,1')->name('telemetry.json');
Route::get('/._fiducia/insights/{token}/realtime', [TelemetryController::class, 'realtime'])->middleware('throttle:60,1')->name('telemetry.realtime');
Route::get('/._fiducia/insights/{token}/export', [TelemetryController::class, 'export'])->middleware('throttle:60,1')->name('telemetry.export');
Route::post('/._fiducia/insights/{token}/companies/{id}/block', [TelemetryController::class, 'blockCompany'])->middleware('throttle:sensitive')->name('telemetry.block');
Route::post('/._fiducia/insights/{token}/companies/{id}/unblock', [TelemetryController::class, 'unblockCompany'])->middleware('throttle:sensitive')->name('telemetry.unblock');

// Super Admin routes
require __DIR__.'/super-admin.php';

// Extended ERP suite routes (SYSCOHADA, CI Payroll/HR, Operations, Cabinet Pilotage)
require __DIR__.'/erp-suite.php';

// Force password change
Route::middleware(['auth', 'throttle:5,1'])->group(function () {
    Route::get('/password/change', [ForcePasswordChangeController::class, 'show'])
        ->name('password.change');
    Route::put('/password/change', [ForcePasswordChangeController::class, 'update'])
        ->name('password.force-update');
});
// ═══ Routes Paramètres (Settings) ═══
Route::middleware(['auth', 'company.required'])->prefix('parametrage')->name('settings.')->group(function () {
    Route::put('/company/{company}', [SettingsController::class, 'updateCompany'])
        ->name('company.update');
    Route::put('/general/{company}', [SettingsController::class, 'updateSettings'])
        ->name('general.update');
});

// Gestion utilisateurs (admin principal)
Route::middleware(['auth', 'super.admin'])->prefix('super-admin')->name('um.')->group(function () {
    Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserManagementController::class, 'create'])->name('users.create');
    Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
    Route::post('/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('users.reset');
    Route::post('/users/{user}/resend-activation', [UserManagementController::class, 'resendActivation'])->name('users.resend-activation');
    Route::post('/users/{user}/toggle', [UserManagementController::class, 'toggle'])->name('users.toggle');
});

// ═══ Settings CRUD (ajout) ═══
Route::middleware(['auth', 'company.required'])->prefix('parametrage/crud')->name('settings.crud.')->group(function () {
    Route::post('/taxes', [SettingsController::class, 'storeTax'])->name('tax.store');
    Route::put('/taxes/{id}', [SettingsController::class, 'updateTax'])->name('tax.update');
    Route::delete('/taxes/{id}', [SettingsController::class, 'destroyTax'])->name('tax.destroy');
    Route::post('/contributions', [SettingsController::class, 'storeContribution'])->name('contribution.store');
    Route::post('/pay-items', [SettingsController::class, 'storePayItem'])->name('payitem.store');
    Route::post('/journals', [SettingsController::class, 'storeJournal'])->name('journal.store');
    Route::post('/users/{user}/toggle', [SettingsController::class, 'toggleUser'])->name('user.toggle');
    Route::put('/payroll-rules/{company}', [SettingsController::class, 'updatePayrollRules'])->name('payroll-rules.update');
});
