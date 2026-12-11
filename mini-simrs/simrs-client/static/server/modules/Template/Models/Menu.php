<?php

namespace Modules\Template\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    protected $fillable = [
        'module_key',
        'label',
        'menu_type',
        'subtitle',
        'icon',
        'tone',
        'to',
        'parent_id',
        'order_num',
        'component_key',
        'is_system',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'order_num' => 'integer',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('order_num')->orderBy('id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'menu_role');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(Permission::class, 'menu_id');
    }
}
