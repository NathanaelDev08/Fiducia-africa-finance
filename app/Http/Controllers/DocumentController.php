<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\PdfBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class DocumentController extends Controller
{
    protected function company(): Company
    {
        return $this->currentCompany(request());
    }

    protected function output($pdf, string $filename, string $mode)
    {
        $pdf->setPaper('a4', 'portrait');
        return $mode === 'stream' ? $pdf->stream($filename) : $pdf->download($filename);
    }

    // ═══════════ FACTURE CLIENT / FOURNISSEUR ═══════════
    public function invoiceView($id) { return $this->invoice($id, 'stream', 'sale'); }
    public function invoicePdf($id)  { return $this->invoice($id, 'download', 'sale'); }
    public function purchaseView($id) { return $this->invoice($id, 'stream', 'purchase'); }
    public function purchasePdf($id)  { return $this->invoice($id, 'download', 'purchase'); }

    protected function invoice($id, string $mode, string $kind)
    {
        $company = $this->company();
        $module = $kind === 'sale' ? 'sales' : 'purchasing';
        abort_unless($this->canAccessCompanyModule(request(), $company, $module, 'can_view'), 403);
        $table = $kind === 'sale' ? 'sales_invoices' : 'purchase_invoices';
        if (!Schema::hasTable($table)) abort(404, 'Table introuvable');

        $inv = DB::table($table)->where('id', $id)->first();
        if (!$inv || (int) ($inv->company_id ?? 0) !== (int) $company->id) {
            abort(404, 'Facture introuvable');
        }

        // Tiers (client ou fournisseur)
        $party = null;
        try {
            $ptable = $kind === 'sale' ? 'clients' : 'suppliers';
            $pid = $inv->client_id ?? $inv->supplier_id ?? null;
            if ($ptable && $pid && Schema::hasTable($ptable)) {
                $p = DB::table($ptable)->where('id', $pid)->first();
                if ($p) $party = [
                    'name' => $p->name ?? '—',
                    'code' => $p->code ?? null,
                    'contact' => $p->contact_name ?? null,
                    'address' => $p->address ?? null,
                    'phone' => $p->phone ?? null,
                    'email' => $p->email ?? null,
                    'tax_number' => $p->tax_number ?? null,
                    'account_number' => $p->account_number ?? null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Document invoice party lookup failed', ['kind' => $kind, 'invoice_id' => $id, 'exception' => $e->getMessage()]);
        }

        // Lignes de la facture
        $items = [];
        $cands = $kind === 'sale'
            ? [['sales_invoice_items', 'sales_invoice_id'], ['sales_invoice_items', 'invoice_id']]
            : [['purchase_invoice_items', 'purchase_invoice_id'], ['purchase_invoice_items', 'invoice_id']];
        foreach ($cands as $c) {
            if (Schema::hasTable($c[0]) && in_array($c[1], Schema::getColumnListing($c[0]))) {
                $items = DB::table($c[0])->where($c[1], $id)->get()->map(function ($it) {
                    $stock = isset($it->stock_item_id) && $it->stock_item_id
                        ? DB::table('stock_items')->where('id', $it->stock_item_id)->first(['code', 'name'])
                        : null;
                    $warehouse = isset($it->warehouse_id) && $it->warehouse_id
                        ? DB::table('warehouses')->where('id', $it->warehouse_id)->value('name')
                        : null;
                    $lot = $it->lot_number ?? null;
                    return [
                        'label' => $it->description ?? $it->label ?? $stock->name ?? $it->name ?? 'Prestation',
                        'qty' => (float) ($it->quantity ?? $it->qty ?? 1),
                        'pu' => (float) ($it->unit_price ?? $it->price ?? 0),
                        'total' => (float) ($it->total_ht ?? $it->amount ?? 0),
                        'tax' => (float) ($it->tax_rate ?? 0),
                        'code' => $stock->code ?? null,
                        'warehouse' => $warehouse,
                        'lot' => $lot,
                    ];
                })->toArray();
                break;
            }
        }
        if (empty($items)) {
            $items = [[
                'label' => $kind === 'sale' ? 'Prestations / ventes' : 'Achats fournisseurs',
                'qty' => 1,
                'pu' => (float) ($inv->total_ht ?? 0),
                'total' => (float) ($inv->total_ht ?? 0),
                'tax' => (float) ($inv->total_ht ?? 0) > 0
                    ? round((float) ($inv->total_tax ?? $inv->total_vat ?? 0) / (float) $inv->total_ht * 100, 2)
                    : 0,
                'code' => null,
                'warehouse' => null,
                'lot' => null,
            ]];
        }

        $accountingEntry = null;
        if (! empty($inv->accounting_entry_id)) {
            $entry = DB::table('journal_entries')->where('id', $inv->accounting_entry_id)->first();
            if ($entry) {
                $accountingEntry = [
                    'reference' => $entry->reference ?? null,
                    'status' => $entry->status ?? null,
                    'entry_date' => $entry->entry_date ?? null,
                    'total_debit' => (float) ($entry->total_debit ?? 0),
                    'total_credit' => (float) ($entry->total_credit ?? 0),
                ];
            }
        }
        $payments = collect();
        $paymentTable = $kind === 'sale' ? 'customer_payments' : 'supplier_payments';
        if (Schema::hasTable($paymentTable)) {
            $invoiceColumn = $kind === 'sale' ? 'sales_invoice_id' : 'purchase_invoice_id';
            $payments = DB::table($paymentTable)
                ->where('company_id', $company->id)
                ->where($invoiceColumn, $id)
                ->orderBy('payment_date')
                ->get(['reference', 'payment_date', 'payment_method', 'amount', 'accounting_entry_id']);
        }
        $attachments = collect();
        if (Schema::hasTable('financial_attachments')) {
            $attachments = DB::table('financial_attachments')
                ->where('company_id', $company->id)
                ->where('entity_type', $kind === 'sale' ? 'sale_invoice' : 'purchase_invoice')
                ->where('record_id', $id)
                ->orderByDesc('created_at')
                ->get(['original_name', 'document_type', 'created_at']);
        }
        $creditNotes = [];
        $creditTable = $kind === 'sale' ? 'sales_invoices' : 'purchase_invoices';
        $creditColumn = $kind === 'sale' ? 'credit_note_of_id' : 'credit_note_of_id';
        if (Schema::hasTable($creditTable) && in_array($creditColumn, Schema::getColumnListing($creditTable))) {
            $creditNotes = DB::table($creditTable)
                ->where('company_id', $company->id)
                ->where($creditColumn, $id)
                ->where('status', '!=', 'cancelled')
                ->get(['reference', 'invoice_date', 'total_ttc', 'status'])
                ->map(fn ($credit) => [
                    'reference' => $credit->reference,
                    'date' => $credit->invoice_date,
                    'amount' => (float) $credit->total_ttc,
                    'status' => $credit->status,
                ])->all();
        }

        $doc = [
            'kind' => $kind,
            'title' => $kind === 'sale' ? 'FACTURE' : 'FACTURE FOURNISSEUR',
            'number' => $inv->reference ?? $inv->number ?? ('FAC-' . $id),
            'date' => $inv->invoice_date ?? $inv->issue_date ?? null,
            'due_date' => $inv->due_date ?? null,
            'status' => $inv->status ?? 'pending',
            'party' => $party,
            'items' => $items,
            'total_ht' => (float) ($inv->total_ht ?? 0),
            'total_tax' => (float) ($inv->total_tax ?? $inv->total_vat ?? 0),
            'total_ttc' => (float) ($inv->total_ttc ?? 0),
            'amount_paid' => (float) ($inv->amount_paid ?? 0),
            'approval_status' => $inv->approval_status ?? null,
            'submitted_at' => $inv->submitted_at ?? null,
            'validated_at' => $inv->validated_at ?? null,
            'cancelled_at' => $inv->cancelled_at ?? null,
            'notes' => $inv->notes ?? null,
            'accounting_entry' => $accountingEntry,
            'payments' => $payments->map(fn ($payment) => [
                'reference' => $payment->reference,
                'date' => $payment->payment_date,
                'method' => $payment->payment_method,
                'amount' => (float) $payment->amount,
                'posted' => ! is_null($payment->accounting_entry_id),
            ]),
            'attachments' => $attachments->map(fn ($attachment) => [
                'name' => $attachment->original_name,
                'type' => $attachment->document_type,
                'date' => $attachment->created_at,
            ]),
            'credit_notes' => $creditNotes,
            'trace_url' => route($kind === 'sale' ? 'modules.trace' : 'modules.trace', [
                'entityType' => $kind === 'sale' ? 'sales_invoice' : 'purchase_invoice',
                'recordId' => $id,
            ]),
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('documents.invoice-pdf', [
            'doc' => $doc,
            'company' => $company,
            'brandLogo' => PdfBranding::logo($company),
        ]);

        return $this->output($pdf, strtolower($doc['number']) . '.pdf', $mode);
    }

    // ═══════════ REÇUS DE PAIEMENT ═══════════
    public function receiptView($id) { return $this->receipt($id, 'stream', 'client'); }
    public function receiptPdf($id)  { return $this->receipt($id, 'download', 'client'); }
    public function supplierReceiptView($id) { return $this->receipt($id, 'stream', 'supplier'); }
    public function supplierReceiptPdf($id)  { return $this->receipt($id, 'download', 'supplier'); }

    protected function receipt($id, string $mode, string $source)
    {
        $company = $this->company();
        $module = $source === 'client' ? 'sales' : 'purchasing';
        abort_unless($this->canAccessCompanyModule(request(), $company, $module, 'can_view'), 403);
        $table = $source === 'client' ? 'customer_payments' : (Schema::hasTable('supplier_payments') ? 'supplier_payments' : 'payments');
        if (!Schema::hasTable($table)) abort(404, 'Table paiements introuvable');

        $pay = DB::table($table)->where('id', $id)->first();
        if (!$pay || !$company || (int) ($pay->company_id ?? 0) !== (int) $company->id) {
            abort(404, 'Paiement introuvable');
        }

        // Facture liée + tiers
        $invoiceRef = null; $partyName = null; $restant = null;
        $partyCode = null;
        $partyTaxNumber = null;
        $partyAddress = null;
        $partyPhone = null;
        $partyEmail = null;
        $accountingEntry = null;
        $invoiceStatus = null;
        try {
            $invTable = $source === 'client' ? 'sales_invoices' : 'purchase_invoices';
            $invId = $pay->sales_invoice_id ?? $pay->invoice_id ?? $pay->purchase_invoice_id ?? null;
            if ($invId && Schema::hasTable($invTable)) {
                $inv = DB::table($invTable)->where('id', $invId)->first();
                if ($inv) {
                    $invoiceRef = $inv->reference ?? $inv->number ?? null;
                    $restant = (float) $inv->total_ttc - (float) $inv->amount_paid;
                    $invoiceStatus = $inv->status ?? null;
                    if (! empty($inv->accounting_entry_id)) {
                        $entry = DB::table('journal_entries')->where('id', $inv->accounting_entry_id)->first();
                        if ($entry) {
                            $accountingEntry = [
                                'reference' => $entry->reference ?? null,
                                'status' => $entry->status ?? null,
                                'entry_date' => $entry->entry_date ?? null,
                            ];
                        }
                    }
                    $pid = $inv->client_id ?? $inv->supplier_id ?? null;
                    $ptable = $source === 'client' ? 'clients' : 'suppliers';
                    if ($pid && Schema::hasTable($ptable)) {
                        $p = DB::table($ptable)->where('id', $pid)->first();
                        $partyName = $p->name ?? null;
                        $partyCode = $p->code ?? null;
                        $partyTaxNumber = $p->tax_number ?? null;
                        $partyAddress = $p->address ?? null;
                        $partyPhone = $p->phone ?? null;
                        $partyEmail = $p->email ?? null;
                    }
                }
            }
            if (!$partyName) {
                $ptable = $source === 'client' ? 'clients' : 'suppliers';
                $pid = $pay->client_id ?? $pay->supplier_id ?? null;
                if ($pid && Schema::hasTable($ptable)) {
                    $p = DB::table($ptable)->where('id', $pid)->first();
                    $partyName = $p->name ?? null;
                    $partyCode ??= $p->code ?? null;
                    $partyTaxNumber ??= $p->tax_number ?? null;
                    $partyAddress ??= $p->address ?? null;
                    $partyPhone ??= $p->phone ?? null;
                    $partyEmail ??= $p->email ?? null;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Document receipt party lookup failed', ['source' => $source, 'payment_id' => $id, 'exception' => $e->getMessage()]);
        }

        $doc = [
            'source' => $source,
            'number' => $pay->reference ?? ('REC-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT)),
            'date' => $pay->payment_date ?? $pay->created_at ?? null,
            'amount' => (float) ($pay->amount ?? 0),
            'method' => $pay->payment_method ?? 'Virement bancaire',
            'party_name' => $partyName ?? '—',
            'party_code' => $partyCode,
            'party_tax_number' => $partyTaxNumber,
            'party_address' => $partyAddress,
            'party_phone' => $partyPhone,
            'party_email' => $partyEmail,
            'invoice_ref' => $invoiceRef,
            'restant' => $restant,
            'invoice_status' => $invoiceStatus,
            'accounting_entry' => $accountingEntry,
            'payment_posted' => ! is_null($pay->accounting_entry_id ?? null),
            'notes' => $pay->notes ?? null,
            'trace_url' => route('modules.trace', [
                'entityType' => $source === 'client' ? 'customer_payment' : 'supplier_payment',
                'recordId' => $id,
            ]),
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('documents.receipt-pdf', [
            'doc' => $doc,
            'company' => $company,
            'brandLogo' => PdfBranding::logo($company),
        ]);

        return $this->output($pdf, strtolower($doc['number']) . '.pdf', $mode);
    }

    // ═══════════ CENTRE DES DOCUMENTS (liste complète) ═══════════
    public function index(Request $request)
    {
        $company = $this->company();
        $cid = $company ? $company->id : 0;
        $canSales = $this->canAccessCompanyModule($request, $company, 'sales', 'can_view');
        $canPurchasing = $this->canAccessCompanyModule($request, $company, 'purchasing', 'can_view');
        $canTax = $this->canAccessCompanyModule($request, $company, 'tax', 'can_view');
        $docs = collect();

        try {
            if ($canSales && Schema::hasTable('sales_invoices')) {
                foreach (DB::table('sales_invoices')->leftJoin('clients', 'sales_invoices.client_id', '=', 'clients.id')
                    ->where('sales_invoices.company_id', $cid)->orderByDesc('sales_invoices.id')->limit(500)
                    ->get(['sales_invoices.*', 'clients.name as party']) as $r) {
                    $docs->push(['id' => $r->id, 'type' => 'facture_vente', 'label' => 'Facture de vente',
                        'reference' => $r->reference ?? ('FV-' . $r->id), 'date' => $r->invoice_date ?? null,
                        'party' => $r->party ?? '—', 'total' => (float) ($r->total_ttc ?? 0), 'status' => $r->status ?? 'draft',
                        'view' => 'documents.invoice.view', 'pdf' => 'documents.invoice.pdf']);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Documents index sales_invoices query failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        try {
            if ($canPurchasing && Schema::hasTable('purchase_invoices')) {
                foreach (DB::table('purchase_invoices')->leftJoin('suppliers', 'purchase_invoices.supplier_id', '=', 'suppliers.id')
                    ->where('purchase_invoices.company_id', $cid)->orderByDesc('purchase_invoices.id')->limit(500)
                    ->get(['purchase_invoices.*', 'suppliers.name as party']) as $r) {
                    $docs->push(['id' => $r->id, 'type' => 'facture_achat', 'label' => "Facture d'achat",
                        'reference' => $r->reference ?? ('FA-' . $r->id), 'date' => $r->invoice_date ?? null,
                        'party' => $r->party ?? '—', 'total' => (float) ($r->total_ttc ?? 0), 'status' => $r->status ?? 'draft',
                        'view' => 'documents.purchase.view', 'pdf' => 'documents.purchase.pdf']);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Documents index purchase_invoices query failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        try {
            if ($canSales && Schema::hasTable('sales_orders')) {
                foreach (DB::table('sales_orders')->leftJoin('clients', 'sales_orders.client_id', '=', 'clients.id')
                    ->where('sales_orders.company_id', $cid)->orderByDesc('sales_orders.id')->limit(500)
                    ->get(['sales_orders.*', 'clients.name as party']) as $r) {
                    $docs->push(['id' => $r->id, 'type' => 'devis', 'label' => 'Devis',
                        'reference' => $r->reference ?? ('DEV-' . $r->id), 'date' => $r->order_date ?? null,
                        'party' => $r->party ?? '—', 'total' => (float) ($r->total_ttc ?? 0), 'status' => $r->status ?? 'draft',
                        'view' => 'documents.order.view', 'pdf' => 'documents.order.pdf']);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Documents index sales_orders query failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        try {
            $ot = Schema::hasTable('purchase_orders') ? 'purchase_orders' : (Schema::hasTable('purchasing_orders') ? 'purchasing_orders' : null);
            if ($canPurchasing && $ot) {
                foreach (DB::table($ot)->leftJoin('suppliers', $ot . '.supplier_id', '=', 'suppliers.id')
                    ->where($ot . '.company_id', $cid)->orderByDesc($ot . '.id')->limit(500)
                    ->get([$ot . '.*', 'suppliers.name as party']) as $r) {
                    $docs->push(['id' => $r->id, 'type' => 'commande', 'label' => 'Bon de commande',
                        'reference' => $r->reference ?? ('BC-' . $r->id), 'date' => $r->order_date ?? null,
                        'party' => $r->party ?? '—', 'total' => (float) ($r->total_ttc ?? 0), 'status' => $r->status ?? 'draft',
                        'view' => 'documents.purchase_order.view', 'pdf' => 'documents.purchase_order.pdf']);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Documents index purchase_orders query failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        try {
            if ($canSales && Schema::hasTable('customer_payments')) {
                foreach (DB::table('customer_payments')->leftJoin('clients', 'customer_payments.client_id', '=', 'clients.id')
                    ->where('customer_payments.company_id', $cid)->orderByDesc('customer_payments.id')->limit(500)
                    ->get(['customer_payments.*', 'clients.name as party']) as $r) {
                    $docs->push(['id' => $r->id, 'type' => 'recu_client', 'label' => 'Reçu de paiement',
                        'reference' => $r->reference ?? ('REC-' . $r->id), 'date' => $r->payment_date ?? null,
                        'party' => $r->party ?? '—', 'total' => (float) ($r->amount ?? 0), 'status' => 'paid',
                        'view' => 'documents.receipt.view', 'pdf' => 'documents.receipt.pdf']);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Documents index customer_payments query failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        try {
            $pt = Schema::hasTable('supplier_payments') ? 'supplier_payments' : (Schema::hasTable('purchasing_payments') ? 'purchasing_payments' : null);
            if ($canPurchasing && $pt) {
                foreach (DB::table($pt)->leftJoin('suppliers', $pt . '.supplier_id', '=', 'suppliers.id')
                    ->where($pt . '.company_id', $cid)->orderByDesc($pt . '.id')->limit(500)
                    ->get([$pt . '.*', 'suppliers.name as party']) as $r) {
                    $docs->push(['id' => $r->id, 'type' => 'recu_fournisseur', 'label' => 'Reçu fournisseur',
                        'reference' => $r->reference ?? ('RECF-' . $r->id), 'date' => $r->payment_date ?? null,
                        'party' => $r->party ?? '—', 'total' => (float) ($r->amount ?? 0), 'status' => 'paid',
                        'view' => 'documents.supplier_receipt.view', 'pdf' => 'documents.supplier_receipt.pdf']);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Documents index supplier_payments query failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        try {
            if ($canTax && Schema::hasTable('tax_declarations')) {
                foreach (DB::table('tax_declarations')->where('company_id', $cid)->orderByDesc('id')->limit(500)->get() as $declaration) {
                    $docs->push([
                        'id' => $declaration->id,
                        'type' => 'declaration_fiscale',
                        'label' => 'Déclaration fiscale',
                        'reference' => $declaration->reference ?? ($declaration->tax_name ?? 'DECL-' . $declaration->id),
                        'date' => $declaration->period ?? null,
                        'party' => '—',
                        'total' => (float) ($declaration->tax_amount ?? 0),
                        'status' => $declaration->status ?? 'pending',
                        'view' => null,
                        'pdf' => null,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Documents index tax_declarations query failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        $docs = $docs->sortByDesc(fn ($d) => $d['date'] ?? '')->values();
        $entityTypes = [
            'facture_vente' => 'sale_invoice',
            'facture_achat' => 'purchase_invoice',
            'recu_client' => 'customer_payment',
            'recu_fournisseur' => 'supplier_payment',
            'declaration_fiscale' => 'tax_declaration',
        ];
        $documentsByEntity = $docs->groupBy(fn (array $doc) => $entityTypes[$doc['type']] ?? null);
        $attachments = collect();
        if (Schema::hasTable('financial_attachments')) {
            foreach ($documentsByEntity as $entityType => $entityDocs) {
                if (! $entityType) {
                    continue;
                }
                $attachments = $attachments->concat(
                    DB::table('financial_attachments')
                        ->where('company_id', $cid)
                        ->where('entity_type', $entityType)
                        ->whereIn('record_id', $entityDocs->pluck('id'))
                        ->get(['id', 'entity_type', 'record_id', 'original_name', 'file_size', 'uploaded_by', 'created_at'])
                );
            }
        }
        $attachmentsByRecord = $attachments->groupBy(fn ($attachment) => $attachment->entity_type . ':' . $attachment->record_id);
        $docs = $docs->map(function (array $doc) use ($entityTypes, $attachmentsByRecord, $request): array {
            $entityType = $entityTypes[$doc['type']] ?? null;
            $module = match ($entityType) {
                'sale_invoice', 'customer_payment' => 'sales',
                'purchase_invoice', 'supplier_payment' => 'purchasing',
                'tax_declaration' => 'tax',
                default => null,
            };
            $doc['entity_type'] = $entityType;
            $doc['can_upload'] = $module !== null && $request->user()->hasModulePermission($module, 'can_create');
            $doc['attachments'] = $entityType
                ? ($attachmentsByRecord[$entityType . ':' . $doc['id']] ?? collect())->map(fn ($attachment) => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'size' => (int) $attachment->file_size,
                    'uploaded_by' => $attachment->uploaded_by,
                    'created_at' => $attachment->created_at,
                ])->values()
                : [];

            return $doc;
        });

        return Inertia::render('Documents/Index', [
            'documents' => $docs,
            'company' => ['name' => $company->name ?? '—', 'currency' => $company->currency ?? 'FCFA'],
        ]);
    }

    // ═══════════ DEVIS & BONS DE COMMANDE PDF ═══════════
    public function orderView($id) { return $this->order($id, 'stream', 'sale'); }
    public function orderPdf($id) { return $this->order($id, 'download', 'sale'); }
    public function purchaseOrderView($id) { return $this->order($id, 'stream', 'purchase'); }
    public function purchaseOrderPdf($id) { return $this->order($id, 'download', 'purchase'); }

    protected function order($id, string $mode, string $kind)
    {
        $company = $this->company();
        $module = $kind === 'sale' ? 'sales' : 'purchasing';
        abort_unless($this->canAccessCompanyModule(request(), $company, $module, 'can_view'), 403);
        $table = $kind === 'sale' ? 'sales_orders' : (Schema::hasTable('purchase_orders') ? 'purchase_orders' : 'purchasing_orders');
        if (!Schema::hasTable($table)) abort(404, 'Table introuvable');

        $o = DB::table($table)->where('id', $id)->first();
        if (!$o || !$company || (int) ($o->company_id ?? 0) !== (int) $company->id) {
            abort(404);
        }

        $party = null;
        try {
            $pt = $kind === 'sale' ? 'clients' : 'suppliers';
            $pid = $o->client_id ?? $o->supplier_id ?? null;
            if ($pid && Schema::hasTable($pt)) {
                $p = DB::table($pt)->where('id', $pid)->first();
                if ($p) $party = [
                    'name' => $p->name ?? '—',
                    'code' => $p->code ?? null,
                    'address' => $p->address ?? null,
                    'phone' => $p->phone ?? null,
                    'email' => $p->email ?? null,
                    'tax_number' => $p->tax_number ?? null,
                    'account_number' => $p->account_number ?? null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Document order party lookup failed', ['kind' => $kind, 'order_id' => $id, 'exception' => $e->getMessage()]);
        }

        $items = [];
        $cands = $kind === 'sale'
            ? [['sales_order_items', 'sales_order_id'], ['sales_order_items', 'order_id']]
            : [['purchase_order_items', 'purchase_order_id'], ['purchase_order_items', 'order_id'], ['purchase_order_lines', 'purchase_order_id']];
        foreach ($cands as $cand) {
            if (Schema::hasTable($cand[0]) && in_array($cand[1], Schema::getColumnListing($cand[0]))) {
                $items = DB::table($cand[0])->where($cand[1], $id)->get()->map(function ($it) {
                    $stock = isset($it->stock_item_id) && $it->stock_item_id
                        ? DB::table('stock_items')->where('id', $it->stock_item_id)->first(['code', 'name'])
                        : null;
                    $warehouse = isset($it->warehouse_id) && $it->warehouse_id
                        ? DB::table('warehouses')->where('id', $it->warehouse_id)->value('name')
                        : null;
                    return [
                        'label' => $it->description ?? $it->label ?? $stock->name ?? $it->name ?? 'Article',
                        'qty' => (float) ($it->quantity ?? $it->qty ?? 1),
                        'pu' => (float) ($it->unit_price ?? $it->price ?? 0),
                        'total' => (float) ($it->total_ht ?? $it->amount ?? ((float) ($it->quantity ?? 1) * (float) ($it->unit_price ?? 0))),
                        'tax' => (float) ($it->tax_rate ?? 18),
                        'code' => $stock->code ?? null,
                        'warehouse' => $warehouse,
                        'lot' => $it->lot_number ?? null,
                    ];
                })->toArray();
                break;
            }
        }

        $ht = (float) ($o->total_ht ?? array_sum(array_column($items, 'total')));
        $tax = (float) ($o->total_tax ?? $o->total_vat ?? round($ht * 0.18));
        $ttc = (float) ($o->total_ttc ?? ($ht + $tax));
        if (empty($items)) $items = [['label' => $kind === 'sale' ? 'Prestation proposée' : 'Articles commandés', 'qty' => 1, 'pu' => $ht, 'total' => $ht, 'tax' => $ht > 0 ? round($tax / $ht * 100, 2) : 0, 'code' => null, 'warehouse' => null, 'lot' => null]];

        $doc = [
            'kind' => $kind,
            'title' => $kind === 'sale' ? 'DEVIS' : 'BON DE COMMANDE',
            'number' => $o->reference ?? ('DEV-' . $id),
            'date' => $o->order_date ?? $o->created_at ?? null,
            'due_date' => $kind === 'sale' ? ($o->validity_date ?? null) : null,
            'status' => $o->status ?? 'draft',
            'party' => $party,
            'items' => $items,
            'total_ht' => $ht, 'total_tax' => $tax, 'total_ttc' => $ttc,
            'amount_paid' => 0,
            'notes' => $o->notes ?? null,
            'signature_name' => $o->signature_name ?? null,
            'signed_at' => $o->signed_at ?? null,
            'signature_data' => $o->signature_data ?? null,
            'trace_url' => route('modules.trace', [
                'entityType' => $kind === 'sale' ? 'sales_order' : 'purchase_order',
                'recordId' => $id,
            ]),
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('documents.invoice-pdf', [
            'doc' => $doc, 'company' => $company,
            'brandLogo' => PdfBranding::logo($company),
        ]);

        return $this->output($pdf, strtolower($doc['number']) . '.pdf', $mode);
    }
}
