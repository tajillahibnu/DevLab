<?php

namespace Modules\Billing\Models;

use App\Models\User;
use Modules\Client\Models\Installation;
use Modules\License\Models\Activation;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'installation_id',
    'activation_id',
    'event_type',
    'delta',
    'balance_before',
    'balance_after',
    'external_encounter_ref',
    'handling_note',
    'actor_id',
    'created_at',
])]
class BalanceLedger extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function activation(): BelongsTo
    {
        return $this->belongsTo(Activation::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
