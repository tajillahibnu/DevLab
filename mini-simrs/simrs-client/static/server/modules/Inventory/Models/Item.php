<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'sku',
    'name',
    'category',
    'drug_class',
    'dosage_form',
    'strength',
    'kfa_code',
    'requires_prescription',
    'unit_label',
    'stock_qty',
    'min_stock',
    'sell_price_idr',
    'is_active',
])]
class Item extends Model
{
    protected function casts(): array
    {
        return [
            'stock_qty' => 'integer',
            'min_stock' => 'integer',
            'sell_price_idr' => 'integer',
            'requires_prescription' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ItemBatch::class)->orderBy('expired_at');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
