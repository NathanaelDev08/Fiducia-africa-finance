<?php

use App\Http\Controllers\AiChatController;
use App\Http\Controllers\CabinetPilotageController;
use App\Http\Controllers\OperationsSuiteController;
use App\Modules\Accounting\Http\Controllers\SyscohadaComplianceController;
use App\Modules\Payroll\Http\Controllers\HrPayrollSuiteController;
use Illuminate\Support\Facades\Route;

// ===== Portail public Client / Fournisseur (token signé, sans compte) =====
Route::prefix('portail')->name('portal.')->middleware('throttle:60,1')->group(function () {
    Route::get('/{token}', [OperationsSuiteController::class, 'showPublicPortal'])->name('show');
    Route::post('/{token}/devis/{orderId}/signer', [OperationsSuiteController::class, 'signPublicOrder'])
        ->whereNumber('orderId')
        ->name('orders.sign');
});

// ===== Lot 1 : Comptabilité & Conformité SYSCOHADA =====
Route::middleware(['auth', 'verified', 'company.required'])->prefix('comptabilite/conformite')->name('syscohada.')->group(function () {
    Route::get('/', [SyscohadaComplianceController::class, 'index'])->name('index');
    Route::post('/lettrage', [SyscohadaComplianceController::class, 'letter'])->name('letter');
    Route::post('/delettrage', [SyscohadaComplianceController::class, 'unletter'])->name('unletter');
    Route::post('/exercices/{fiscalYear}/cloturer', [SyscohadaComplianceController::class, 'closeFiscalYear'])->name('close-year');
    Route::post('/analytique/axes', [SyscohadaComplianceController::class, 'storeCostCenter'])->name('cost-centers.store');
    Route::post('/analytique/ventiler', [SyscohadaComplianceController::class, 'allocateAnalytic'])->name('analytic.allocate');
    Route::get('/export/fec', [SyscohadaComplianceController::class, 'exportFec'])->name('export.fec');
    Route::get('/export/liasse-pdf', [SyscohadaComplianceController::class, 'exportLiassePdf'])->name('export.liasse-pdf');
    Route::get('/export/liasse-excel', [SyscohadaComplianceController::class, 'exportLiasseExcel'])->name('export.liasse-excel');
});

// ===== Lot 2 : Portail Employé + Paie & RH CI/UEMOA =====
Route::middleware(['auth', 'verified', 'company.required'])->group(function () {
    Route::get('/mon-espace', [HrPayrollSuiteController::class, 'employeePortal'])->name('employee.portal');
    Route::post('/mon-espace/conges', [HrPayrollSuiteController::class, 'storePortalLeave'])->name('employee.portal.leave');

    Route::prefix('paie/suite-ci')->name('payroll.ci.')->group(function () {
        Route::get('/', [HrPayrollSuiteController::class, 'index'])->name('index');
        Route::post('/pointage', [HrPayrollSuiteController::class, 'storeTimeEntry'])->name('time.store');
        Route::post('/pointage/synchroniser', [HrPayrollSuiteController::class, 'syncOvertimeToPayroll'])->name('time.sync');
        Route::post('/prets', [HrPayrollSuiteController::class, 'storeLoan'])->name('loans.store');
        Route::post('/prets/{loanId}/deduire', [HrPayrollSuiteController::class, 'deductLoanRepayment'])->whereNumber('loanId')->name('loans.deduct');
        Route::post('/stc', [HrPayrollSuiteController::class, 'storeSettlement'])->name('stc.store');
        Route::get('/stc/{settlementId}/certificat', [HrPayrollSuiteController::class, 'downloadWorkCertificate'])->whereNumber('settlementId')->name('stc.certificate');
        Route::get('/export/{format}', [HrPayrollSuiteController::class, 'exportStatutory'])->whereIn('format', ['csv', 'pdf'])->name('export');
    });
});

// ===== Lot 3 : Opérations (Prévisionnel 30/60/90j, Budgets, Inventaire mobile, FNE, Liens Portail) =====
Route::middleware(['auth', 'verified', 'company.required'])->prefix('operations/suite')->name('operations.suite.')->group(function () {
    Route::get('/', [OperationsSuiteController::class, 'index'])->name('index');
    Route::post('/budgets', [OperationsSuiteController::class, 'storeBudget'])->name('budgets.store');
    Route::post('/portail-liens', [OperationsSuiteController::class, 'createPortalLink'])->name('portal-links.store');
    Route::post('/fne/{invoice}/certifier', [OperationsSuiteController::class, 'certifyFne'])->name('fne.certify');
    Route::post('/inventaires', [OperationsSuiteController::class, 'storeCampaign'])->name('campaigns.store');
    Route::post('/inventaires/{campaignId}/compter', [OperationsSuiteController::class, 'countCampaignLine'])->whereNumber('campaignId')->name('campaigns.count');
    Route::post('/inventaires/{campaignId}/valider', [OperationsSuiteController::class, 'validateCampaign'])->whereNumber('campaignId')->name('campaigns.validate');
});

// ===== Lot 4 : Cockpit Cabinet, Échanges sécurisés, Import bancaire & OCR/Anomalies =====
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/cabinet/cockpit', [CabinetPilotageController::class, 'cockpit'])->name('cabinet.cockpit');
});

Route::middleware(['auth', 'verified', 'company.required'])->prefix('pilotage')->name('pilotage.')->group(function () {
    Route::get('/', [CabinetPilotageController::class, 'pilotageHub'])->name('index');
    Route::post('/messages', [CabinetPilotageController::class, 'storeMessage'])->name('messages.store');
    Route::post('/messages/{messageId}/resoudre', [CabinetPilotageController::class, 'resolveMessage'])->whereNumber('messageId')->name('messages.resolve');
    Route::post('/regles-bancaires', [CabinetPilotageController::class, 'storeRule'])->name('rules.store');
    Route::post('/import-bancaire-intelligent', [CabinetPilotageController::class, 'previewSmartBankImport'])->name('bank.preview');
    Route::post('/ocr-facture', [CabinetPilotageController::class, 'analyzeInvoice'])->name('ocr.analyze');
});

// ===== Assistant IA conversationnel (Gemini / Groq / OpenAI-compatible / repli local) =====
Route::middleware(['auth', 'verified', 'company.required'])->prefix('assistant-ia')->name('ai.')->group(function () {
    Route::get('/', [AiChatController::class, 'index'])->name('index');
    Route::get('/historique', [AiChatController::class, 'history'])->name('history');
    Route::post('/message', [AiChatController::class, 'send'])->middleware('throttle:20,1')->name('send');
    Route::post('/action', [AiChatController::class, 'executeAction'])->middleware('throttle:20,1')->name('action');
    Route::delete('/vider', [AiChatController::class, 'clear'])->name('clear');
});
