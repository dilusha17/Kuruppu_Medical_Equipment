<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxInvoice extends Model
{
    protected $table = 'tax_invoice';

    protected $fillable = [
        'invoice_id',
        'customer_id',
        'vat_invoice_number',
        'vat_invoice_date',
        'sub_total',
        'vat_percentage',
        'vat_amount',
        'total_amount',
        'voided_at',
        'void_reason',
        'voided_by',
    ];

    protected $casts = [
        'voided_at' => 'datetime',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customers::class);
    }
}
