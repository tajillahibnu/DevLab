<?php

namespace Modules\License\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\Package;
use Modules\Client\Models\Installation;

class Activation extends Model
{
    protected $fillable = [
        'activation_code',
        'order_id',
        'installation_id',
        'package_id',
        'signing_key_id',
        'sequence_no',
        'channel',
        'request_code_raw',
        'request_nonce',
        'reported_remaining_balance',
        'signed_payload',
        'claim_token_hash',
        'claim_token_encrypted',
        'status',
        'issued_by',
        'claimed_at',
        'revoked_at',
        'revoke_reason',
        'valid_from',
        'expires_at',
    ];

    protected $hidden = ['claim_token_hash', 'claim_token_encrypted'];

    protected function casts(): array
    {
        return [
            'claimed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'valid_from' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function signingKey(): BelongsTo
    {
        return $this->belongsTo(SigningKey::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
