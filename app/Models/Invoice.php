<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Receivable;

class Invoice extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'invoice_number',
        'business_entity_id',
        'po_number',
        'customer_id',
        'user_id',
        'invoice_date',
        'sub_total',
        'discount',
        'vat_percentage',
        'grand_total',
        'paid_amount',
        'payment_method',
        'status',
        'is_vat_invoice_issued',
    ];

    public function items(): HasMany {
        return $this->hasMany(InvoiceItems::class, 'invoice_id');
    }

    public function customer(): BelongsTo {
        return $this->belongsTo(Customers::class, 'customer_id');
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function receivables(): HasMany {
        return $this->hasMany(Receivable::class, 'invoice_id');
    }

    public function creditNotes(): HasMany {
        return $this->hasMany(CreditNote::class, 'invoice_id');
    }

    public function taxInvoice(): HasOne {
        // Only the live one: an invoice may also have voided tax invoices.
        return $this->hasOne(TaxInvoice::class, 'invoice_id')->whereNull('voided_at');
    }

    public function businessEntity(): BelongsTo {
        return $this->belongsTo(BusinessEntity::class, 'business_entity_id');
    }

    public function paymentMethod(): BelongsTo {
        return $this->belongsTo(PaymentMethod::class, 'payment_method');
    }

    /**
     * How much of this invoice has been reversed by credit notes:
     * 'revoked' (every item fully credited), 'partially_revoked', or null.
     * Excess rows are extra goods beyond the invoice, so they don't count.
     * Expects items and creditNotes.items to be eager loaded when used in lists.
     */
    public function creditStatus(): ?string
    {
        $credited = $this->creditNotes
            ->flatMap->items
            ->where('reason', '!=', 'excess')
            ->groupBy('invoice_item_id')
            ->map->sum('quantity');

        if ($credited->sum() <= 0) {
            return null;
        }

        $fullyCredited = $this->items->every(
            fn ($item) => $credited->get($item->id, 0) >= $item->quantity
        );

        return $fullyCredited ? 'revoked' : 'partially_revoked';
    }

    /**
     * Recompute and persist this invoice's payment status from actual cash
     * received (receivables) net of any credit notes issued against it.
     * A credit note reduces what is owed; it is never counted as cash received.
     */
    public function syncPaymentStatus(): void
    {
        $collected = $this->receivables()->sum('amount');
        $credited  = $this->creditNotes()->sum('grand_total');
        $netDue    = max(0, $this->grand_total - $credited);

        if ($collected >= $netDue) {
            $status = 'paid';
        } elseif ($collected > 0) {
            $status = 'partial';
        } else {
            $status = 'unpaid';
        }

        $this->update(['status' => $status]);
    }
}
