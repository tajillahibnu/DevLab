<?php

namespace Modules\Pharmacy\Models;

use Modules\Inventory\Models\Item;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'prescription_id',
    'item_id',
    'is_compound',
    'compound_name',
    'qty',
    'compound_unit',
    'dosage_instruction',
    'unit_price_idr',
    'compound_fee_idr',
])]
class PrescriptionItem extends Model
{
    protected function casts(): array
    {
        return [
            'is_compound' => 'boolean',
            'qty' => 'integer',
            'unit_price_idr' => 'integer',
            'compound_fee_idr' => 'integer',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(PrescriptionCompoundIngredient::class);
    }
}
