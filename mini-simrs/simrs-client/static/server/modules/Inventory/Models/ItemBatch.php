<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['item_id', 'batch_no', 'expired_at', 'qty_received', 'qty_remaining', 'buy_price_idr', 'received_at'])]
class ItemBatch extends Model
{
    protected $appends = ['expiry_status'];

    protected function casts(): array
    {
        return [
            'expired_at' => 'date',
            'qty_received' => 'integer',
            'qty_remaining' => 'integer',
            'buy_price_idr' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function getExpiryStatusAttribute(): string
    {
        if (! $this->expired_at) {
            return 'valid';
        }
        if ($this->expired_at->isBefore(now()->startOfDay())) {
            return 'expired';
        }
        if ($this->expired_at->lte(now()->addDays(90))) {
            return 'near_expired';
        }

        return 'valid';
    }
}
