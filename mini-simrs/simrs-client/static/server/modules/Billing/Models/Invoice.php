<?php

namespace Modules\Billing\Models;

use Modules\His\Models\Encounter;
use Modules\His\Models\Patient;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'invoice_no',
    'encounter_id',
    'patient_id',
    'insurer_id',
    'insurance_claim_type',
    'insurance_policy_no',
    'subtotal_idr',
    'discount_idr',
    'total_idr',
    'insurer_covered_idr',
    'patient_payable_idr',
    'paid_idr',
    'payment_method',
    'status',
    'insurance_claim_status',
    'paid_at',
    'claim_settled_at',
    'cashier_id',
])]
class Invoice extends Model
{
    protected function casts(): array
    {
        return [
            'subtotal_idr' => 'integer',
            'discount_idr' => 'integer',
            'total_idr' => 'integer',
            'insurer_covered_idr' => 'integer',
            'patient_payable_idr' => 'integer',
            'paid_idr' => 'integer',
            'paid_at' => 'datetime',
            'claim_settled_at' => 'datetime',
        ];
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderByDesc('id');
    }
}
