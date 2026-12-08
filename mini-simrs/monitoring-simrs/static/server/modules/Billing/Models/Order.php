<?php

namespace Modules\Billing\Models;

use App\Models\User;
use Modules\Client\Models\Installation;
use Modules\Client\Models\Organization;
use Modules\License\Models\Activation;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'order_number',
    'organization_id',
    'installation_id',
    'package_id',
    'amount_idr',
    'payment_status',
    'payment_reference',
    'payment_notes',
    'verified_by',
    'verified_at',
    'created_by',
])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activations(): HasMany
    {
        return $this->hasMany(Activation::class);
    }
}
