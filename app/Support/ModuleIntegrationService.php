<?php

namespace App\Support;

use App\Models\Company;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockLot;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Models\CashTransaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ModuleIntegrationService
{
    public function receivePurchaseInvoice(PurchaseInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            if ($this->hasSourceMovement(PurchaseInvoice::class, $invoice->id)) {
                return;
            }

            $invoice->load('items');
            foreach ($invoice->items as $invoiceItem) {
                $stockItem = $this->findStockItem($invoice->company, $invoiceItem->description, $invoiceItem->stock_item_id);
                if (! $stockItem) {
                    continue;
                }

                $stockItem = StockItem::query()->lockForUpdate()->findOrFail($stockItem->id);
                $quantity = (float) $invoiceItem->quantity;
                $unitCost = (float) $invoiceItem->unit_price;
                $warehouseId = $invoiceItem->warehouse_id ?: $stockItem->warehouse_id;
                $lotNumber = $invoiceItem->lot_number ?: $invoice->reference . '-' . $invoiceItem->id;
                $lot = StockLot::query()
                    ->where('company_id', $invoice->company_id)
                    ->where('stock_item_id', $stockItem->id)
                    ->where('warehouse_id', $warehouseId)
                    ->where('lot_number', $lotNumber)
                    ->lockForUpdate()
                    ->first();

                if ($lot) {
                    $existingQuantity = (float) $lot->quantity;
                    $combinedQuantity = $existingQuantity + $quantity;
                    $combinedCost = $combinedQuantity > 0
                        ? (($existingQuantity * (float) $lot->unit_cost) + ($quantity * $unitCost)) / $combinedQuantity
                        : $unitCost;
                    $lot->update(['quantity' => $combinedQuantity, 'unit_cost' => round($combinedCost, 2)]);
                } else {
                    $lot = StockLot::create([
                        'company_id' => $invoice->company_id,
                        'stock_item_id' => $stockItem->id,
                        'warehouse_id' => $warehouseId,
                        'lot_number' => $lotNumber,
                        'quantity' => $quantity,
                        'unit_cost' => $unitCost,
                        'received_at' => $invoice->invoice_date,
                    ]);
                }

                $previousQuantity = (float) $stockItem->quantity_on_hand;
                $previousCost = (float) $stockItem->unit_cost;
                $newQuantity = $previousQuantity + $quantity;
                $weightedCost = $newQuantity > 0
                    ? (($previousQuantity * $previousCost) + ($quantity * $unitCost)) / $newQuantity
                    : $unitCost;
                $stockItem->update([
                    'quantity_on_hand' => $newQuantity,
                    'unit_cost' => round($weightedCost, 2),
                ]);
                $this->refreshFifoUnitCost($stockItem);

                StockMovement::create([
                    'company_id' => $invoice->company_id,
                    'stock_item_id' => $stockItem->id,
                    'stock_lot_id' => $lot->id,
                    'warehouse_id' => $warehouseId,
                    'lot_number' => $lotNumber,
                    'type' => 'in',
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'reference' => $invoice->reference,
                    'note' => 'Entrée automatique depuis Achats',
                    'movement_date' => $invoice->invoice_date,
                    'source_type' => PurchaseInvoice::class,
                    'source_id' => $invoice->id,
                ]);
            }
        });
    }

    public function issueSalesInvoice(SalesInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            if ($this->hasSourceMovement(SalesInvoice::class, $invoice->id)) {
                return;
            }

            $invoice->load('items');
            foreach ($invoice->items as $invoiceItem) {
                $stockItem = $this->findStockItem($invoice->company, $invoiceItem->description, $invoiceItem->stock_item_id);
                if (! $stockItem) {
                    continue;
                }

                $stockItem = StockItem::query()->lockForUpdate()->findOrFail($stockItem->id);
                $quantity = (float) $invoiceItem->quantity;
                $available = (float) $stockItem->quantity_on_hand;
                if ($quantity > $available) {
                    throw new RuntimeException(
                        "Stock insuffisant pour « {$stockItem->name} » : {$available} {$stockItem->unit} disponible(s)."
                    );
                }

                $warehouseId = $invoiceItem->warehouse_id ?: null;
                $lots = $this->ensureLegacyStockLot($stockItem);
                if ($warehouseId) {
                    $lots = $lots->where('warehouse_id', $warehouseId);
                }
                $lots = $lots->sortBy(fn (StockLot $lot) => [$lot->received_at?->toDateString() ?? '0000-00-00', $lot->id]);
                $lotAvailable = (float) $lots->sum('quantity');
                if ($lotAvailable + 0.0001 < $quantity) {
                    throw new RuntimeException("Les couches de lots disponibles pour « {$stockItem->name} » ne couvrent pas la sortie demandée.");
                }

                $remaining = $quantity;
                foreach ($lots as $lot) {
                    if ($remaining <= 0.0001) {
                        break;
                    }

                    $lot = StockLot::query()->lockForUpdate()->findOrFail($lot->id);
                    $taken = min($remaining, (float) $lot->quantity);
                    $lot->decrement('quantity', $taken);
                    $movementCost = $stockItem->costing_method === 'fifo'
                        ? (float) $lot->unit_cost
                        : (float) $stockItem->unit_cost;
                    StockMovement::create([
                        'company_id' => $invoice->company_id,
                        'stock_item_id' => $stockItem->id,
                        'stock_lot_id' => $lot->id,
                        'warehouse_id' => $lot->warehouse_id,
                        'lot_number' => $lot->lot_number,
                        'type' => 'out',
                        'quantity' => $taken,
                        'unit_cost' => $movementCost,
                        'reference' => $invoice->reference,
                        'note' => $stockItem->costing_method === 'fifo'
                            ? 'Sortie FIFO depuis Ventes'
                            : 'Sortie depuis Ventes',
                        'movement_date' => $invoice->invoice_date,
                        'source_type' => SalesInvoice::class,
                        'source_id' => $invoice->id,
                    ]);
                    $remaining -= $taken;
                }

                $stockItem->update(['quantity_on_hand' => $available - $quantity]);
                $this->refreshFifoUnitCost($stockItem);
            }
        });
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
        $this->restoreSalesStock($invoice, SalesInvoice::class . ':credit', 'Réintégration automatique lors de l’annulation de vente');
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

            $this->decrementLot($movement, $quantity);
            $stockItem->decrement('quantity_on_hand', $quantity);
            $this->refreshFifoUnitCost($stockItem);
            StockMovement::create([
                'company_id' => $invoice->company_id,
                'stock_item_id' => $stockItem->id,
                'stock_lot_id' => $movement->stock_lot_id,
                'warehouse_id' => $movement->warehouse_id,
                'lot_number' => $movement->lot_number,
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

    public function receiveSalesCreditNote(SalesInvoice $creditNote): void
    {
        $original = SalesInvoice::query()->findOrFail($creditNote->credit_note_of_id);
        $this->restoreSalesStock(
            $original,
            SalesInvoice::class . ':credit_note:' . $creditNote->id,
            'Réintégration du stock par avoir client'
        );
    }

    public function issuePurchaseCreditNote(PurchaseInvoice $creditNote): void
    {
        $original = PurchaseInvoice::query()->findOrFail($creditNote->credit_note_of_id);
        $this->removePurchaseStock(
            $original,
            PurchaseInvoice::class . ':credit_note:' . $creditNote->id,
            'Retour fournisseur par avoir'
        );
    }

    public function reverseSalesCreditNote(SalesInvoice $creditNote): void
    {
        DB::transaction(function () use ($creditNote): void {
            $sourceType = SalesInvoice::class . ':credit_note:' . $creditNote->id;
            $reversalType = SalesInvoice::class . ':credit_note_reversal';
            if ($this->hasSourceMovement($reversalType, $creditNote->id)) {
                return;
            }

            $movements = StockMovement::query()
                ->where('company_id', $creditNote->company_id)
                ->where('source_type', $sourceType)
                ->where('source_id', $creditNote->credit_note_of_id)
                ->where('type', 'in')
                ->get();
            foreach ($movements as $movement) {
                $stockItem = StockItem::query()->where('company_id', $creditNote->company_id)
                    ->lockForUpdate()->findOrFail($movement->stock_item_id);
                $quantity = (float) $movement->quantity;
                if ($quantity > (float) $stockItem->quantity_on_hand) {
                    throw new RuntimeException("Annulation d’avoir bloquée : stock insuffisant pour « {$stockItem->name} ».");
                }
                $this->decrementLot($movement, $quantity);
                $stockItem->decrement('quantity_on_hand', $quantity);
                $this->refreshFifoUnitCost($stockItem);
                StockMovement::create([
                    'company_id' => $creditNote->company_id,
                    'stock_item_id' => $stockItem->id,
                    'stock_lot_id' => $movement->stock_lot_id,
                    'warehouse_id' => $movement->warehouse_id,
                    'lot_number' => $movement->lot_number,
                    'type' => 'out',
                    'quantity' => $quantity,
                    'unit_cost' => $movement->unit_cost,
                    'reference' => $creditNote->reference,
                    'note' => 'Annulation du retour de vente par avoir',
                    'movement_date' => now()->toDateString(),
                    'source_type' => $reversalType,
                    'source_id' => $creditNote->id,
                ]);
            }
        });
    }

    public function reversePurchaseCreditNote(PurchaseInvoice $creditNote): void
    {
        DB::transaction(function () use ($creditNote): void {
            $sourceType = PurchaseInvoice::class . ':credit_note:' . $creditNote->id;
            $reversalType = PurchaseInvoice::class . ':credit_note_reversal';
            if ($this->hasSourceMovement($reversalType, $creditNote->id)) {
                return;
            }

            $movements = StockMovement::query()
                ->where('company_id', $creditNote->company_id)
                ->where('source_type', $sourceType)
                ->where('source_id', $creditNote->credit_note_of_id)
                ->where('type', 'out')
                ->get();
            foreach ($movements as $movement) {
                $stockItem = StockItem::query()->where('company_id', $creditNote->company_id)
                    ->lockForUpdate()->findOrFail($movement->stock_item_id);
                $quantity = (float) $movement->quantity;
                $this->incrementLot($movement, $quantity, (float) $movement->unit_cost);
                $stockItem->increment('quantity_on_hand', $quantity);
                $this->refreshFifoUnitCost($stockItem);
                StockMovement::create([
                    'company_id' => $creditNote->company_id,
                    'stock_item_id' => $stockItem->id,
                    'stock_lot_id' => $movement->stock_lot_id,
                    'warehouse_id' => $movement->warehouse_id,
                    'lot_number' => $movement->lot_number,
                    'type' => 'in',
                    'quantity' => $quantity,
                    'unit_cost' => $movement->unit_cost,
                    'reference' => $creditNote->reference,
                    'note' => 'Annulation du retour fournisseur par avoir',
                    'movement_date' => now()->toDateString(),
                    'source_type' => $reversalType,
                    'source_id' => $creditNote->id,
                ]);
            }
        });
    }

    private function restoreSalesStock(SalesInvoice $invoice, string $sourceType, string $note): void
    {
        DB::transaction(function () use ($invoice, $sourceType, $note): void {
            if ($this->hasSourceMovement($sourceType, $invoice->id)) {
                return;
            }

            $movements = StockMovement::query()
                ->where('company_id', $invoice->company_id)
                ->where('source_type', SalesInvoice::class)
                ->where('source_id', $invoice->id)
                ->where('type', 'out')
                ->get();

            foreach ($movements as $movement) {
                $stockItem = StockItem::query()->where('company_id', $invoice->company_id)->lockForUpdate()->find($movement->stock_item_id);
                if (! $stockItem) {
                    continue;
                }
                $this->incrementLot($movement, (float) $movement->quantity, (float) $movement->unit_cost);
                $stockItem->increment('quantity_on_hand', (float) $movement->quantity);
                $this->refreshFifoUnitCost($stockItem);

                StockMovement::create([
                    'company_id' => $invoice->company_id,
                    'stock_item_id' => $stockItem->id,
                    'stock_lot_id' => $movement->stock_lot_id,
                    'warehouse_id' => $movement->warehouse_id,
                    'lot_number' => $movement->lot_number,
                    'type' => 'in',
                    'quantity' => (float) $movement->quantity,
                    'unit_cost' => (float) $movement->unit_cost,
                    'reference' => $invoice->reference,
                    'note' => $note,
                    'movement_date' => now()->toDateString(),
                    'source_type' => $sourceType,
                    'source_id' => $invoice->id,
                ]);
            }
        });
    }

    private function removePurchaseStock(PurchaseInvoice $invoice, string $sourceType, string $note): void
    {
        DB::transaction(function () use ($invoice, $sourceType, $note): void {
            if ($this->hasSourceMovement($sourceType, $invoice->id)) {
                return;
            }

            $movements = StockMovement::query()
                ->where('company_id', $invoice->company_id)
                ->where('source_type', PurchaseInvoice::class)
                ->where('source_id', $invoice->id)
                ->where('type', 'in')
                ->get();

            foreach ($movements as $movement) {
                $stockItem = StockItem::query()->where('company_id', $invoice->company_id)->lockForUpdate()->find($movement->stock_item_id);
                if (! $stockItem) {
                    continue;
                }
                $quantity = (float) $movement->quantity;
                if ($quantity > (float) $stockItem->quantity_on_hand) {
                    throw new RuntimeException("Avoir bloqué : stock insuffisant pour retirer « {$stockItem->name} ».");
                }
                $this->decrementLot($movement, $quantity);
                $stockItem->decrement('quantity_on_hand', $quantity);
                $this->refreshFifoUnitCost($stockItem);

                StockMovement::create([
                    'company_id' => $invoice->company_id,
                    'stock_item_id' => $stockItem->id,
                    'stock_lot_id' => $movement->stock_lot_id,
                    'warehouse_id' => $movement->warehouse_id,
                    'lot_number' => $movement->lot_number,
                    'type' => 'out',
                    'quantity' => $quantity,
                    'unit_cost' => (float) $movement->unit_cost,
                    'reference' => $invoice->reference,
                    'note' => $note,
                    'movement_date' => now()->toDateString(),
                    'source_type' => $sourceType,
                    'source_id' => $invoice->id,
                ]);
            }
        });
    }

    private function ensureLegacyStockLot(StockItem $stockItem): \Illuminate\Support\Collection
    {
        $lots = StockLot::query()
            ->where('company_id', $stockItem->company_id)
            ->where('stock_item_id', $stockItem->id)
            ->where('quantity', '>', 0)
            ->lockForUpdate()
            ->get();
        $unlayeredQuantity = (float) $stockItem->quantity_on_hand - (float) $lots->sum('quantity');

        if ($unlayeredQuantity > 0.0001) {
            $legacyLot = StockLot::create([
                'company_id' => $stockItem->company_id,
                'stock_item_id' => $stockItem->id,
                'warehouse_id' => $stockItem->warehouse_id,
                'lot_number' => 'LEGACY-' . $stockItem->id,
                'quantity' => $unlayeredQuantity,
                'unit_cost' => $stockItem->unit_cost,
                'received_at' => now()->toDateString(),
            ]);
            $lots->push($legacyLot);
        }

        return $lots;
    }

    private function incrementLot(StockMovement $movement, float $quantity, float $unitCost): void
    {
        $lot = $movement->stock_lot_id ? StockLot::query()->lockForUpdate()->find($movement->stock_lot_id) : null;
        if ($lot) {
            $lot->increment('quantity', $quantity);
            return;
        }

        $lot = StockLot::firstOrCreate(
            [
                'company_id' => $movement->company_id,
                'stock_item_id' => $movement->stock_item_id,
                'warehouse_id' => $movement->warehouse_id,
                'lot_number' => $movement->lot_number ?: 'LEGACY-' . $movement->stock_item_id,
            ],
            ['quantity' => 0, 'unit_cost' => $unitCost, 'received_at' => now()->toDateString()]
        );
        $lot->increment('quantity', $quantity);
    }

    private function decrementLot(StockMovement $movement, float $quantity): void
    {
        if (! $movement->stock_lot_id) {
            return;
        }

        $lot = StockLot::query()->lockForUpdate()->find($movement->stock_lot_id);
        if (! $lot || $quantity > (float) $lot->quantity) {
            throw new RuntimeException('Le lot d’origine ne contient plus une quantité suffisante pour annuler le mouvement.');
        }
        $lot->decrement('quantity', $quantity);
    }

    private function hasSourceMovement(string $sourceType, int $sourceId): bool
    {
        return StockMovement::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->exists();
    }

    private function refreshFifoUnitCost(StockItem $stockItem): void
    {
        if ($stockItem->costing_method !== 'fifo') {
            return;
        }

        $lots = StockLot::query()
            ->where('company_id', $stockItem->company_id)
            ->where('stock_item_id', $stockItem->id)
            ->where('quantity', '>', 0)
            ->get(['quantity', 'unit_cost']);
        $quantity = (float) $lots->sum('quantity');
        if ($quantity > 0) {
            $value = $lots->sum(fn (StockLot $lot): float => (float) $lot->quantity * (float) $lot->unit_cost);
            $stockItem->update(['unit_cost' => round($value / $quantity, 2)]);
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

        DB::transaction(function () use ($company, $paymentDate, $reference, $description, $amount, $sourceType, $sourceId): void {
            $exists = CashTransaction::query()
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->lockForUpdate()
                ->exists();
            if ($exists) {
                return;
            }

            $date = \Carbon\CarbonImmutable::parse($paymentDate);
            $register = CashRegister::query()
                ->where('company_id', $company->id)
                ->whereDate('period_start', '<=', $date)
                ->whereDate('period_end', '>=', $date)
                ->lockForUpdate()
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
            if ($register->status === 'closed') {
                throw new RuntimeException('Session de caisse clôturée : ce paiement ne peut pas être intégré à la caisse.');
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
        });
    }
}
