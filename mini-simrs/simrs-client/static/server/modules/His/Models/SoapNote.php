<?php

namespace Modules\His\Models;

use App\Models\User;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'encounter_id',
    'author_id',
    'subjective',
    'objective',
    'assessment',
    'plan',
    'vitals',
    'is_finalized',
    'finalized_at',
])]
class SoapNote extends Model
{
    protected function casts(): array
    {
        return [
            'vitals' => 'array',
            'is_finalized' => 'boolean',
            'finalized_at' => 'datetime',
        ];
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
