<?php

namespace App\Modules\Inventory\Models;

use App\Models\Company;
use App\Models\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLot extends Model
{
    use BelongsToCompany;
    protected $fillable = [
        'company_id', 'stock_item_id', 'warehouse_id',
        'lot_number', 'expiry_date', 'quantity', 'unit_cost', 'received_at',
    ];

    protected $casts = [
        'unit_cost' => 'decimal:2',
        'expiry_date' => 'date',
        'received_at' => 'date',
        'quantity' => 'decimal:3',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
