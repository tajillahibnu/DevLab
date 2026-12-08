<?php

namespace Modules\License\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_type', 'idempotency_key', 'payload', 'status', 'attempts', 'last_error', 'synced_at'])]
class SyncOutbox extends Model
{
    protected $table = 'sync_outbox';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
