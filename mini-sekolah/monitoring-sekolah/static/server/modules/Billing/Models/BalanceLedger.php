<?php

namespace Modules\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Client\Models\Installation;
use Modules\License\Models\Activation;

class BalanceLedger extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'installation_id',
        'activation_id',
        'event_type',
        'delta',
        'balance_before',
        'balance_after',
        'external_usage_ref',
        'handling_note',
        'actor_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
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
