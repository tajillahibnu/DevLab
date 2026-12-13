<?php

namespace Modules\License\Models;

use Illuminate\Database\Eloquent\Model;

class LocalUsageLedger extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'reference_code',
        'event_type',
        'delta',
        'balance_before',
        'balance_after',
        'note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
