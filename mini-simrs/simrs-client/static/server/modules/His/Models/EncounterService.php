<?php

namespace Modules\His\Models;

use Modules\Hris\Models\StaffProfile;
use Modules\Queue\Models\Queue;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'encounter_id',
    'service_id',
    'performed_by',
    'qty',
    'unit_price_idr',
    'line_total_idr',
    'status',
    'result_notes',
    'supporting_queue_id',
    'ordered_by',
    'completed_at',
])]
class EncounterService extends Model
{
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price_idr' => 'integer',
            'line_total_idr' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalog::class, 'service_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'performed_by');
    }

    public function supportingQueue(): BelongsTo
    {
        return $this->belongsTo(Queue::class, 'supporting_queue_id');
    }
}
