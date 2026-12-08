<?php

namespace Modules\His\Models;

use Modules\Hris\Models\Unit;
use Modules\Queue\Models\QueueChannel;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'code',
    'name',
    'category',
    'unit_id',
    'queue_channel_id',
    'facility_fee_idr',
    'doctor_fee_idr',
    'total_price_idr',
    'is_active',
])]
class ServiceCatalog extends Model
{
    protected $table = 'service_catalog';

    protected function casts(): array
    {
        return [
            'facility_fee_idr' => 'integer',
            'doctor_fee_idr' => 'integer',
            'total_price_idr' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function queueChannel(): BelongsTo
    {
        return $this->belongsTo(QueueChannel::class);
    }
}
