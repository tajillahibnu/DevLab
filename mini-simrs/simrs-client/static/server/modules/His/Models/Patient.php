<?php

namespace Modules\His\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['mrn', 'nik', 'bpjs_number', 'name', 'birth_date', 'gender', 'phone', 'address'])]
class Patient extends Model
{
    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class);
    }
}
