<?php

namespace App\Http\Controllers;

use App\Support\CrossModuleLinkService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ModuleTraceController extends Controller
{
    private const ENTITY_MODULES = [
        'sales_invoice' => 'sales',
        'customer_payment' => 'sales',
        'sales_order' => 'sales',
        'purchase_invoice' => 'purchasing',
        'supplier_payment' => 'purchasing',
        'purchase_order' => 'purchasing',
        'pay_run' => 'payroll',
        'payroll_payment' => 'payroll',
        'asset_depreciation' => 'assets',
        'cash_register' => 'cash',
        'bank_statement' => 'treasury',
        'tax_declaration' => 'tax',
    ];

    public function index(Request $request)
    {
        $company = $this->currentCompany($request);
        $roots = [];
        if ($this->canAccessCompanyModule($request, $company, 'sales', 'can_view')) {
            $sales = \App\Modules\Sales\Models\SalesInvoice::where('company_id', $company->id)->latest('id')->limit(10)->get();
            foreach ($sales as $invoice) {
                $roots[] = [
                    'entityType' => 'sales_invoice',
                    'recordId' => $invoice->id,
                    'label' => 'Facture ' . $invoice->reference,
                    'status' => $invoice->status,
                ];
            }
        }
        if ($this->canAccessCompanyModule($request, $company, 'purchasing', 'can_view')) {
            $purchases = \App\Modules\Purchasing\Models\PurchaseInvoice::where('company_id', $company->id)->latest('id')->limit(10)->get();
            foreach ($purchases as $invoice) {
                $roots[] = [
                    'entityType' => 'purchase_invoice',
                    'recordId' => $invoice->id,
                    'label' => 'Achat ' . $invoice->reference,
                    'status' => $invoice->status,
                ];
            }
        }
        return Inertia::render('System/ModuleTrace', [
            'trace' => ['root' => null, 'nodes' => [], 'links' => []],
            'roots' => $roots,
        ]);
    }

    public function show(Request $request, string $entityType, int $recordId, CrossModuleLinkService $links)
    {
        $company = $this->currentCompany($request);
        $module = self::ENTITY_MODULES[$entityType] ?? null;
        abort_unless($module !== null, 404);
        abort_unless($this->canAccessCompanyModule($request, $company, $module, 'can_view'), 403);

        return Inertia::render('System/ModuleTrace', [
            'trace' => $links->graph($company, $entityType, $recordId),
        ]);
    }

    public function json(Request $request, string $entityType, int $recordId, CrossModuleLinkService $links)
    {
        $company = $this->currentCompany($request);
        return response()->json($links->graph($company, $entityType, $recordId));
    }
}
