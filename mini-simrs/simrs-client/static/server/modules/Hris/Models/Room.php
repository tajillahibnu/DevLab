<?php

namespace Modules\Hris\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'floor_label', 'room_type', 'is_active'])]
class Room extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
