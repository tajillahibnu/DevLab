<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'insurer_type', 'default_claim_type', 'coverage_mode', 'coverage_value', 'is_active'])]
class Insurer extends Model
{
    protected function casts(): array
    {
        return [
            'coverage_value' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
