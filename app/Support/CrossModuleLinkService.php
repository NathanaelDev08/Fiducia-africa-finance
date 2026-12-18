<?php

namespace App\Support;

use App\Models\Company;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Assets\Models\AssetDepreciation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayrollPayment;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Treasury\Models\BankStatement;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Models\CashTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CrossModuleLinkService
{
    public function graph(Company $company, string $entityType, int $recordId): array
    {
        $nodes = [];
        $links = [];
        $this->addRoot($nodes, $entityType, $recordId);

        match ($entityType) {
            'sales_invoice' => $this->salesInvoice($company, $recordId, $nodes, $links),
            'purchase_invoice' => $this->purchaseInvoice($company, $recordId, $nodes, $links),
            'customer_payment' => $this->customerPayment($company, $recordId, $nodes, $links),
            'supplier_payment' => $this->supplierPayment($company, $recordId, $nodes, $links),
            'pay_run' => $this->payRun($company, $recordId, $nodes, $links),
            'payroll_payment' => $this->payrollPayment($company, $recordId, $nodes, $links),
            'asset_depreciation' => $this->assetDepreciation($company, $recordId, $nodes, $links),
            'cash_register' => $this->cashRegister($company, $recordId, $nodes, $links),
            'bank_statement' => $this->bankStatement($company, $recordId, $nodes, $links),
            'tax_declaration' => $this->taxDeclaration($company, $recordId, $nodes, $links),
            'sales_order' => $this->salesOrder($company, $recordId, $nodes, $links),
            'purchase_order' => $this->purchaseOrder($company, $recordId, $nodes, $links),
            default => null,
        };

        return [
            'root' => ['type' => $entityType, 'id' => $recordId],
            'nodes' => array_values($nodes),
            'links' => array_values($links),
        ];
    }

    private function addRoot(array &$nodes, string $type, int $id): void
    {
        $nodes[$type . ':' . $id] = [
            'key' => $type . ':' . $id,
            'type' => $type,
            'id' => $id,
            'label' => $this->entityLabel($type),
        ];
    }

    private function addNode(array &$nodes, array &$links, string $type, int $id, string $label, string $href, ?string $status = null): void
    {
        $key = $type . ':' . $id;
        $nodes[$key] = compact('key', 'type', 'id', 'label', 'href', 'status');
    }

    private function link(array &$links, string $fromType, int $fromId, string $toType, int $toId, string $relation): void
    {
        $links[] = [
            'source' => $fromType . ':' . $fromId,
            'target' => $toType . ':' . $toId,
            'label' => $relation,
        ];
    }

    private function accountingEntry(Company $company, string $sourceType, int $sourceId, array &$nodes, array &$links, string $rootType): void
    {
        $entries = JournalEntry::query()
            ->where('company_id', $company->id)
            ->where(function ($query) use ($sourceType, $sourceId): void {
                $query->where(function ($query) use ($sourceType, $sourceId): void {
                    $query->where('source_type', $sourceType)->where('source_id', $sourceId);
                })->orWhere(function ($query) use ($sourceType, $sourceId): void {
                    $query->where('source_type', JournalEntry::class)->where('source_id', $sourceId);
                });
            })
            ->get();
        foreach ($entries as $entry) {
            $this->addNode($nodes, $links, 'journal_entry', $entry->id, 'Écriture ' . $entry->reference, route('accounting.index', ['tab' => 'entries', 'entry_id' => $entry->id]), $entry->status);
            $this->link($links, $rootType, $sourceId, 'journal_entry', $entry->id, 'génère');
        }
    }

    private function salesInvoice(Company $company, int $id, array &$nodes, array &$links): void
    {
        $invoice = SalesInvoice::with(['client', 'salesOrder', 'items'])->where('company_id', $company->id)->find($id);
        if (! $invoice) {
            return;
        }
        $nodes['sales_invoice:' . $id]['label'] = 'Facture ' . $invoice->reference;
        $nodes['sales_invoice:' . $id]['href'] = route('documents.invoice.view', $id);
        $nodes['sales_invoice:' . $id]['status'] = $invoice->status;
        $this->addNode($nodes, $links, 'client', $invoice->client_id, 'Client ' . $invoice->client->name, route('sales.index', ['tab' => 'clients']));
        $this->link($links, 'sales_invoice', $id, 'client', $invoice->client_id, 'facturée à');
        if ($invoice->sales_order_id) {
            $this->addNode($nodes, $links, 'sales_order', $invoice->sales_order_id, 'Devis lié', route('sales.index', ['tab' => 'orders']));
            $this->link($links, 'sales_order', $invoice->sales_order_id, 'sales_invoice', $id, 'converti en');
        }
        foreach ($invoice->creditNotes as $credit) {
            $this->addNode($nodes, $links, 'sales_invoice', $credit->id, 'Avoir ' . $credit->reference, route('documents.invoice.view', $credit->id), $credit->status);
            $this->link($links, 'sales_invoice', $id, 'sales_invoice', $credit->id, 'avoir');
        }
        foreach (CustomerPayment::where('company_id', $company->id)->where('sales_invoice_id', $id)->get() as $payment) {
            $this->addNode($nodes, $links, 'customer_payment', $payment->id, 'Encaissement ' . $payment->reference, route('sales.index', ['tab' => 'payments']), $payment->accounting_entry_id ? 'comptabilisé' : 'brouillon');
            $this->link($links, 'customer_payment', $payment->id, 'sales_invoice', $id, 'règle');
        }
        foreach (StockMovement::where('company_id', $company->id)->where('source_type', SalesInvoice::class)->where('source_id', $id)->get() as $movement) {
            $this->addNode($nodes, $links, 'stock_movement', $movement->id, 'Stock ' . $movement->reference . ' (' . (float) $movement->quantity . ')', route('inventory.index'), $movement->type);
            $this->link($links, 'sales_invoice', $id, 'stock_movement', $movement->id, 'déclenche');
        }
        $this->accountingEntry($company, SalesInvoice::class, $id, $nodes, $links, 'sales_invoice');
    }

    private function purchaseInvoice(Company $company, int $id, array &$nodes, array &$links): void
    {
        $invoice = PurchaseInvoice::with(['supplier'])->where('company_id', $company->id)->find($id);
        if (! $invoice) {
            return;
        }
        $nodes['purchase_invoice:' . $id]['label'] = 'Facture achat ' . $invoice->reference;
        $nodes['purchase_invoice:' . $id]['href'] = route('documents.purchase.view', $id);
        $nodes['purchase_invoice:' . $id]['status'] = $invoice->status;
        $this->addNode($nodes, $links, 'supplier', $invoice->supplier_id, 'Fournisseur ' . $invoice->supplier->name, route('purchasing.index', ['tab' => 'suppliers']));
        $this->link($links, 'purchase_invoice', $id, 'supplier', $invoice->supplier_id, 'émise par');
        foreach (SupplierPayment::where('company_id', $company->id)->where('purchase_invoice_id', $id)->get() as $payment) {
            $this->addNode($nodes, $links, 'supplier_payment', $payment->id, 'Paiement ' . $payment->reference, route('purchasing.index', ['tab' => 'payments']), $payment->accounting_entry_id ? 'comptabilisé' : 'brouillon');
            $this->link($links, 'supplier_payment', $payment->id, 'purchase_invoice', $id, 'règle');
        }
        foreach (StockMovement::where('company_id', $company->id)->where('source_type', PurchaseInvoice::class)->where('source_id', $id)->get() as $movement) {
            $this->addNode($nodes, $links, 'stock_movement', $movement->id, 'Stock ' . $movement->reference . ' (' . (float) $movement->quantity . ')', route('inventory.index'), $movement->type);
            $this->link($links, 'purchase_invoice', $id, 'stock_movement', $movement->id, 'déclenche');
        }
        $this->accountingEntry($company, PurchaseInvoice::class, $id, $nodes, $links, 'purchase_invoice');
    }

    private function customerPayment(Company $company, int $id, array &$nodes, array &$links): void
    {
        $payment = CustomerPayment::where('company_id', $company->id)->find($id);
        if (! $payment) {
            return;
        }
        $nodes['customer_payment:' . $id]['label'] = 'Encaissement ' . $payment->reference;
        $nodes['customer_payment:' . $id]['href'] = route('sales.index', ['tab' => 'payments']);
        if ($payment->sales_invoice_id) {
            $this->link($links, 'customer_payment', $id, 'sales_invoice', $payment->sales_invoice_id, 'règle');
            $this->addNode($nodes, $links, 'sales_invoice', $payment->sales_invoice_id, 'Facture liée', route('sales.index', ['tab' => 'invoices']));
        }
        $this->accountingEntry($company, CustomerPayment::class, $id, $nodes, $links, 'customer_payment');
        $this->cashLink($company, CustomerPayment::class, $id, $nodes, $links, 'customer_payment');
    }

    private function supplierPayment(Company $company, int $id, array &$nodes, array &$links): void
    {
        $payment = SupplierPayment::where('company_id', $company->id)->find($id);
        if (! $payment) {
            return;
        }
        $nodes['supplier_payment:' . $id]['label'] = 'Paiement fournisseur ' . $payment->reference;
        $nodes['supplier_payment:' . $id]['href'] = route('purchasing.index', ['tab' => 'payments']);
        if ($payment->purchase_invoice_id) {
            $this->addNode($nodes, $links, 'purchase_invoice', $payment->purchase_invoice_id, 'Facture liée', route('purchasing.index', ['tab' => 'invoices']));
            $this->link($links, 'supplier_payment', $id, 'purchase_invoice', $payment->purchase_invoice_id, 'règle');
        }
        $this->accountingEntry($company, SupplierPayment::class, $id, $nodes, $links, 'supplier_payment');
        $this->cashLink($company, SupplierPayment::class, $id, $nodes, $links, 'supplier_payment');
    }

    private function payRun(Company $company, int $id, array &$nodes, array &$links): void
    {
        $payRun = PayRun::where('company_id', $company->id)->find($id);
        if (! $payRun) {
            return;
        }
        $nodes['pay_run:' . $id]['label'] = 'Paie ' . $payRun->reference;
        $nodes['pay_run:' . $id]['href'] = route('payroll.show', $id);
        $nodes['pay_run:' . $id]['status'] = $payRun->status;
        foreach (PayrollPayment::where('company_id', $company->id)->where('pay_run_id', $id)->get() as $payment) {
            $this->addNode($nodes, $links, 'payroll_payment', $payment->id, 'Règlement paie ' . $payment->payment_reference, route('payroll.show', $id), $payment->journal_entry_id ? 'comptabilisé' : 'brouillon');
            $this->link($links, 'pay_run', $id, 'payroll_payment', $payment->id, 'paie');
        }
        $this->accountingEntry($company, PayRun::class, $id, $nodes, $links, 'pay_run');
    }

    private function payrollPayment(Company $company, int $id, array &$nodes, array &$links): void
    {
        $payment = PayrollPayment::where('company_id', $company->id)->find($id);
        if (! $payment) {
            return;
        }
        $nodes['payroll_payment:' . $id]['label'] = 'Règlement paie ' . $payment->payment_reference;
        $nodes['payroll_payment:' . $id]['href'] = route('payroll.show', $payment->pay_run_id);
        $this->addNode($nodes, $links, 'pay_run', $payment->pay_run_id, 'Période de paie', route('payroll.show', $payment->pay_run_id));
        $this->link($links, 'payroll_payment', $id, 'pay_run', $payment->pay_run_id, 'relève');
        $this->accountingEntry($company, PayrollPayment::class, $id, $nodes, $links, 'payroll_payment');
    }

    private function assetDepreciation(Company $company, int $id, array &$nodes, array &$links): void
    {
        $depreciation = AssetDepreciation::where('company_id', $company->id)->find($id);
        if (! $depreciation) {
            return;
        }
        $nodes['asset_depreciation:' . $id]['label'] = 'Dotation immobilisation';
        $nodes['asset_depreciation:' . $id]['href'] = route('assets.index');
        $this->accountingEntry($company, AssetDepreciation::class, $id, $nodes, $links, 'asset_depreciation');
    }

    private function cashRegister(Company $company, int $id, array &$nodes, array &$links): void
    {
        $register = CashRegister::where('company_id', $company->id)->find($id);
        if (! $register) {
            return;
        }
        $nodes['cash_register:' . $id]['label'] = 'Caisse du ' . $register->period_start->toDateString();
        $nodes['cash_register:' . $id]['href'] = route('cash.index');
        foreach (CashTransaction::where('cash_register_id', $id)->get() as $transaction) {
            $this->addNode($nodes, $links, 'cash_transaction', $transaction->id, $transaction->reference ?: 'Transaction caisse', route('cash.index'), $transaction->status);
            $this->link($links, 'cash_register', $id, 'cash_transaction', $transaction->id, 'contient');
        }
    }

    private function bankStatement(Company $company, int $id, array &$nodes, array &$links): void
    {
        $statement = BankStatement::where('company_id', $company->id)->find($id);
        if (! $statement) {
            return;
        }
        $nodes['bank_statement:' . $id]['label'] = 'Relevé bancaire';
        $nodes['bank_statement:' . $id]['href'] = route('treasury.index', ['tab' => 'statements']);
        foreach ($statement->lines()->whereNotNull('matched_journal_item_id')->get() as $line) {
            $journalItem = DB::table('journal_items')->where('id', $line->matched_journal_item_id)->first();
            if (! $journalItem) {
                continue;
            }
            $this->addNode($nodes, $links, 'journal_item', $journalItem->id, 'Ligne rapprochée', route('accounting.index', ['tab' => 'entries', 'entry_id' => $journalItem->journal_entry_id]));
            $this->link($links, 'bank_statement', $id, 'journal_item', $journalItem->id, 'rapproche');
        }
    }

    private function cashLink(Company $company, string $sourceType, int $sourceId, array &$nodes, array &$links, string $rootType): void
    {
        foreach (CashTransaction::where('source_type', $sourceType)->where('source_id', $sourceId)->get() as $transaction) {
            $this->addNode($nodes, $links, 'cash_transaction', $transaction->id, 'Transaction caisse ' . $transaction->reference, route('cash.index'), $transaction->status);
            $this->link($links, $rootType, $sourceId, 'cash_transaction', $transaction->id, 'entraîne');
        }
    }

    private function purchaseOrder(Company $company, int $id, array &$nodes, array &$links): void
    {
        $table = Schema::hasTable('purchase_orders') ? 'purchase_orders' : 'purchasing_orders';
        if (! Schema::hasTable($table)) {
            return;
        }
        $order = DB::table($table)->where('company_id', $company->id)->where('id', $id)->first();
        if (! $order) {
            return;
        }
        $nodes['purchase_order:' . $id]['label'] = 'Bon de commande ' . ($order->reference ?? '#' . $id);
        $nodes['purchase_order:' . $id]['href'] = route('documents.purchase_order.view', $id);
        $nodes['purchase_order:' . $id]['status'] = $order->status ?? null;
        if (! empty($order->supplier_id)) {
            $supplier = DB::table('suppliers')->where('id', $order->supplier_id)->first(['name']);
            $this->addNode($nodes, $links, 'supplier', $order->supplier_id, 'Fournisseur ' . ($supplier->name ?? '#' . $order->supplier_id), route('purchasing.index', ['tab' => 'suppliers']));
            $this->link($links, 'purchase_order', $id, 'supplier', $order->supplier_id, 'adressé à');
        }
    }

    private function salesOrder(Company $company, int $id, array &$nodes, array &$links): void
    {
        $order = \App\Modules\Sales\Models\SalesOrder::with('client')
            ->where('company_id', $company->id)
            ->find($id);
        if (! $order) {
            return;
        }
        $nodes['sales_order:' . $id]['label'] = 'Devis ' . $order->reference;
        $nodes['sales_order:' . $id]['href'] = route('documents.order.view', $id);
        $nodes['sales_order:' . $id]['status'] = $order->status;
        $this->addNode($nodes, $links, 'client', $order->client_id, 'Client ' . $order->client->name, route('sales.index', ['tab' => 'clients']));
        $this->link($links, 'sales_order', $id, 'client', $order->client_id, 'proposé à');
        foreach (SalesInvoice::where('company_id', $company->id)->where('sales_order_id', $id)->get() as $invoice) {
            $this->addNode($nodes, $links, 'sales_invoice', $invoice->id, 'Facture ' . $invoice->reference, route('documents.invoice.view', $invoice->id), $invoice->status);
            $this->link($links, 'sales_order', $id, 'sales_invoice', $invoice->id, 'converti en');
        }
    }

    private function taxDeclaration(Company $company, int $id, array &$nodes, array &$links): void
    {
        $nodes['tax_declaration:' . $id]['label'] = 'Déclaration fiscale #' . $id;
        $nodes['tax_declaration:' . $id]['href'] = route('tax.index');
        $entry = JournalEntry::query()->where('company_id', $company->id)
            ->where('source_type', 'tax_declaration')
            ->where('source_id', $id)
            ->first();
        if ($entry) {
            $this->addNode($nodes, $links, 'journal_entry', $entry->id, 'Écriture fiscale ' . $entry->reference, route('accounting.index', ['tab' => 'entries', 'entry_id' => $entry->id]), $entry->status);
            $this->link($links, 'tax_declaration', $id, 'journal_entry', $entry->id, 'génère');
        }
    }

    private function entityLabel(string $type): string
    {
        return match ($type) {
            'sales_invoice' => 'Facture vente',
            'purchase_invoice' => 'Facture achat',
            'customer_payment' => 'Encaissement',
            'supplier_payment' => 'Paiement fournisseur',
            'pay_run' => 'Paie',
            'payroll_payment' => 'Règlement paie',
            'asset_depreciation' => 'Dotation immobilisation',
            'cash_register' => 'Session de caisse',
            'bank_statement' => 'Relevé bancaire',
            'tax_declaration' => 'Déclaration fiscale',
            'sales_order' => 'Devis',
            'purchase_order' => 'Bon de commande',
            default => $type,
        };
    }
}
