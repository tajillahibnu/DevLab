<?php

namespace Modules\Client\Models;

use Modules\Billing\Models\BalanceLedger;
use Modules\Billing\Models\Order;
use Modules\License\Models\Activation;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'organization_id',
    'name',
    'installation_uid',
    'connectivity_mode',
    'license_status',
    'active_plan_type',
    'current_balance',
    'expires_at',
    'last_sequence_no',
    'last_seen_at',
    'api_token_hash',
    'hardware_notes',
])]
#[Hidden(['api_token_hash'])]
class Installation extends Model
{
    protected function casts(): array
    {
        return [
            'current_balance' => 'integer',
            'last_sequence_no' => 'integer',
            'expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function activations(): HasMany
    {
        return $this->hasMany(Activation::class);
    }

    public function balanceLedgers(): HasMany
    {
        return $this->hasMany(BalanceLedger::class);
    }
}
