<?php

namespace App\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Hr\Models\Department;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\FneCertificationService;
use App\Modules\Treasury\Services\TreasuryForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class OperationsSuiteController extends Controller
{
    public function __construct(
        private readonly TreasuryForecastService $forecast,
        private readonly FneCertificationService $fne,
    ) {}

    public function index(Request $request)
    {
        $company = $this->currentCompany($request);
        $year = (int) ($request->query('year') ?: now()->year);

        $budgets = DB::table('budgets')
            ->join('accounts', 'budgets.account_id', '=', 'accounts.id')
            ->leftJoin('departments', 'budgets.department_id', '=', 'departments.id')
            ->where('budgets.company_id', $company->id)
            ->where('budgets.fiscal_year', $year)
            ->get([
                'budgets.*',
                'accounts.number as account_number',
                'accounts.name as account_name',
                'departments.name as department_name',
            ])
            ->map(function ($budget) use ($company, $year) {
                $actual = (float) DB::table('journal_items')
                    ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.company_id', $company->id)
                    ->where('journal_entries.status', 'posted')
                    ->where('journal_items.account_id', $budget->account_id)
                    ->whereBetween('journal_entries.entry_date', ["{$year}-01-01", "{$year}-12-31"])
                    ->sum(DB::raw('journal_items.debit - journal_items.credit'));

                $annual = (float) $budget->annual_amount;
                $ratio = $annual > 0 ? round(($actual / $annual) * 100, 1) : 0;

                return [
                    'id' => $budget->id,
                    'name' => $budget->name,
                    'account_number' => $budget->account_number,
                    'account_name' => $budget->account_name,
                    'department_name' => $budget->department_name,
                    'annual_amount' => $annual,
                    'actual_amount' => round($actual, 2),
                    'utilization_pct' => $ratio,
                    'warning_threshold_pct' => (int) $budget->warning_threshold_pct,
                    'is_alert' => $ratio >= (int) $budget->warning_threshold_pct,
                    'is_exceeded' => $actual > $annual,
                ];
            });

        $campaigns = DB::table('inventory_campaigns')
            ->leftJoin('warehouses', 'inventory_campaigns.warehouse_id', '=', 'warehouses.id')
            ->where('inventory_campaigns.company_id', $company->id)
            ->orderByDesc('inventory_campaigns.id')
            ->get(['inventory_campaigns.*', 'warehouses.name as warehouse_name'])
            ->map(function ($c) use ($company) {
                $lines = DB::table('inventory_campaign_lines')
                    ->join('stock_items', 'inventory_campaign_lines.stock_item_id', '=', 'stock_items.id')
                    ->where('inventory_campaign_lines.company_id', $company->id)
                    ->where('inventory_campaign_lines.inventory_campaign_id', $c->id)
                    ->get([
                        'inventory_campaign_lines.*',
                        'stock_items.code as item_code',
                        'stock_items.name as item_name',
                        'stock_items.barcode',
                    ]);

                return [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'warehouse_name' => $c->warehouse_name,
                    'status' => $c->status,
                    'lines' => $lines,
                ];
            });

        $invoices = DB::table('sales_invoices')
            ->join('clients', 'sales_invoices.client_id', '=', 'clients.id')
            ->leftJoin('fne_certifications', 'sales_invoices.id', '=', 'fne_certifications.sales_invoice_id')
            ->where('sales_invoices.company_id', $company->id)
            ->orderByDesc('sales_invoices.id')
            ->limit(50)
            ->get([
                'sales_invoices.id',
                'sales_invoices.reference',
                'sales_invoices.invoice_date',
                'sales_invoices.total_ttc',
                'sales_invoices.status',
                'clients.name as client_name',
                'fne_certifications.status as fne_status',
                'fne_certifications.fne_number',
                'fne_certifications.certified_at',
            ]);

        $clients = Client::where('company_id', $company->id)->orderBy('name')->get(['id', 'code', 'name']);

        return Inertia::render('Operations/SuiteHub', [
            'initialTab' => $request->query('tab', 'forecast'),
            'year' => $year,
            'forecast' => $this->forecast->forecast($company),
            'budgets' => $budgets,
            'accounts' => Account::where('company_id', $company->id)->where('class_number', 6)->orderBy('number')->get(['id', 'number', 'name']),
            'departments' => Department::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'campaigns' => $campaigns,
            'warehouses' => Warehouse::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'fneInvoices' => $invoices,
            'fneLiveConfigured' => filled(config('services.fne.url')) && filled(config('services.fne.key')),
            'clients' => $clients,
            'portalLink' => session('portal_link'),
        ]);
    }

    public function createPortalLink(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'entity_type' => ['required', 'in:client,supplier'],
            'entity_id' => ['required', 'integer', 'min:1'],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        if ($data['entity_type'] === 'client') {
            abort_unless(Client::where('company_id', $company->id)->whereKey($data['entity_id'])->exists(), 404);
        }

        $plainToken = Str::random(48);
        DB::table('portal_tokens')->insert([
            'company_id' => $company->id,
            'entity_type' => $data['entity_type'],
            'entity_id' => $data['entity_id'],
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays((int) ($data['days'] ?? 30)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $url = route('portal.show', ['token' => $plainToken]);

        return back()->with('portal_link', $url)->with('success', 'Lien de portail sécurisé généré.');
    }

    /**
     * Consultation publique sécurisée sans compte (portail client / fournisseur).
     */
    public function showPublicPortal(string $token)
    {
        $record = DB::table('portal_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();
        abort_unless($record, 404, 'Lien de portail invalide ou expiré.');

        $company = DB::table('companies')->where('id', $record->company_id)->first(['id', 'name', 'currency']);
        $party = $record->entity_type === 'client'
            ? DB::table('clients')->where('id', $record->entity_id)->first(['id', 'name', 'code', 'email'])
            : DB::table('suppliers')->where('id', $record->entity_id)->first(['id', 'name', 'code', 'email']);

        $invoices = $record->entity_type === 'client'
            ? DB::table('sales_invoices')->where('company_id', $record->company_id)->where('client_id', $record->entity_id)->orderByDesc('invoice_date')->get(['id', 'reference', 'invoice_date', 'due_date', 'total_ttc', 'amount_paid', 'status'])
            : DB::table('purchase_invoices')->where('company_id', $record->company_id)->where('supplier_id', $record->entity_id)->orderByDesc('invoice_date')->get(['id', 'reference', 'invoice_date', 'due_date', 'total_ttc', 'amount_paid', 'status']);

        $orders = $record->entity_type === 'client'
            ? DB::table('sales_orders')->where('company_id', $record->company_id)->where('client_id', $record->entity_id)->orderByDesc('order_date')->get(['id', 'reference', 'order_date', 'total_ttc', 'status', 'signed_at'])
            : collect();

        return Inertia::render('Portal/PublicView', [
            'token' => $token,
            'entityType' => $record->entity_type,
            'company' => $company,
            'party' => $party,
            'invoices' => $invoices,
            'orders' => $orders,
        ]);
    }

    public function signPublicOrder(Request $request, string $token, int $orderId)
    {
        $record = DB::table('portal_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->where('entity_type', 'client')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();
        abort_unless($record, 404);

        $data = $request->validate(['signature_name' => ['required', 'string', 'max:120']]);

        $order = SalesOrder::withoutGlobalScope('company')
            ->where('company_id', $record->company_id)
            ->where('client_id', $record->entity_id)
            ->whereKey($orderId)
            ->firstOrFail();

        $order->update([
            'status' => 'accepted',
            'signature_name' => $data['signature_name'],
            'signed_at' => now(),
        ]);

        return back()->with('success', 'Devis signé et accepté.');
    }

    public function certifyFne(Request $request, SalesInvoice $invoice)
    {
        $company = $this->currentCompany($request);
        $result = $this->fne->certify($company, $invoice);

        $label = $result['status'] === 'certified' ? 'certifiée DGI FNE' : ($result['status'] === 'sandbox' ? 'enregistrée en mode préparation FNE' : 'échouée');

        return back()->with($result['status'] === 'failed' ? 'error' : 'success', "Facture {$invoice->reference} {$label} ({$result['fne_number']}).");
    }

    public function storeBudget(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'fiscal_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'name' => ['required', 'string', 'max:255'],
            'account_id' => ['required', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'annual_amount' => ['required', 'numeric', 'min:1'],
            'warning_threshold_pct' => ['nullable', 'integer', 'min:10', 'max:100'],
        ]);
        abort_unless(Account::where('company_id', $company->id)->whereKey($data['account_id'])->exists(), 404);

        DB::table('budgets')->insert([
            'company_id' => $company->id,
            'fiscal_year' => $data['fiscal_year'],
            'name' => $data['name'],
            'account_id' => $data['account_id'],
            'department_id' => $data['department_id'] ?? null,
            'annual_amount' => $data['annual_amount'],
            'warning_threshold_pct' => $data['warning_threshold_pct'] ?? 85,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Ligne budgétaire créée.');
    }

    public function storeCampaign(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($company, $data): void {
            $campaignId = DB::table('inventory_campaigns')->insertGetId([
                'company_id' => $company->id,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'code' => 'INV-' . now()->format('Ymd-His'),
                'name' => $data['name'],
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $items = StockItem::where('company_id', $company->id)
                ->when($data['warehouse_id'] ?? null, fn ($q, $wid) => $q->where('warehouse_id', $wid))
                ->get();

            foreach ($items as $item) {
                DB::table('inventory_campaign_lines')->insert([
                    'company_id' => $company->id,
                    'inventory_campaign_id' => $campaignId,
                    'stock_item_id' => $item->id,
                    'expected_qty' => $item->quantity_on_hand,
                    'counted_qty' => null,
                    'variance_qty' => 0,
                    'unit_cost' => $item->unit_cost,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Campagne d’inventaire ouverte.');
    }

    public function countCampaignLine(Request $request, int $campaignId)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'barcode_or_code' => ['required', 'string', 'max:120'],
            'counted_qty' => ['required', 'numeric', 'min:0'],
        ]);

        $item = StockItem::where('company_id', $company->id)
            ->where(function ($q) use ($data): void {
                $q->where('barcode', $data['barcode_or_code'])
                    ->orWhere('code', $data['barcode_or_code']);
            })
            ->first();
        abort_unless($item, 404, 'Article introuvable pour ce code/code-barres.');

        $line = DB::table('inventory_campaign_lines')
            ->where('company_id', $company->id)
            ->where('inventory_campaign_id', $campaignId)
            ->where('stock_item_id', $item->id)
            ->first();
        abort_unless($line, 404, 'Article absent de cette campagne.');

        $variance = round((float) $data['counted_qty'] - (float) $line->expected_qty, 3);
        DB::table('inventory_campaign_lines')->where('id', $line->id)->update([
            'counted_qty' => $data['counted_qty'],
            'variance_qty' => $variance,
            'updated_at' => now(),
        ]);

        return back()->with('success', "Comptage enregistré pour {$item->name} (écart : {$variance}).");
    }

    public function validateCampaign(Request $request, int $campaignId)
    {
        $company = $this->currentCompany($request);

        DB::transaction(function () use ($company, $campaignId): void {
            $campaign = DB::table('inventory_campaigns')
                ->where('company_id', $company->id)
                ->where('id', $campaignId)
                ->lockForUpdate()
                ->first();
            abort_unless($campaign && $campaign->status === 'open', 404);

            $lines = DB::table('inventory_campaign_lines')
                ->where('company_id', $company->id)
                ->where('inventory_campaign_id', $campaignId)
                ->whereNotNull('counted_qty')
                ->get();

            foreach ($lines as $line) {
                $variance = round((float) $line->variance_qty, 3);
                if (abs($variance) < 0.001) {
                    continue;
                }
                StockItem::where('company_id', $company->id)
                    ->whereKey($line->stock_item_id)
                    ->update(['quantity_on_hand' => $line->counted_qty]);

                StockMovement::create([
                    'company_id' => $company->id,
                    'stock_item_id' => $line->stock_item_id,
                    'warehouse_id' => $campaign->warehouse_id,
                    'type' => 'adjustment',
                    'quantity' => $variance,
                    'unit_cost' => $line->unit_cost,
                    'reference' => $campaign->code,
                    'note' => "Ajustement inventaire physique ({$campaign->name})",
                    'movement_date' => now()->toDateString(),
                    'source_type' => 'inventory_campaign',
                    'source_id' => $campaign->id,
                ]);
            }

            DB::table('inventory_campaigns')->where('id', $campaignId)->update([
                'status' => 'validated',
                'validated_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Campagne d’inventaire validée et stocks ajustés.');
    }
}
