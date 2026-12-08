<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['invoice_id', 'item_type', 'description', 'qty', 'unit_price_idr', 'line_total_idr'])]
class InvoiceItem extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price_idr' => 'integer',
            'line_total_idr' => 'integer',
        ];
    }
}
