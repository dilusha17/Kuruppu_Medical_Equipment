<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customers extends Model
{
    protected $fillable = [
        'name',
        'contact_no',
        'email',
        'email_confirmed_at',
        'address',
        'is_vat',
        'balance_amount',
    ];

    protected $casts = [
        'email_confirmed_at' => 'datetime',
    ];

    // Reminders go only to an address that is well formed and has been confirmed by a person.
    public function hasSendableEmail(): bool {
        return $this->email_confirmed_at !== null
            && filter_var($this->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function invoices(): HasMany {
        return $this->hasMany(Invoice::class, 'customer_id');
    }

    public function vatDetail(): HasOne {
        return $this->hasOne(CustomerVatDetail::class, 'customer_id');
    }
}
