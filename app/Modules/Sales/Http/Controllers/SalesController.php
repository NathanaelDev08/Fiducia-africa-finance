<?php
namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountingEntry;
use App\Modules\Sales\Models\{Client, SalesOrder, SalesOrderItem, SalesInvoice, SalesInvoiceItem, CustomerPayment};
use App\Modules\Sales\Services\SalesAccountingService;
use App\Support\CustomFieldService;
use App\Support\DocumentWorkflowService;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use App\Support\InvoiceLineAmounts;

class SalesController extends Controller
{
    public function __construct()
    {
        $this->middleware('module:sales');
    }

    protected function company(Request $request): Company
    { return $this->currentCompany($request); }

    private function nextRef(string $prefix, string $table): string
    {
        $year = now()->format('Y');
        $last = \DB::table($table)->where('reference', 'like', "$prefix-$year-%")->max('reference');
        $n = $last ? (int) substr($last, -4) + 1 : 1;
        return "$prefix-$year-" . str_pad($n, 4, '0', STR_PAD_LEFT);
    }

    public function index(Request $request)
    {
        $company = $this->company($request);
        $canViewAccounting = $request->user()->can('viewAny', AccountingEntry::class);
        $canPostAccounting = $request->user()->can('create', AccountingEntry::class);

        $clients = Client::where('company_id', $company->id)->orderBy('name')->get()
            ->map(fn ($c) => ['id'=>$c->id,'code'=>$c->code,'name'=>$c->name,'contact_name'=>$c->contact_name,'email'=>$c->email,'phone'=>$c->phone,'tax_number'=>$c->tax_number,'account_number'=>$c->account_number,'is_active'=>(bool)$c->is_active,'custom_fields'=>$c->custom_fields ?? []]);

        $orders = SalesOrder::where('company_id', $company->id)->with(['client', 'items'])->orderByDesc('order_date')->get()
            ->map(fn ($o) => ['id'=>$o->id,'reference'=>$o->reference,'client'=>['id'=>$o->client->id,'name'=>$o->client->name],'order_date'=>$o->order_date->toDateString(),'validity_date'=>$o->validity_date?->toDateString(),'status'=>$o->status,'total_ttc'=>(float)$o->total_ttc,'items'=>$o->items->map(fn ($item)=>['id'=>$item->id,'description'=>$item->description,'quantity'=>(float)$item->quantity,'converted_quantity'=>(float)($item->converted_quantity ?? 0),'unit_price'=>(float)$item->unit_price,'tax_rate'=>(float)$item->tax_rate])->all()]);

        $invoices = SalesInvoice::where('company_id', $company->id)->with(['client', 'items'])->withCount(['creditNotes as active_credit_notes_count' => fn ($query) => $query->where('status', '!=', 'cancelled')])->orderByDesc('invoice_date')->get()
            ->map(fn ($i) => ['id'=>$i->id,'reference'=>$i->reference,'client'=>['id'=>$i->client->id,'name'=>$i->client->name],'invoice_date'=>$i->invoice_date->toDateString(),'due_date'=>$i->due_date?->toDateString(),'status'=>$i->status,'approval_status'=>$i->approval_status,'credit_note_of_id'=>$i->credit_note_of_id,'has_credit_note'=>$i->active_credit_notes_count > 0,'recurring_interval'=>$i->recurring_interval,'next_invoice_date'=>$i->next_invoice_date?->toDateString(),'sent_at'=>$i->sent_at?->toISOString(),'viewed_at'=>$i->viewed_at?->toISOString(),'total_ttc'=>(float)$i->total_ttc,'amount_paid'=>(float)$i->amount_paid,'remaining'=>(float)$i->total_ttc-(float)$i->amount_paid,'is_posted'=>!is_null($i->accounting_entry_id),'accounting_entry_id'=>$canViewAccounting ? $i->accounting_entry_id : null,'items'=>$i->items->map(fn ($item)=>['id'=>$item->id,'description'=>$item->description,'quantity'=>(float)$item->quantity,'unit_price'=>(float)$item->unit_price,'tax_rate'=>(float)$item->tax_rate])->all()]);

        $payments = CustomerPayment::where('company_id', $company->id)->with(['client','salesInvoice'])->orderByDesc('payment_date')->get()
            ->map(fn ($p) => ['id'=>$p->id,'reference'=>$p->reference,'client'=>['id'=>$p->client->id,'name'=>$p->client->name],'invoice_id'=>$p->sales_invoice_id,'invoice_reference'=>$p->salesInvoice->reference ?? '—','payment_date'=>$p->payment_date->toDateString(),'payment_method'=>$p->payment_method,'amount'=>(float)$p->amount,'is_posted'=>!is_null($p->accounting_entry_id),'accounting_entry_id'=>$canViewAccounting ? $p->accounting_entry_id : null]);

        $revenueAccounts = Account::where('company_id', $company->id)->where('class_number', 7)->where('is_active', true)->orderBy('number')->get(['id','number','name']);
        $stockItems = StockItem::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id','code','name','unit','quantity_on_hand','barcode']);
        $warehouses = Warehouse::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id','code','name']);

        $stats = [
            'clients_count' => $clients->count(),
            'orders_count' => $orders->count(),
            'invoices_count' => $invoices->count(),
            'uncollected_total' => $invoices->sum('remaining'),
        ];

        return Inertia::render('Sales/Index', [
            'clients'=>$clients,'orders'=>$orders,'invoices'=>$invoices,'payments'=>$payments,
            'revenueAccounts'=>$revenueAccounts,'stats'=>$stats,
            'stockItems'=>$stockItems,
            'warehouses'=>$warehouses,
            'customFieldDefinitions'=>app(CustomFieldService::class)->definitions($company->id, 'client'),
            'canViewAccounting' => $canViewAccounting,
            'canPostAccounting' => $canPostAccounting,
            'initialTab'=>$request->query('tab','clients'),
        ]);
    }

    /* CLIENTS */
    public function storeClient(Request $request)
    {
        $company = $this->company($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('clients')->where('company_id', $company->id)],
            'name' => 'required|string|max:255',
            'contact_name' => 'nullable|string',
            'email' => 'nullable|email',
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
            'tax_number' => 'nullable|string',
            'account_number' => 'nullable|string',
        ]);
        $data['custom_fields'] = app(CustomFieldService::class)->validateValues($request, $company->id, 'client');
        Client::create([...$data, 'company_id' => $company->id]);

        return back()->with('success', 'Client créé.');
    }

    public function updateClient(Request $request, Client $client)
    {
        $company = $this->company($request);
        abort_unless($client->company_id === $company->id, 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('clients')->where('company_id', $company->id)->ignore($client->id)],
            'name' => 'required|string|max:255',
            'contact_name' => 'nullable|string',
            'email' => 'nullable|email',
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
            'tax_number' => 'nullable|string',
            'account_number' => 'nullable|string',
        ]);
        if (! $request->exists('custom_fields')) {
            $request->merge(['custom_fields' => $client->custom_fields ?? []]);
        }
        $data['custom_fields'] = app(CustomFieldService::class)->validateValues($request, $company->id, 'client');
        $client->update($data);

        return back()->with('success', 'Client mis à jour.');
    }
    public function destroyClient(Request $request, Client $client){ if($client->company_id!==$this->company($request)->id) abort(403); if($client->invoices()->count()>0) return back()->with('error','Impossible : ce client a des factures.'); $client->delete(); return back()->with('success','Client supprimé.'); }

    /* DEVIS */
    public function storeOrder(Request $request){
        $company=$this->company($request);
        $d=$request->validate(['client_id'=>['required', Rule::exists('clients','id')->where('company_id',$company->id)],'validity_date'=>'nullable|date','items'=>'required|array|min:1','items.*.stock_item_id'=>['nullable', Rule::exists('stock_items','id')->where('company_id',$company->id)],'items.*.description'=>'required|string','items.*.quantity'=>'required|numeric|min:0.01','items.*.unit_price'=>'required|numeric|min:0','items.*.tax_rate'=>'required|numeric|min:0']);
        $order=SalesOrder::create(['company_id'=>$company->id,'client_id'=>$d['client_id'],'reference'=>$this->nextRef('DEV','sales_orders'),'order_date'=>now(),'validity_date'=>$d['validity_date']??null,'status'=>'draft']);
        $this->saveOrderItems($order, $d['items'], $company->currency ?? 'XOF');
        return back()->with('success','Devis '.$order->reference.' créé.');
    }
    public function updateOrderStatus(Request $request, SalesOrder $order){ if($order->company_id!==$this->company($request)->id) abort(403); $d=$request->validate(['status'=>'required|in:draft,sent,accepted,refused,invoiced']); $order->update($d); return back()->with('success','Statut mis à jour.'); }
    public function destroyOrder(Request $request, SalesOrder $order){ if($order->company_id!==$this->company($request)->id) abort(403); if($order->status!=='draft') return back()->with('error','Seuls les brouillons peuvent être supprimés.'); $order->delete(); return back()->with('success','Devis supprimé.'); }
    public function convertOrder(Request $request, SalesOrder $order)
    {
        $company = $this->company($request);
        if ($order->company_id !== $company->id) abort(403);
        if ($order->status === 'invoiced') return back()->with('error', 'Ce devis a déjà été transformé.');
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
        ]);

        return \DB::transaction(function () use ($order, $data, $company): \Illuminate\Http\RedirectResponse {
            $order->load('items');
            $requested = collect($data['items'] ?? []);
            $totalHt = $totalTax = 0.0;
            $selectedItems = collect();
            foreach ($order->items as $item) {
                $remaining = max(0, (float) $item->quantity - (float) ($item->converted_quantity ?? 0));
                if ($remaining <= 0) {
                    continue;
                }
                $quantity = $requested->isEmpty()
                    ? $remaining
                    : (float) (($requested->firstWhere('id', $item->id)['quantity'] ?? 0));
                if ($quantity <= 0) {
                    continue;
                }
                if ($quantity > $remaining + 0.0001) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => "La quantité demandée dépasse le solde restant pour « {$item->description} ».",
                    ]);
                }
                $selectedItems->push((object) [
                    'source' => $item,
                    'quantity' => $quantity,
                ]);
            }
            if ($selectedItems->isEmpty()) {
                return back()->with('error', 'Aucune quantité disponible à convertir.');
            }
            $invoice = SalesInvoice::create([
                'company_id' => $order->company_id,
                'client_id' => $order->client_id,
                'sales_order_id' => $order->id,
                'reference' => $this->nextRef('FAC', 'sales_invoices'),
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'status' => 'draft',
                'approval_status' => 'draft',
                'total_ht' => 0,
                'total_tax' => 0,
                'total_ttc' => 0,
            ]);

            foreach ($selectedItems as $selected) {
                $item = $selected->source;
                $quantity = (float) $selected->quantity;
                $amounts = InvoiceLineAmounts::calculate(
                    $quantity,
                    (float) $item->unit_price,
                    (float) $item->tax_rate,
                    $company->currency ?? 'XOF'
                );
                $ht = $amounts['total_ht'];
                $tax = $amounts['total_tax'];
                $totalHt += $ht;
                $totalTax += $tax;
                SalesInvoiceItem::create([
                    'sales_invoice_id' => $invoice->id,
                    'stock_item_id' => $item->stock_item_id,
                    'description' => $item->description,
                    'quantity' => $quantity,
                    'unit_price' => $item->unit_price,
                    'tax_rate' => $item->tax_rate,
                    ...$amounts,
                ]);
                $item->increment('converted_quantity', $quantity);
            }
            $invoice->update([
                'total_ht' => $totalHt,
                'total_tax' => $totalTax,
                'total_ttc' => $totalHt + $totalTax,
            ]);
            $remaining = $order->items()->get()->contains(fn ($item) =>
                (float) $item->quantity - (float) ($item->converted_quantity ?? 0) > 0.0001
            );
            $order->update(['status' => $remaining ? 'accepted' : 'invoiced']);

            return back()->with('success', 'Devis transformé en facture ' . $invoice->reference . '.');
        });
    }
    private function saveOrderItems(SalesOrder $order, array $items, string $currency): void {
        $order->items()->delete(); $ht=$tax=0;
        foreach($items as $it){
            $amounts = InvoiceLineAmounts::calculate((float)$it['quantity'], (float)$it['unit_price'], (float)$it['tax_rate'], $currency);
            $ht += $amounts['total_ht']; $tax += $amounts['total_tax'];
            SalesOrderItem::create(['sales_order_id'=>$order->id,'stock_item_id'=>$it['stock_item_id']??null,'description'=>$it['description'],'quantity'=>$it['quantity'],'unit_price'=>$it['unit_price'],'tax_rate'=>$it['tax_rate'], ...$amounts]); }
        $order->update(['total_ht'=>$ht,'total_tax'=>$tax,'total_ttc'=>$ht+$tax]);
    }

    /* FACTURES */
    public function storeInvoice(Request $request){
        $company=$this->company($request);
        $d=$request->validate(['client_id'=>['required', Rule::exists('clients','id')->where('company_id',$company->id)],'invoice_date'=>'required|date','due_date'=>'nullable|date','recurring_interval'=>['nullable','in:monthly,quarterly,yearly'],'next_invoice_date'=>'nullable|date','items'=>'required|array|min:1','items.*.description'=>'required|string','items.*.account_id'=>['nullable', Rule::exists('accounts','id')->where('company_id',$company->id)],'items.*.stock_item_id'=>['nullable', Rule::exists('stock_items','id')->where('company_id',$company->id)],'items.*.warehouse_id'=>['nullable', Rule::exists('warehouses','id')->where('company_id',$company->id)],'items.*.quantity'=>'required|numeric|min:0.01','items.*.unit_price'=>'required|numeric|min:0','items.*.tax_rate'=>'required|numeric|min:0']);
        $invoice=SalesInvoice::create(['company_id'=>$company->id,'client_id'=>$d['client_id'],'reference'=>$this->nextRef('FV','sales_invoices'),'invoice_date'=>$d['invoice_date'],'due_date'=>$d['due_date']??null,'status'=>'draft','approval_status'=>'draft','recurring_interval'=>$d['recurring_interval']??null,'next_invoice_date'=>$d['next_invoice_date']??null]);
        $this->saveInvoiceItems($invoice, $d['items'], $company->currency ?? 'XOF');
        return back()->with('success','Facture '.$invoice->reference.' créée.');
    }
    public function postInvoice(Request $request, SalesInvoice $invoice){ if($invoice->company_id!==$this->company($request)->id) abort(403); $this->authorize('create', AccountingEntry::class); try{ app(SalesAccountingService::class)->postInvoice($invoice); return back()->with('success','Facture comptabilisée.'); }catch(\Exception $e){ return back()->with('error',$e->getMessage()); } }
    public function markInvoiceSent(Request $request, SalesInvoice $invoice)
    {
        if ($invoice->company_id !== $this->company($request)->id) abort(403);
        $invoice->update(['sent_at' => now()]);
        return back()->with('success', 'Facture marquée comme envoyée.');
    }
    public function markInvoiceViewed(Request $request, SalesInvoice $invoice)
    {
        if ($invoice->company_id !== $this->company($request)->id) abort(403);
        $invoice->update(['viewed_at' => $invoice->viewed_at ?? now()]);
        return response()->json(['viewed_at' => $invoice->viewed_at?->toISOString()]);
    }
    public function createCreditNote(Request $request, SalesInvoice $invoice)
    {
        if ($invoice->company_id !== $this->company($request)->id) abort(403);
        if ($invoice->credit_note_of_id) return back()->with('error', 'Cet avoir est déjà lié à une facture.');
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
        ]);

        $currency = $this->company($request)->currency ?? 'XOF';
        return \DB::transaction(function () use ($invoice, $data, $currency): \Illuminate\Http\RedirectResponse {
            $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status === 'cancelled' || ! $invoice->accounting_entry_id) {
                return back()->with('error', 'Un avoir ne peut être créé que pour une facture comptabilisée et non annulée.');
            }
            if ($invoice->payments()->exists() || (float) $invoice->amount_paid > 0) {
                return back()->with('error', 'Cette facture a déjà reçu un paiement. Traitez d’abord le remboursement du règlement.');
            }
            $requested = collect($data['items'] ?? []);
            if ($requested->isEmpty() && $invoice->creditNotes()->where('status', '!=', 'cancelled')->exists()) {
                return back()->with('error', 'Un avoir intégral existe déjà pour cette facture.');
            }

            $invoice->load('items');
            $requested = collect($data['items'] ?? []);
            $totalHt = $totalTax = 0.0;
            $credit = SalesInvoice::create([
                'company_id' => $invoice->company_id,
                'client_id' => $invoice->client_id,
                'credit_note_of_id' => $invoice->id,
                'reference' => $this->nextRef('AVOIR', 'sales_invoices'),
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->toDateString(),
                'status' => 'draft',
                'approval_status' => 'draft',
                'total_ht' => 0,
                'total_tax' => 0,
                'total_ttc' => 0,
            ]);
            foreach ($invoice->items as $item) {
                $quantity = $requested->isEmpty()
                    ? (float) $item->quantity
                    : (float) (($requested->firstWhere('id', $item->id)['quantity'] ?? 0));
                if ($quantity <= 0) {
                    continue;
                }
                $alreadyCredited = $invoice->creditNotes()
                    ->where('status', '!=', 'cancelled')
                    ->with('items')
                    ->get()
                    ->flatMap(fn ($credit) => $credit->items)
                    ->when($item->stock_item_id, fn ($collection) => $collection->where('stock_item_id', $item->stock_item_id))
                    ->filter(fn ($creditItem) => $item->stock_item_id ? true : $creditItem->description === $item->description)
                    ->sum(fn ($creditItem) => (float) $creditItem->quantity);
                if ($alreadyCredited + $quantity > (float) $item->quantity + 0.0001) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => "La quantité demandée dépasse la ligne de facture « {$item->description} ».",
                    ]);
                }
                $amounts = InvoiceLineAmounts::calculate(
                    $quantity,
                    (float) $item->unit_price,
                    (float) $item->tax_rate,
                    $currency
                );
                $ht = $amounts['total_ht'];
                $tax = $amounts['total_tax'];
                $totalHt += $ht;
                $totalTax += $tax;
                SalesInvoiceItem::create([
                    'sales_invoice_id' => $credit->id,
                    'account_id' => $item->account_id,
                    'stock_item_id' => $item->stock_item_id,
                    'warehouse_id' => $item->warehouse_id,
                    'description' => $item->description,
                    'quantity' => $quantity,
                    'unit_price' => $item->unit_price,
                    'tax_rate' => $item->tax_rate,
                    ...$amounts,
                ]);
            }
            $credit->update([
                'total_ht' => $totalHt,
                'total_tax' => $totalTax,
                'total_ttc' => $totalHt + $totalTax,
            ]);
            return back()->with('success', 'Avoir ' . $credit->reference . ' créé.');
        });
    }
    public function destroyInvoice(Request $request, SalesInvoice $invoice){ if($invoice->company_id!==$this->company($request)->id) abort(403); if($invoice->accounting_entry_id) return back()->with('error','Facture déjà comptabilisée.'); if($invoice->status!=='draft') return back()->with('error','Seuls les brouillons peuvent être supprimés.'); $invoice->delete(); return back()->with('success','Facture supprimée.'); }
    public function submitInvoice(Request $request, SalesInvoice $invoice)
    {
        if ($invoice->company_id !== $this->company($request)->id) abort(403);
        try {
            app(DocumentWorkflowService::class)->transition($invoice, 'submit', $request->user(), 'sales_invoice');
            return back()->with('success', 'Facture soumise pour validation.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    public function approveInvoice(Request $request, SalesInvoice $invoice)
    {
        if ($invoice->company_id !== $this->company($request)->id) abort(403);
        try {
            app(DocumentWorkflowService::class)->transition($invoice, 'approve', $request->user(), 'sales_invoice');
            return back()->with('success', 'Facture approuvée.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    public function rejectInvoice(Request $request, SalesInvoice $invoice)
    {
        if ($invoice->company_id !== $this->company($request)->id) abort(403);
        $reason = $request->input('reason');
        try {
            app(DocumentWorkflowService::class)->transition($invoice, 'reject', $request->user(), 'sales_invoice', is_string($reason) ? $reason : null);
            return back()->with('success', 'Facture rejetée.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    public function cancelInvoice(Request $request, SalesInvoice $invoice)
    {
        if ($invoice->company_id !== $this->company($request)->id) abort(403);
        $reason = $request->input('reason');
        try {
            app(DocumentWorkflowService::class)->transition($invoice, 'cancel', $request->user(), 'sales_invoice', is_string($reason) ? $reason : null);
            return back()->with('success', 'Facture annulée.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    private function saveInvoiceItems(SalesInvoice $invoice, array $items, string $currency): void {
        $invoice->items()->delete(); $ht=$tax=0;
        foreach($items as $it){
            $amounts = InvoiceLineAmounts::calculate((float)$it['quantity'], (float)$it['unit_price'], (float)$it['tax_rate'], $currency);
            $ht += $amounts['total_ht']; $tax += $amounts['total_tax'];
            SalesInvoiceItem::create(['sales_invoice_id'=>$invoice->id,'account_id'=>$it['account_id']??null,'stock_item_id'=>$it['stock_item_id']??null,'warehouse_id'=>$it['warehouse_id']??null,'description'=>$it['description'],'quantity'=>$it['quantity'],'unit_price'=>$it['unit_price'],'tax_rate'=>$it['tax_rate'], ...$amounts]); }
        $invoice->update(['total_ht'=>$ht,'total_tax'=>$tax,'total_ttc'=>$ht+$tax]);
    }

    /* ENCAISSEMENTS */
    public function storePayment(Request $request){
        $company=$this->company($request);
        $d=$request->validate(['client_id'=>['required', Rule::exists('clients','id')->where('company_id',$company->id)],'sales_invoice_id'=>['nullable', Rule::exists('sales_invoices','id')->where('company_id',$company->id)],'payment_date'=>'required|date','payment_method'=>'required|in:bank,cash,check,mobile','amount'=>'required|numeric|min:0.01','notes'=>'nullable|string']);
        if($d['sales_invoice_id']){
            $inv = SalesInvoice::where('company_id', $company->id)->findOrFail($d['sales_invoice_id']);
            if((int)$inv->client_id !== (int)$d['client_id']) return back()->withErrors(['sales_invoice_id' => 'La facture sélectionnée ne correspond pas au client.'])->withInput();
            if((float)$d['amount']>$inv->remainingAmount()) return back()->with('error','Montant supérieur au reste à payer.');
        }
        CustomerPayment::create(['company_id'=>$company->id,'client_id'=>$d['client_id'],'sales_invoice_id'=>$d['sales_invoice_id']??null,'reference'=>$this->nextRef('ENC','customer_payments'),'payment_date'=>$d['payment_date'],'payment_method'=>$d['payment_method'],'amount'=>$d['amount'],'notes'=>$d['notes']??null]);
        return back()->with('success','Encaissement enregistré.');
    }
    public function postPayment(Request $request, CustomerPayment $payment){ if($payment->company_id!==$this->company($request)->id) abort(403); $this->authorize('create', AccountingEntry::class); try{ app(SalesAccountingService::class)->postPayment($payment); return back()->with('success','Encaissement comptabilisé.'); }catch(\Exception $e){ return back()->with('error',$e->getMessage()); } }
    public function destroyPayment(Request $request, CustomerPayment $payment){ if($payment->company_id!==$this->company($request)->id) abort(403); if($payment->accounting_entry_id) return back()->with('error','Encaissement déjà comptabilisé.'); $payment->delete(); return back()->with('success','Encaissement supprimé.'); }
}
