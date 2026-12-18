<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Tax\Models\TaxDeclaration;
use App\Modules\Tax\Models\FiscalDeadline;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceItem;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Services\SalesAccountingService;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\InvoiceLineAmounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdvancedErpController extends Controller
{
    protected function company(Request $request): Company
    {
        return $this->currentCompany($request);
    }

    public function index(Request $request)
    {
        $company = $this->company($request);
        abort_unless(
            $request->user()->isSuperAdmin()
            || $this->isCompanyAdmin($request, $company)
            || $request->user()->hasModulePermission('sales', 'can_view')
            || $request->user()->hasModulePermission('treasury', 'can_view')
            || $request->user()->hasModulePermission('accounting', 'can_view'),
            403
        );
        $forecast = $this->buildForecast($company);
        $refunds = DB::table('erp_credit_refunds')
            ->where('company_id', $company->id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();
        $rules = DB::table('erp_approval_rules')
            ->where('company_id', $company->id)
            ->orderBy('entity_type')
            ->get();
        $delegations = DB::table('erp_approval_delegations')
            ->where('company_id', $company->id)
            ->orderByDesc('starts_at')
            ->get();
        $notificationSettings = DB::table('erp_notification_settings')
            ->where('company_id', $company->id)
            ->where(function ($query) use ($request): void {
                $query->whereNull('user_id')->orWhere('user_id', $request->user()->id);
            })
            ->get();
        $creditNotes = SalesInvoice::where('company_id', $company->id)
            ->whereNotNull('credit_note_of_id')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('invoice_date')
            ->get(['id', 'reference', 'total_ttc']);
        $quotations = SalesOrder::where('company_id', $company->id)
            ->whereIn('status', ['draft', 'sent', 'accepted'])
            ->orderByDesc('order_date')
            ->get(['id', 'reference', 'status']);
        $users = $company->users()->wherePivot('is_active', true)->get(['users.id', 'users.name', 'users.email']);
        $departments = \App\Modules\Hr\Models\Department::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('System/Advanced', [
            'forecast' => $forecast,
            'refunds' => $refunds,
            'approvalRules' => $rules,
            'delegations' => $delegations,
            'notificationSettings' => $notificationSettings,
            'creditNotes' => $creditNotes,
            'quotations' => $quotations,
            'users' => $users,
            'departments' => $departments,
            'initialTab' => $request->query('tab', 'forecast'),
        ]);
    }

    public function forecast(Request $request)
    {
        $this->authorizeModule($request, 'treasury', 'can_edit');
        $company = $this->company($request);
        $forecast = $this->buildForecast($company);
        DB::table('erp_treasury_forecasts')->updateOrInsert(
            ['company_id' => $company->id, 'snapshot_date' => now()->toDateString()],
            [
                'forecast_30' => $forecast['forecast_30'],
                'forecast_60' => $forecast['forecast_60'],
                'forecast_90' => $forecast['forecast_90'],
                'opening_cash' => $forecast['opening_cash'],
                'details' => json_encode($forecast['details']),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
        return back()->with('success', 'Prévision de trésorerie recalculée.');
    }

    public function storeRefund(Request $request)
    {
        $this->authorizeModule($request, 'sales', 'can_create');
        $company = $this->company($request);
        $data = $request->validate([
            'sales_invoice_id' => ['required', 'integer', 'exists:sales_invoices,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:cash,bank'],
        ]);

        return DB::transaction(function () use ($company, $data, $request) {
            $invoice = SalesInvoice::query()->where('company_id', $company->id)
                ->lockForUpdate()->findOrFail($data['sales_invoice_id']);
            if (! $invoice->credit_note_of_id) {
                return back()->with('error', 'Le remboursement ne peut être créé que sur un avoir client.');
            }
            $refunded = (float) DB::table('erp_credit_refunds')
                ->where('sales_invoice_id', $invoice->id)
                ->where('status', '!=', 'cancelled')
                ->sum('amount');
            $creditMax = (float) $invoice->total_ttc;
            $amount = (float) $data['amount'];
            if ($refunded + $amount > $creditMax + 0.001) {
                return back()->with('error', 'Le remboursement dépasse le montant disponible sur l’avoir.');
            }
            $reference = $this->nextRef('REM', 'erp_credit_refunds');
            $refundId = DB::table('erp_credit_refunds')->insertGetId([
                'company_id' => $company->id,
                'sales_invoice_id' => $invoice->id,
                'reference' => $reference,
                'amount' => $amount,
                'method' => $data['method'],
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            activity()->performedOn($invoice)->causedBy($request->user())
                ->withProperties(['refund_id' => $refundId, 'amount' => $amount, 'method' => $data['method']])
                ->log('Création remboursement avoir');
            return back()->with('success', 'Remboursement ' . $reference . ' enregistré.');
        });
    }

    public function postRefund(Request $request, int $refund)
    {
        $this->authorizeModule($request, 'accounting', 'can_create');
        $company = $this->company($request);
        $updated = DB::transaction(function () use ($company, $refund, $request): bool {
            $row = DB::table('erp_credit_refunds')->where('id', $refund)
                ->where('company_id', $company->id)->lockForUpdate()->first();
            if (! $row || $row->status !== 'draft') {
                return false;
            }
            $invoice = SalesInvoice::query()->where('company_id', $company->id)
                ->with('client')->findOrFail($row->sales_invoice_id);
            $entry = $this->postRefundAccounting($company, $invoice, $row, $request);
            DB::table('erp_credit_refunds')->where('id', $refund)->update([
                'status' => 'refunded',
                'refunded_at' => now(),
                'refunded_by' => $request->user()->id,
                'accounting_entry_id' => $entry->id,
                'updated_at' => now(),
            ]);
            activity()->causedBy($request->user())->withProperties(['refund_id' => $refund])->log('Remboursement avoir effectué');
            return true;
        });
        return $updated ? back()->with('success', 'Remboursement effectué.') : back()->with('error', 'Remboursement introuvable ou déjà effectué.');
    }

    public function storeNotificationSettings(Request $request)
    {
        $this->authorizeModule($request, 'sales', 'can_edit');
        $company = $this->company($request);
        $data = $request->validate([
            'channel' => ['required', 'in:email,whatsapp,in_app'],
            'enabled' => ['required', 'boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['string', 'max:50'],
        ]);
        DB::table('erp_notification_settings')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $request->user()->id, 'channel' => $data['channel']],
            [
                'enabled' => $data['enabled'],
                'categories' => json_encode($data['categories'] ?? []),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
        return back()->with('success', 'Préférences de notification enregistrées.');
    }

    public function storeApprovalRule(Request $request)
    {
        $this->authorizeModule($request, 'accounting', 'can_edit');
        $company = $this->company($request);
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:40'],
            'department' => ['nullable', 'string', 'max:100'],
            'minimum_amount' => ['required', 'numeric', 'min:0'],
            'approval_level' => ['required', 'integer', 'between:1,10'],
            'approver_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        DB::table('erp_approval_rules')->insert(array_merge($data, [
            'company_id' => $company->id,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        return back()->with('success', 'Règle d’approbation créée.');
    }

    public function storeDelegation(Request $request)
    {
        $this->authorizeModule($request, 'accounting', 'can_edit');
        $company = $this->company($request);
        $data = $request->validate([
            'delegate_id' => ['required', 'integer', 'exists:users,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);
        DB::table('erp_approval_delegations')->insert([
            'company_id' => $company->id,
            'delegator_id' => $request->user()->id,
            'delegate_id' => $data['delegate_id'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return back()->with('success', 'Délégation temporaire enregistrée.');
    }

    public function signQuotation(Request $request, int $quotation)
    {
        $this->authorizeModule($request, 'sales', 'can_edit');
        $company = $this->company($request);
        $data = $request->validate([
            'signature_name' => ['required', 'string', 'max:255'],
            'signature_data' => ['required', 'string'],
        ]);
        $updated = SalesOrder::query()->where('company_id', $company->id)->whereKey($quotation)->update([
            'signature_name' => $data['signature_name'],
            'signature_data' => $data['signature_data'],
            'signed_at' => now(),
        ]);
        return $updated ? back()->with('success', 'Signature enregistrée.') : back()->with('error', 'Devis introuvable.');
    }

    public function barcodeLookup(Request $request)
    {
        $this->authorizeModule($request, 'inventory', 'can_view');
        $company = $this->company($request);
        $data = $request->validate(['barcode' => ['required', 'string', 'max:100']]);
        $item = StockItem::query()->where('company_id', $company->id)
            ->where('barcode', $data['barcode'])->first();
        return response()->json($item ? [
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'barcode' => $item->barcode,
            'quantity_on_hand' => (float) $item->quantity_on_hand,
            'unit_cost' => (float) $item->unit_cost,
        ] : []);
    }

    public function syncOffline(Request $request)
    {
        $this->authorizeModule($request, 'sales', 'can_create');
        $company = $this->company($request);
        $data = $request->validate([
            'client_batch_id' => ['required', 'string', 'max:100'],
            'payload' => ['required', 'array'],
        ]);
        $existing = DB::table('erp_offline_sync_batches')
            ->where('company_id', $company->id)
            ->where('client_batch_id', $data['client_batch_id'])
            ->first();
        if ($existing) {
            return response()->json(['status' => 'idempotent', 'result' => json_decode($existing->result ?: '{}', true)]);
        }
        $result = DB::transaction(function () use ($company, $data, $request): array {
            $processed = 0;
            foreach ($data['payload'] as $operation) {
                if (! is_array($operation) || empty($operation['type'])) {
                    throw new \InvalidArgumentException('Opération hors ligne invalide.');
                }
                if ($operation['type'] === 'barcode_lookup') {
                    $processed++;
                    continue;
                }
                if ($operation['type'] === 'cash_receipt') {
                    $client = Client::query()->where('company_id', $company->id)
                        ->findOrFail((int) ($operation['client_id'] ?? 0));
                    $amount = (float) ($operation['amount'] ?? 0);
                    if ($amount <= 0) {
                        throw new \InvalidArgumentException('Montant d’encaissement hors ligne invalide.');
                    }
                    $reference = 'OFF-' . substr($data['client_batch_id'], 0, 18) . '-' . ($processed + 1);
                    $payment = CustomerPayment::query()->where('company_id', $company->id)
                        ->where('reference', $reference)->first();
                    if (! $payment) {
                        $payment = CustomerPayment::create([
                            'company_id' => $company->id,
                            'client_id' => $client->id,
                            'sales_invoice_id' => isset($operation['invoice_id'])
                                ? SalesInvoice::query()->where('company_id', $company->id)->findOrFail((int) $operation['invoice_id'])->id
                                : null,
                            'reference' => $reference,
                            'payment_date' => $operation['payment_date'] ?? now()->toDateString(),
                            'payment_method' => 'cash',
                            'amount' => $amount,
                        ]);
                        app(SalesAccountingService::class)->postPayment($payment);
                    }
                    $processed++;
                    continue;
                }
                if ($operation['type'] === 'stock_sale') {
                    $client = Client::query()->where('company_id', $company->id)
                        ->findOrFail((int) ($operation['client_id'] ?? 0));
                    $items = $operation['items'] ?? [];
                    if (! is_array($items) || $items === []) {
                        throw new \InvalidArgumentException('Ligne de vente hors ligne vide.');
                    }
                    $reference = 'OFFSALE-' . substr($data['client_batch_id'], 0, 18);
                    $invoice = SalesInvoice::query()->where('company_id', $company->id)
                        ->where('reference', $reference)->first();
                    if (! $invoice) {
                        $invoice = SalesInvoice::create([
                            'company_id' => $company->id,
                            'client_id' => $client->id,
                            'reference' => $reference,
                            'invoice_date' => $operation['invoice_date'] ?? now()->toDateString(),
                            'due_date' => $operation['due_date'] ?? now()->toDateString(),
                            'status' => 'draft',
                            'approval_status' => 'draft',
                            'total_ht' => 0,
                            'total_tax' => 0,
                            'total_ttc' => 0,
                        ]);
                        $ht = 0.0;
                        $tax = 0.0;
                        foreach ($items as $item) {
                            $quantity = (float) ($item['quantity'] ?? 0);
                            $unitPrice = (float) ($item['unit_price'] ?? 0);
                            $taxRate = (float) ($item['tax_rate'] ?? 0);
                            if ($quantity <= 0 || $unitPrice < 0) {
                                throw new \InvalidArgumentException('Ligne de vente hors ligne invalide.');
                            }
                            $amounts = InvoiceLineAmounts::calculate(
                                $quantity,
                                $unitPrice,
                                $taxRate,
                                $company->currency ?? 'XOF'
                            );
                            $lineHt = $amounts['total_ht'];
                            $lineTax = $amounts['total_tax'];
                            $ht += $lineHt;
                            $tax += $lineTax;
                            SalesInvoiceItem::create([
                                'sales_invoice_id' => $invoice->id,
                                'stock_item_id' => isset($item['stock_item_id']) ? (int) $item['stock_item_id'] : null,
                                'warehouse_id' => isset($item['warehouse_id']) ? (int) $item['warehouse_id'] : null,
                                'description' => (string) ($item['description'] ?? 'Article hors ligne'),
                                'quantity' => $quantity,
                                'unit_price' => $unitPrice,
                                'tax_rate' => $taxRate,
                                ...$amounts,
                            ]);
                        }
                        $invoice->update(['total_ht' => $ht, 'total_tax' => $tax, 'total_ttc' => $ht + $tax]);
                        app(SalesAccountingService::class)->postInvoice($invoice->fresh());
                    }
                    $processed++;
                    continue;
                }
                throw new \InvalidArgumentException('Type d’opération hors ligne non pris en charge.');
            }
            $batchId = DB::table('erp_offline_sync_batches')->insertGetId([
                'company_id' => $company->id,
                'user_id' => $request->user()->id,
                'client_batch_id' => $data['client_batch_id'],
                'status' => 'synchronized',
                'payload' => json_encode($data['payload']),
                'result' => json_encode(['accepted' => true, 'items' => $processed]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            activity()->causedBy($request->user())->withProperties(['batch_id' => $batchId, 'client_batch_id' => $data['client_batch_id']])
                ->log('Synchronisation hors ligne');
            return ['accepted' => true, 'items' => $processed];
        });
        return response()->json(['status' => 'synchronized', 'result' => $result]);
    }

    private function buildForecast(Company $company): array
    {
        $today = now()->startOfDay();
        $receivable30 = (float) SalesInvoice::where('company_id', $company->id)
            ->whereIn('status', ['posted', 'validated'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(30))
            ->get()->sum(fn (SalesInvoice $invoice) => max(0, (float) $invoice->total_ttc - (float) $invoice->amount_paid));
        $payable30 = (float) PurchaseInvoice::where('company_id', $company->id)
            ->whereIn('status', ['posted', 'validated'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(30))
            ->get()->sum(fn (PurchaseInvoice $invoice) => max(0, (float) $invoice->total_ttc - (float) $invoice->amount_paid));
        $receivable60 = (float) SalesInvoice::where('company_id', $company->id)
            ->whereIn('status', ['posted', 'validated'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(60))
            ->get()->sum(fn (SalesInvoice $invoice) => max(0, (float) $invoice->total_ttc - (float) $invoice->amount_paid));
        $payable60 = (float) PurchaseInvoice::where('company_id', $company->id)
            ->whereIn('status', ['posted', 'validated'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(60))
            ->get()->sum(fn (PurchaseInvoice $invoice) => max(0, (float) $invoice->total_ttc - (float) $invoice->amount_paid));
        $receivable90 = (float) SalesInvoice::where('company_id', $company->id)
            ->whereIn('status', ['posted', 'validated'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(90))
            ->get()->sum(fn (SalesInvoice $invoice) => max(0, (float) $invoice->total_ttc - (float) $invoice->amount_paid));
        $payable90 = (float) PurchaseInvoice::where('company_id', $company->id)
            ->whereIn('status', ['posted', 'validated'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(90))
            ->get()->sum(fn (PurchaseInvoice $invoice) => max(0, (float) $invoice->total_ttc - (float) $invoice->amount_paid));

        $opening = (float) DB::table('cash_registers')->where('company_id', $company->id)
            ->whereIn('status', ['open', 'closed'])->latest('period_end')->value('closing_balance') ?: 0;

        $payroll30 = (float) PayRun::where('company_id', $company->id)
            ->whereIn('status', ['calculated', 'approved', 'posted'])
            ->whereDate('payment_date', '<=', $today->copy()->addDays(30))
            ->withSum('payslips', 'net_salary')
            ->get()->sum('payslips_sum_net_salary');
        $payroll60 = (float) PayRun::where('company_id', $company->id)
            ->whereIn('status', ['calculated', 'approved', 'posted'])
            ->whereDate('payment_date', '<=', $today->copy()->addDays(60))
            ->withSum('payslips', 'net_salary')
            ->get()->sum('payslips_sum_net_salary');
        $payroll90 = (float) PayRun::where('company_id', $company->id)
            ->whereIn('status', ['calculated', 'approved', 'posted'])
            ->whereDate('payment_date', '<=', $today->copy()->addDays(90))
            ->withSum('payslips', 'net_salary')
            ->get()->sum('payslips_sum_net_salary');

        $tax30 = (float) TaxDeclaration::where('company_id', $company->id)
            ->whereIn('status', ['draft', 'pending', 'filed'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(30))
            ->sum('tax_amount');
        $tax60 = (float) TaxDeclaration::where('company_id', $company->id)
            ->whereIn('status', ['draft', 'pending', 'filed'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(60))
            ->sum('tax_amount');
        $tax90 = (float) TaxDeclaration::where('company_id', $company->id)
            ->whereIn('status', ['draft', 'pending', 'filed'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(90))
            ->sum('tax_amount');
        $deadlineTax30 = (float) FiscalDeadline::where('company_id', $company->id)
            ->where('status', 'pending')
            ->whereDate('due_date', '<=', $today->copy()->addDays(30))
            ->count();
        $tax30 = $tax30 + $deadlineTax30 * 0;

        $forecast30 = $opening + $receivable30 - $payable30 - $payroll30 - $tax30;
        $forecast60 = $opening + $receivable60 - $payable60 - $payroll60 - $tax60;
        $forecast90 = $opening + $receivable90 - $payable90 - $payroll90 - $tax90;
        return [
            'forecast_30' => round($forecast30, 2),
            'forecast_60' => round($forecast60, 2),
            'forecast_90' => round($forecast90, 2),
            'opening_cash' => round($opening, 2),
            'details' => [
                'receivable_30' => round($receivable30, 2),
                'payable_30' => round($payable30, 2),
                'receivable_60' => round($receivable60, 2),
                'payable_60' => round($payable60, 2),
                'receivable_90' => round($receivable90, 2),
                'payable_90' => round($payable90, 2),
                'payroll_30' => round($payroll30, 2),
                'payroll_60' => round($payroll60, 2),
                'payroll_90' => round($payroll90, 2),
                'tax_30' => round($tax30, 2),
                'tax_60' => round($tax60, 2),
                'tax_90' => round($tax90, 2),
            ],
        ];
    }

    private function postRefundAccounting(Company $company, SalesInvoice $invoice, object $refund, Request $request): JournalEntry
    {
        $existing = JournalEntry::query()
            ->where('company_id', $company->id)
            ->where('source_type', 'erp_credit_refund')
            ->where('source_id', $refund->id)
            ->first();
        if ($existing) {
            return $existing;
        }

        $isCash = $refund->method === 'cash';
        $journal = Journal::firstOrCreate(
            ['company_id' => $company->id, 'code' => $isCash ? 'CAI' : 'BQ'],
            ['name' => $isCash ? 'Caisse' : 'Banque', 'type' => $isCash ? 'cash' : 'bank']
        );
        $chart = ChartAccount::where('company_id', $company->id)->orderByDesc('is_default')->first();
        if (! $chart) {
            $chart = ChartAccount::firstOrCreate(
                ['company_id' => $company->id, 'slug' => 'syscohada'],
                ['name' => 'Plan SYSCOHADA révisé', 'standard' => 'SYSCOHADA', 'version' => '2024', 'is_default' => true, 'is_active' => true]
            );
        }
        $clientNumber = $invoice->client->account_number ?: '411' . str_pad((string) $invoice->client->id, 5, '0', STR_PAD_LEFT);
        $clientAccount = Account::firstOrCreate(
            ['company_id' => $company->id, 'chart_account_id' => $chart->id, 'number' => $clientNumber],
            ['name' => 'Client ' . $invoice->client->name, 'class_number' => 4, 'type' => 'customer', 'is_active' => true]
        );
        $settlementAccount = $isCash
            ? Account::where('company_id', $company->id)
                ->where(fn ($query) => $query->where('is_cash_account', true)->orWhere('number', 'like', '57%'))
                ->orderByDesc('is_cash_account')->first()
            : Account::where('company_id', $company->id)
                ->where(fn ($query) => $query->where('is_bank_account', true)->orWhere('number', 'like', '521%'))
                ->orderByDesc('is_bank_account')->first();
        if (! $settlementAccount) {
            throw new \RuntimeException($isCash
                ? 'Aucun compte de caisse (57) configuré.'
                : 'Aucun compte bancaire (521) configuré.');
        }

        $entry = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => now()->toDateString(),
            'reference' => 'REM-' . $refund->reference,
            'description' => 'Remboursement avoir ' . $refund->reference,
            'status' => 'draft',
            'source_type' => 'erp_credit_refund',
            'source_id' => $refund->id,
        ]);
        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $clientAccount->id,
            'debit' => (float) $refund->amount,
            'credit' => 0,
            'description' => 'Remboursement client ' . $invoice->client->name,
        ]);
        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $settlementAccount->id,
            'debit' => 0,
            'credit' => (float) $refund->amount,
            'description' => 'Remboursement ' . $refund->reference,
        ]);
        $entry->validateAndPost();
        activity()->performedOn($invoice)->causedBy($request->user())
            ->withProperties(['refund_id' => $refund->id, 'journal_entry_id' => $entry->id])
            ->log('Remboursement avoir comptabilisé');
        return $entry;
    }

    private function authorizeModule(Request $request, string $module, string $permission): void
    {
        $company = $this->company($request);
        abort_unless(
            $request->user()->isSuperAdmin()
            || $this->isCompanyAdmin($request, $company)
            || $request->user()->hasModulePermission($module, $permission),
            403
        );
    }

    private function isCompanyAdmin(Request $request, Company $company): bool
    {
        return $request->user()->companies()
            ->where('companies.id', $company->id)
            ->wherePivot('is_active', true)
            ->wherePivot('role', 'admin')
            ->exists();
    }

    private function nextRef(string $prefix, string $table): string
    {
        $year = now()->format('Y');
        $last = DB::table($table)->where('reference', 'like', "$prefix-$year-%")->max('reference');
        $number = $last ? ((int) substr($last, -4)) + 1 : 1;
        return "$prefix-$year-" . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
