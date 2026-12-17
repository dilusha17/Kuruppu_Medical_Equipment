<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReminderSetting extends Model
{
    protected $fillable = ['enabled', 'start_date'];

    protected $casts = [
        'enabled'    => 'boolean',
        'start_date' => 'date',
    ];

    // The single settings row; reminders are off until it is switched on.
    public static function current(): self
    {
        return static::query()->first() ?? new static(['enabled' => false]);
    }
}
