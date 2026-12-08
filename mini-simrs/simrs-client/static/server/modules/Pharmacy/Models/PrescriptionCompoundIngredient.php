<?php

namespace Modules\Pharmacy\Models;

use Modules\Inventory\Models\Item;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['prescription_item_id', 'item_id', 'qty', 'unit_price_idr'])]
class PrescriptionCompoundIngredient extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price_idr' => 'integer',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
