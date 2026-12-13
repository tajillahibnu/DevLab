<?php

namespace Modules\Client\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Billing\Models\BalanceLedger;
use Modules\Billing\Models\Order;
use Modules\License\Models\Activation;

class Installation extends Model
{
    protected $fillable = [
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
    ];

    protected $hidden = ['api_token_hash'];

    protected function casts(): array
    {
        return [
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
