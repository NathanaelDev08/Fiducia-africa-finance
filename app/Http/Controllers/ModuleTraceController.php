<?php

namespace App\Http\Controllers;

use App\Support\CrossModuleLinkService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ModuleTraceController extends Controller
{
    public function index(Request $request)
    {
        $company = $this->currentCompany($request);
        $roots = [];
        $sales = \App\Modules\Sales\Models\SalesInvoice::where('company_id', $company->id)->latest('id')->limit(10)->get();
        foreach ($sales as $invoice) {
            $roots[] = [
                'entityType' => 'sales_invoice',
                'recordId' => $invoice->id,
                'label' => 'Facture ' . $invoice->reference,
                'status' => $invoice->status,
            ];
        }
        $purchases = \App\Modules\Purchasing\Models\PurchaseInvoice::where('company_id', $company->id)->latest('id')->limit(10)->get();
        foreach ($purchases as $invoice) {
            $roots[] = [
                'entityType' => 'purchase_invoice',
                'recordId' => $invoice->id,
                'label' => 'Achat ' . $invoice->reference,
                'status' => $invoice->status,
            ];
        }
        return Inertia::render('System/ModuleTrace', [
            'trace' => ['root' => null, 'nodes' => [], 'links' => []],
            'roots' => $roots,
        ]);
    }

    public function show(Request $request, string $entityType, int $recordId, CrossModuleLinkService $links)
    {
        $company = $this->currentCompany($request);
        abort_unless(in_array($entityType, [
            'sales_invoice',
            'purchase_invoice',
            'customer_payment',
            'supplier_payment',
            'pay_run',
            'payroll_payment',
            'asset_depreciation',
            'cash_register',
            'bank_statement',
            'tax_declaration',
            'sales_order',
            'purchase_order',
        ], true), 404);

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
