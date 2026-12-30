<?php
namespace App\Modules\Purchasing\Models;
use App\Models\Company;
use App\Models\Traits\BelongsToCompany;
use App\Modules\Accounting\Models\JournalEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseInvoice extends Model
{
    use BelongsToCompany;
    protected $fillable = ['company_id','supplier_id','purchase_order_id','reference','supplier_invoice_number','invoice_date','due_date','status','approval_status','submitted_at','submitted_by','validated_at','validated_by','cancelled_at','cancelled_by','credit_note_of_id','total_ht','total_tax','total_ttc','amount_paid','accounting_entry_id','notes'];
    protected $casts = ['invoice_date'=>'date','due_date'=>'date','submitted_at'=>'datetime','validated_at'=>'datetime','cancelled_at'=>'datetime','total_ht'=>'decimal:2','total_tax'=>'decimal:2','total_ttc'=>'decimal:2','amount_paid'=>'decimal:2'];
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function items(): HasMany { return $this->hasMany(PurchaseInvoiceItem::class); }
    public function accountingEntry(): BelongsTo { return $this->belongsTo(JournalEntry::class, 'accounting_entry_id'); }
    public function payments(): HasMany { return $this->hasMany(SupplierPayment::class); }
    public function creditNoteOf(): BelongsTo { return $this->belongsTo(self::class, 'credit_note_of_id'); }
    public function creditNotes(): HasMany { return $this->hasMany(self::class, 'credit_note_of_id'); }

    public function remainingAmount(): float
    {
        return (float) $this->total_ttc - (float) $this->amount_paid;
    }
}
