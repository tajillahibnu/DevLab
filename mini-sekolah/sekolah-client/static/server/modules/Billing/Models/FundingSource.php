<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

class FundingSource extends Model
{
    protected $fillable = [
        'code',
        'name',
        'scheme',
        'discount_percent',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
