<?php

namespace Modules\Billing\Models;

use App\Models\User;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['invoice_id', 'amount_idr', 'payment_method', 'reference_no', 'note', 'cashier_id', 'paid_at'])]
class InvoicePayment extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
