<?php

namespace Modules\Hris\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'unit_type', 'queue_prefix', 'floor_label', 'is_active'])]
class Unit extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function staff(): HasMany
    {
        return $this->hasMany(StaffProfile::class);
    }
}
