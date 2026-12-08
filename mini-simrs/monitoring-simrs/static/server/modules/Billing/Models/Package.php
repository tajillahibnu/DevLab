<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'billing_mode', 'quota_amount', 'duration_days', 'price_idr', 'is_active', 'description'])]
class Package extends Model
{
    protected function casts(): array
    {
        return [
            'quota_amount' => 'integer',
            'duration_days' => 'integer',
            'price_idr' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
