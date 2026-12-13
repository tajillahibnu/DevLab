<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolServiceCatalog extends Model
{
    protected $table = 'school_service_catalog';

    protected $fillable = [
        'code',
        'name',
        'category',
        'fee_idr',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
