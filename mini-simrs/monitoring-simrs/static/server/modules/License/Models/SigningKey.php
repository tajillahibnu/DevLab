<?php

namespace Modules\License\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['kid', 'algorithm', 'public_key_pem', 'private_key_encrypted', 'is_active', 'created_by'])]
#[Hidden(['private_key_encrypted'])]
class SigningKey extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
