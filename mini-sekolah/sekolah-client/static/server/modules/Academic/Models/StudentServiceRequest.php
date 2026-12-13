<?php

namespace Modules\Academic\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentServiceRequest extends Model
{
    protected $fillable = [
        'request_code',
        'student_id',
        'service_catalog_id',
        'requested_by_user_id',
        'status',
        'result_note',
        'fee_idr',
        'completed_at',
    ];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(SchoolServiceCatalog::class, 'service_catalog_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
