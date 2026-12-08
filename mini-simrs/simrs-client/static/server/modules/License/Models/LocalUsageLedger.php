<?php

namespace Modules\License\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['encounter_id', 'event_type', 'delta', 'balance_before', 'balance_after', 'note', 'created_at'])]
class LocalUsageLedger extends Model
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
}
