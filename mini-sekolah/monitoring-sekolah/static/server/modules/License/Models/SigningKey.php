<?php

namespace Modules\License\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SigningKey extends Model
{
    protected $fillable = [
        'kid',
        'algorithm',
        'public_key_pem',
        'private_key_encrypted',
        'is_active',
        'created_by',
    ];

    protected $hidden = ['private_key_encrypted'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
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
