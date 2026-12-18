<?php
namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockLot;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class InventoryController extends Controller
{
    public function __construct()
    {
        $this->middleware('module:inventory');
    }

    protected function company(Request $request): Company
    {
        return $this->currentCompany($request);
    }

    public function index(Request $request)
    {
        $company = $this->company($request);

        $items = StockItem::where('company_id', $company->id)
            ->orderBy('code')->get()
            ->map(fn ($i) => [
                'id' => $i->id, 'code' => $i->code, 'name' => $i->name,
                'category' => $i->category, 'unit' => $i->unit,
                'quantity_on_hand' => (float) $i->quantity_on_hand,
                'unit_cost' => (float) $i->unit_cost,
                'value' => round((float) $i->quantity_on_hand * (float) $i->unit_cost, 2),
                'reorder_threshold' => (float) $i->reorder_threshold,
                'below_threshold' => $i->isBelowThreshold(),
                'is_active' => (bool) $i->is_active,
                'warehouse_id' => $i->warehouse_id,
                'costing_method' => $i->costing_method,
                'barcode' => $i->barcode,
            ]);

        $movements = StockMovement::where('company_id', $company->id)
            ->with('stockItem')->latest('movement_date')->latest('id')->take(100)->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'item' => $m->stockItem ? ['code' => $m->stockItem->code, 'name' => $m->stockItem->name] : null,
                'type' => $m->type, 'quantity' => (float) $m->quantity,
                'reference' => $m->reference, 'movement_date' => $m->movement_date->toDateString(),
                'warehouse_id' => $m->warehouse_id,
                'lot_number' => $m->lot_number,
            ]);

        $stats = [
            'items_count' => $items->count(),
            'total_value' => round($items->sum('value'), 2),
            'below_threshold_count' => $items->where('below_threshold', true)->count(),
        ];
        $warehouses = Warehouse::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id','code','name']);
        $lots = StockLot::where('company_id', $company->id)->with(['stockItem:id,code,name','warehouse:id,code,name'])->orderByDesc('expiry_date')->get()
            ->map(fn (StockLot $lot) => [
                'id' => $lot->id,
                'stock_item' => $lot->stockItem ? ['code' => $lot->stockItem->code, 'name' => $lot->stockItem->name] : null,
                'warehouse' => $lot->warehouse ? ['code' => $lot->warehouse->code, 'name' => $lot->warehouse->name] : null,
                'lot_number' => $lot->lot_number,
                'expiry_date' => $lot->expiry_date?->toDateString(),
                'quantity' => (float) $lot->quantity,
            ]);

        return Inertia::render('Inventory/Index', [
            'items' => $items,
            'movements' => $movements,
            'stats' => $stats,
            'initialTab' => $request->query('tab', 'items'),
            'warehouses' => $warehouses,
            'lots' => $lots,
        ]);
    }

    public function storeItem(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);
        $d = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('stock_items')->where(fn ($q) => $q->where('company_id', $company->id))],
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'unit' => 'nullable|string|max:20',
            'unit_cost' => 'nullable|numeric|min:0',
            'reorder_threshold' => 'nullable|numeric|min:0',
            'barcode' => 'nullable|string|max:100',
            'costing_method' => 'nullable|in:average,fifo',
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('company_id', $company->id)],
        ]);

        StockItem::create(array_merge($d, [
            'company_id' => $company->id,
            'unit' => $d['unit'] ?? 'unité',
            'unit_cost' => $d['unit_cost'] ?? 0,
            'reorder_threshold' => $d['reorder_threshold'] ?? 0,
            'quantity_on_hand' => 0,
            'is_active' => true,
        ]));

        return back()->with('success', 'Article créé.');
    }

    public function updateItem(Request $request, StockItem $item)
    {
        if ($item->company_id !== $this->company($request)->id) abort(403);
        $this->authorizeModulePermission($request, 'can_edit');

        $d = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('stock_items')->where(fn ($q) => $q->where('company_id', $item->company_id))->ignore($item->id)],
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'unit' => 'nullable|string|max:20',
            'unit_cost' => 'nullable|numeric|min:0',
            'reorder_threshold' => 'nullable|numeric|min:0',
            'is_active' => 'sometimes|boolean',
            'barcode' => 'nullable|string|max:100',
            'costing_method' => 'nullable|in:average,fifo',
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('company_id', $item->company_id)],
        ]);

        $item->update($d);

        return back()->with('success', 'Article mis à jour.');
    }

    public function destroyItem(Request $request, StockItem $item)
    {
        if ($item->company_id !== $this->company($request)->id) abort(403);
        $this->authorizeModulePermission($request, 'can_delete');

        if ($item->movements()->exists()) {
            return back()->with('error', 'Impossible : cet article a des mouvements enregistrés.');
        }

        $item->delete();

        return back()->with('success', 'Article supprimé.');
    }

    public function storeMovement(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);

        $d = $request->validate([
            'stock_item_id' => ['required', Rule::exists('stock_items', 'id')->where('company_id', $company->id)],
            'type' => 'required|in:in,out,adjustment',
            'quantity' => 'required|numeric|min:0.01',
            'unit_cost' => 'nullable|numeric|min:0',
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
            'movement_date' => 'required|date',
            'lot_number' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100',
            'warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('company_id', $company->id)],
        ]);

        return DB::transaction(function () use ($d, $company) {
            $item = StockItem::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($d['stock_item_id']);
            $current = (float) $item->quantity_on_hand;
            $inputQuantity = (float) $d['quantity'];
            $delta = $d['type'] === 'adjustment' ? $inputQuantity - $current : ($d['type'] === 'in' ? $inputQuantity : -$inputQuantity);
            if ($delta < 0 && abs($delta) > $current) {
                return back()->with('error', "Stock insuffisant : {$current} {$item->unit} disponible(s).");
            }

            $warehouseId = $d['warehouse_id'] ?? $item->warehouse_id;
            $unitCost = (float) ($d['unit_cost'] ?? $item->unit_cost);
            $movementType = $d['type'];
            $lotNumber = $d['lot_number'] ?: (($d['reference'] ?? null) ?: 'MAN-' . now()->format('YmdHis'));

            if ($delta > 0) {
                $lot = StockLot::query()
                    ->where('company_id', $company->id)
                    ->where('stock_item_id', $item->id)
                    ->where('warehouse_id', $warehouseId)
                    ->where('lot_number', $lotNumber)
                    ->lockForUpdate()
                    ->first();
                if ($lot) {
                    $previousLotQuantity = (float) $lot->quantity;
                    $newLotQuantity = $previousLotQuantity + $delta;
                    $weightedLotCost = $newLotQuantity > 0
                        ? (($previousLotQuantity * (float) $lot->unit_cost) + ($delta * $unitCost)) / $newLotQuantity
                        : $unitCost;
                    $lot->update(['quantity' => $newLotQuantity, 'unit_cost' => round($weightedLotCost, 2)]);
                } else {
                    $lot = StockLot::create([
                        'company_id' => $company->id,
                        'stock_item_id' => $item->id,
                        'warehouse_id' => $warehouseId,
                        'lot_number' => $lotNumber,
                        'quantity' => $delta,
                        'unit_cost' => $unitCost,
                        'received_at' => $d['movement_date'],
                    ]);
                }

                $newQuantity = $current + $delta;
                $weightedCost = $newQuantity > 0
                    ? (($current * (float) $item->unit_cost) + ($delta * $unitCost)) / $newQuantity
                    : $unitCost;
                $item->update(['quantity_on_hand' => $newQuantity, 'unit_cost' => round($weightedCost, 2)]);
                if ($item->costing_method === 'fifo') {
                    $lots = StockLot::query()->where('company_id', $company->id)->where('stock_item_id', $item->id)
                        ->where('quantity', '>', 0)->get(['quantity', 'unit_cost']);
                    $quantity = (float) $lots->sum('quantity');
                    if ($quantity > 0) {
                        $value = $lots->sum(fn (StockLot $lot): float => (float) $lot->quantity * (float) $lot->unit_cost);
                        $item->update(['unit_cost' => round($value / $quantity, 2)]);
                    }
                }
                StockMovement::create([
                    'company_id' => $company->id,
                    'stock_item_id' => $item->id,
                    'stock_lot_id' => $lot->id,
                    'warehouse_id' => $warehouseId,
                    'type' => $movementType,
                    'quantity' => $movementType === 'adjustment' ? $delta : $inputQuantity,
                    'unit_cost' => $unitCost,
                    'reference' => $d['reference'] ?? null,
                    'note' => $d['note'] ?? null,
                    'movement_date' => $d['movement_date'],
                    'lot_number' => $lotNumber,
                    'serial_number' => $d['serial_number'] ?? null,
                ]);
            } elseif ($delta < 0) {
                $layeredQuantity = (float) StockLot::query()
                    ->where('company_id', $company->id)
                    ->where('stock_item_id', $item->id)
                    ->sum('quantity');
                $unlayeredQuantity = $current - $layeredQuantity;
                if ($unlayeredQuantity > 0.0001) {
                    StockLot::firstOrCreate(
                        [
                            'company_id' => $company->id,
                            'stock_item_id' => $item->id,
                            'warehouse_id' => $item->warehouse_id,
                            'lot_number' => 'LEGACY-' . $item->id,
                        ],
                        [
                            'quantity' => $unlayeredQuantity,
                            'unit_cost' => $item->unit_cost,
                            'received_at' => $d['movement_date'],
                        ]
                    );
                }
                $lots = StockLot::query()
                    ->where('company_id', $company->id)
                    ->where('stock_item_id', $item->id)
                    ->where('quantity', '>', 0)
                    ->when($warehouseId, fn ($query) => $query->where('warehouse_id', $warehouseId))
                    ->when($d['lot_number'] ?? null, fn ($query, $number) => $query->where('lot_number', $number))
                    ->orderByRaw('received_at IS NULL')
                    ->orderBy('received_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                $lotAvailable = (float) $lots->sum('quantity');
                if ($lotAvailable < abs($delta)) {
                    return back()->with('error', 'Les lots disponibles dans cet entrepôt ne couvrent pas la sortie demandée.');
                }

                $remaining = abs($delta);
                foreach ($lots as $lot) {
                    if ($remaining <= 0) break;
                    $taken = min($remaining, (float) $lot->quantity);
                    $lot->decrement('quantity', $taken);
                    StockMovement::create([
                        'company_id' => $company->id,
                        'stock_item_id' => $item->id,
                        'stock_lot_id' => $lot->id,
                        'warehouse_id' => $lot->warehouse_id,
                        'type' => $movementType,
                        'quantity' => $movementType === 'adjustment' ? -$taken : $taken,
                        'unit_cost' => $item->costing_method === 'fifo' ? $lot->unit_cost : $item->unit_cost,
                        'reference' => $d['reference'] ?? null,
                        'note' => $d['note'] ?? null,
                        'movement_date' => $d['movement_date'],
                        'lot_number' => $lot->lot_number,
                        'serial_number' => $d['serial_number'] ?? null,
                    ]);
                    $remaining -= $taken;
                }
                $item->update(['quantity_on_hand' => $current + $delta]);
                if ($item->costing_method === 'fifo') {
                    $remainingLots = StockLot::query()
                        ->where('company_id', $company->id)
                        ->where('stock_item_id', $item->id)
                        ->where('quantity', '>', 0)
                        ->get(['quantity', 'unit_cost']);
                    $remainingQuantity = (float) $remainingLots->sum('quantity');
                    if ($remainingQuantity > 0) {
                        $remainingValue = $remainingLots->sum(
                            fn (StockLot $lot): float => (float) $lot->quantity * (float) $lot->unit_cost
                        );
                        $item->update(['unit_cost' => round($remainingValue / $remainingQuantity, 2)]);
                    }
                }
            }

            return back()->with('success', 'Mouvement enregistré.');
        });
    }

    public function storeWarehouse(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('warehouses')->where('company_id', $company->id)],
            'name' => 'required|string|max:255',
        ]);
        Warehouse::create([...$data, 'company_id' => $company->id, 'is_active' => true]);

        return back()->with('success', 'Entrepôt créé.');
    }

    private function authorizeModulePermission(Request $request, string $permission): void
    {
        abort_unless($request->user()->hasModulePermission('inventory', $permission), 403);
    }
}
