<?php

namespace App\Support;

use App\Models\Company;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Models\CashTransaction;
use RuntimeException;

class ModuleIntegrationService
{
    public function receivePurchaseInvoice(PurchaseInvoice $invoice): void
    {
        $invoice->load('items');
        $quantitiesByStockItem = [];

        foreach ($invoice->items as $item) {
            $stockItem = $this->findStockItem($invoice->company, $item->description, $item->stock_item_id);
            if (! $stockItem) {
                continue;
            }

            $quantitiesByStockItem[$stockItem->id]['item'] = $stockItem;
            $quantitiesByStockItem[$stockItem->id]['quantity'] =
                ($quantitiesByStockItem[$stockItem->id]['quantity'] ?? 0) + (float) $item->quantity;
            $quantitiesByStockItem[$stockItem->id]['unit_cost'] = (float) $item->unit_price;
        }

        foreach ($quantitiesByStockItem as $stockItemId => $entry) {
            $stockItem = $entry['item'];
            $sourceType = PurchaseInvoice::class;
            $existing = StockMovement::query()
                ->where('company_id', $invoice->company_id)
                ->where('stock_item_id', $stockItemId)
                ->where('source_type', $sourceType)
                ->where('source_id', $invoice->id)
                ->exists();
            if ($existing) {
                continue;
            }

            $quantity = (float) $entry['quantity'];
            $previousQuantity = (float) $stockItem->quantity_on_hand;
            $previousCost = (float) $stockItem->unit_cost;
            $incomingCost = (float) $entry['unit_cost'];
            $newQuantity = $previousQuantity + $quantity;
            $weightedCost = $newQuantity > 0
                ? (($previousQuantity * $previousCost) + ($quantity * $incomingCost)) / $newQuantity
                : $incomingCost;
            $stockItem->increment('quantity_on_hand', $quantity);
            $stockItem->update(['unit_cost' => round($weightedCost, 2)]);

            StockMovement::create([
                'company_id' => $invoice->company_id,
                'stock_item_id' => $stockItem->id,
                'type' => 'in',
                'quantity' => $quantity,
                'unit_cost' => (float) $entry['unit_cost'],
                'reference' => $invoice->reference,
                'note' => 'Entrée automatique depuis Achats',
                'movement_date' => $invoice->invoice_date,
                'source_type' => $sourceType,
                'source_id' => $invoice->id,
            ]);
        }
    }

    public function issueSalesInvoice(SalesInvoice $invoice): void
    {
        $invoice->load('items');
        $quantitiesByStockItem = [];

        foreach ($invoice->items as $item) {
            $stockItem = $this->findStockItem($invoice->company, $item->description, $item->stock_item_id);
            if (! $stockItem) {
                continue;
            }

            $quantitiesByStockItem[$stockItem->id]['item'] = $stockItem;
            $quantitiesByStockItem[$stockItem->id]['quantity'] =
                ($quantitiesByStockItem[$stockItem->id]['quantity'] ?? 0) + (float) $item->quantity;
        }

        foreach ($quantitiesByStockItem as $stockItemId => $entry) {
            $stockItem = $entry['item'];
            $sourceType = SalesInvoice::class;
            $existing = StockMovement::query()
                ->where('company_id', $invoice->company_id)
                ->where('stock_item_id', $stockItemId)
                ->where('source_type', $sourceType)
                ->where('source_id', $invoice->id)
                ->exists();
            if ($existing) {
                continue;
            }

            $quantity = (float) $entry['quantity'];
            $available = (float) $stockItem->fresh()->quantity_on_hand;
            if ($quantity > $available) {
                throw new RuntimeException(
                    "Stock insuffisant pour « {$stockItem->name} » : {$available} {$stockItem->unit} disponible(s)."
                );
            }

            $stockItem->decrement('quantity_on_hand', $quantity);

            StockMovement::create([
                'company_id' => $invoice->company_id,
                'stock_item_id' => $stockItem->id,
                'type' => 'out',
                'quantity' => $quantity,
                'unit_cost' => (float) $stockItem->unit_cost,
                'reference' => $invoice->reference,
                'note' => 'Sortie automatique depuis Ventes',
                'movement_date' => $invoice->invoice_date,
                'source_type' => $sourceType,
                'source_id' => $invoice->id,
            ]);
        }
    }

    public function recordCustomerCashPayment(CustomerPayment $payment): void
    {
        $this->recordCashPayment(
            $payment->company,
            $payment->payment_date->toDateString(),
            $payment->reference,
            'Encaissement client',
            $payment->amount,
            CustomerPayment::class,
            $payment->id,
            $payment->payment_method
        );
    }

    public function recordSupplierCashPayment(SupplierPayment $payment): void
    {
        $this->recordCashPayment(
            $payment->company,
            $payment->payment_date->toDateString(),
            $payment->reference,
            'Paiement fournisseur',
            $payment->amount,
            SupplierPayment::class,
            $payment->id,
            $payment->payment_method
        );
    }

    public function reverseSalesInvoice(SalesInvoice $invoice): void
    {
        $movements = StockMovement::query()
            ->where('company_id', $invoice->company_id)
            ->where('source_type', SalesInvoice::class)
            ->where('source_id', $invoice->id)
            ->get();

        foreach ($movements as $movement) {
            $stockItem = StockItem::query()->find($movement->stock_item_id);
            if (! $stockItem) {
                continue;
            }

            $creditSourceType = SalesInvoice::class . ':credit';
            $alreadyReversed = StockMovement::query()
                ->where('stock_item_id', $stockItem->id)
                ->where('source_type', $creditSourceType)
                ->where('source_id', $invoice->id)
                ->exists();
            if ($alreadyReversed) {
                continue;
            }

            $stockItem->increment('quantity_on_hand', (float) $movement->quantity);
            StockMovement::create([
                'company_id' => $invoice->company_id,
                'stock_item_id' => $stockItem->id,
                'type' => 'in',
                'quantity' => (float) $movement->quantity,
                'unit_cost' => (float) $movement->unit_cost,
                'reference' => $invoice->reference,
                'note' => 'Réintégration automatique lors de l’annulation de vente',
                'movement_date' => now()->toDateString(),
                'source_type' => $creditSourceType,
                'source_id' => $invoice->id,
            ]);
        }
    }

    public function reversePurchaseInvoice(PurchaseInvoice $invoice): void
    {
        $movements = StockMovement::query()
            ->where('company_id', $invoice->company_id)
            ->where('source_type', PurchaseInvoice::class)
            ->where('source_id', $invoice->id)
            ->get();

        foreach ($movements as $movement) {
            $stockItem = StockItem::query()->find($movement->stock_item_id);
            if (! $stockItem) {
                continue;
            }

            $creditSourceType = PurchaseInvoice::class . ':credit';
            $alreadyReversed = StockMovement::query()
                ->where('stock_item_id', $stockItem->id)
                ->where('source_type', $creditSourceType)
                ->where('source_id', $invoice->id)
                ->exists();
            if ($alreadyReversed) {
                continue;
            }

            $available = (float) $stockItem->quantity_on_hand;
            $quantity = (float) $movement->quantity;
            if ($quantity > $available) {
                throw new RuntimeException(
                    "Annulation bloquée : stock insuffisant pour retirer « {$stockItem->name} »."
                );
            }

            $stockItem->decrement('quantity_on_hand', $quantity);
            StockMovement::create([
                'company_id' => $invoice->company_id,
                'stock_item_id' => $stockItem->id,
                'type' => 'out',
                'quantity' => $quantity,
                'unit_cost' => (float) $movement->unit_cost,
                'reference' => $invoice->reference,
                'note' => 'Sortie automatique lors de l’annulation d’achat',
                'movement_date' => now()->toDateString(),
                'source_type' => $creditSourceType,
                'source_id' => $invoice->id,
            ]);
        }
    }

    private function findStockItem(Company $company, string $description, ?int $stockItemId = null): ?StockItem
    {
        if ($stockItemId) {
            $linkedItem = StockItem::query()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->find($stockItemId);
            if ($linkedItem) {
                return $linkedItem;
            }
        }

        $description = trim($description);
        if ($description === '') {
            return null;
        }

        return StockItem::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->where(function ($query) use ($description) {
                $query->where('name', $description)
                    ->orWhere('code', $description);
            })
            ->first();
    }

    private function recordCashPayment(
        Company $company,
        string $paymentDate,
        string $reference,
        string $description,
        float $amount,
        string $sourceType,
        int $sourceId,
        string $paymentMethod
    ): void {
        if ($paymentMethod !== 'cash') {
            return;
        }

        $exists = CashTransaction::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->exists();
        if ($exists) {
            return;
        }

        $date = \Carbon\CarbonImmutable::parse($paymentDate);
        $register = CashRegister::query()
            ->where('company_id', $company->id)
            ->whereDate('period_start', '<=', $date)
            ->whereDate('period_end', '>=', $date)
            ->first();

        if (! $register) {
            $register = CashRegister::create([
                'company_id' => $company->id,
                'period_start' => $date->startOfMonth(),
                'period_end' => $date->endOfMonth(),
                'opening_balance' => 0,
                'closing_balance' => 0,
                'status' => 'draft',
            ]);
        }

        CashTransaction::create([
            'cash_register_id' => $register->id,
            'transaction_date' => $date,
            'reference' => $reference,
            'description' => $description,
            'type' => $sourceType === CustomerPayment::class ? 'in' : 'out',
            'amount' => $amount,
            'status' => 'recorded',
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ]);
    }
}
