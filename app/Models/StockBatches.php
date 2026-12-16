<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockBatches extends Model
{

    protected $fillable = [
        'batch_number',
        'mfd',
        'expiry_date',
        'purchase_price',
        'initial_quantity',
        'current_quantity',
        'product_id',
        'grn_id',
        'user_id'
    ];

    // True once any of the batch has been sold, used or otherwise recorded against.
    public function isUsed(): bool {
        return $this->initial_quantity - $this->current_quantity > 0
            || $this->invoiceItems()->exists()
            // withTrashed(): the model declares soft deletes, but the table has no deleted_at column.
            || $this->inventoryAdjustments()->withTrashed()->exists()
            || CreditNoteItem::where('stock_batch_id', $this->id)->exists();
    }

    public function product(): BelongsTo {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function grn(): BelongsTo {
        return $this->belongsTo(Grn::class, 'grn_id');
    }

    public function inventoryAdjustments(): HasMany {
        return $this->hasMany(InventoryAdjustment::class, 'stock_batch_id');
    }

    public function invoiceItems(): HasMany {
        return $this->hasMany(InvoiceItems::class, 'stock_batch_id');
    }
}
