<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'item_id',
    'item_batch_id',
    'movement_type',
    'qty_delta',
    'stock_before',
    'stock_after',
    'reference_type',
    'reference_id',
    'note',
    'actor_id',
    'created_at',
])]
class StockMovement extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'qty_delta' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
