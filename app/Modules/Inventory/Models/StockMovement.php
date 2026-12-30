<?php
namespace App\Modules\Inventory\Models;

use App\Models\Company;
use App\Models\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use BelongsToCompany;
    protected $fillable = [
        'company_id', 'stock_item_id', 'type', 'quantity',
        'unit_cost', 'reference', 'note', 'movement_date',
        'source_type', 'source_id', 'warehouse_id', 'stock_lot_id', 'lot_number', 'serial_number',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'movement_date' => 'date',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    public function stockLot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class);
    }
}
