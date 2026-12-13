<?php

namespace Modules\Template\Services;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\Support\SchoolRbac;
use Modules\Template\Models\Menu;
use Modules\Template\Models\Permission;
use Modules\Template\Models\Role;

class RbacSyncService
{
    public const AVAILABLE_TONES = ['blue', 'mint', 'lavender', 'pink', 'yellow', 'peach'];

    public function __construct(
        private readonly ModuleRegistry $registry
    ) {}

    public function componentKeys(): array
    {
        return $this->registry->componentKeys();
    }

    public function availableIcons(): array
    {
        return $this->registry->availableIcons();
    }

    public function tablesReady(): bool
    {
        return Schema::hasTable('roles') && Schema::hasTable('menus') && Schema::hasTable('permissions');
    }

    public function ensureDefaultsSeeded(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $roleModels = $this->syncRoles();
        $this->syncMenusAndPermissions($roleModels);
    }

    /**
     * @return array<string, Role>
     */
    public function syncRoles(): array
    {
        if (! $this->tablesReady()) {
            return [];
        }

        $roleModels = [];
        foreach (SchoolRbac::roles() as $slug => $meta) {
            $roleModels[$slug] = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $meta['label'],
                    'scope' => $meta['scope'],
                    'description' => $meta['description'],
                    'is_active' => true,
                    'is_system' => in_array($slug, [SchoolRbac::ROLE_SUPERADMIN, SchoolRbac::ROLE_KEPALA_SEKOLAH, SchoolRbac::ROLE_ADMIN_TU], true),
                ]
            );
        }

        return $roleModels;
    }

    /**
     * @param  array<string, Role>|null  $roleModels
     */
    public function syncMenusAndPermissions(?array $roleModels = null): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $roleModels ??= Role::all()->keyBy('slug')->all();

        $categoryModels = [];
        foreach ($this->registry->categories() as $key => $cat) {
            $categoryModels[$key] = Menu::updateOrCreate(
                ['to' => $cat['to']],
                [
                    'module_key' => $cat['module_key'] ?? 'template',
                    'label' => $cat['label'],
                    'menu_type' => 'category',
                    'tone' => $cat['tone'] ?? 'blue',
                    'order_num' => $cat['order_num'] ?? 0,
                    'component_key' => null,
                    'is_system' => (bool) ($cat['is_system'] ?? false),
                    'is_active' => true,
                ]
            );
        }

        $menuByComponent = [];
        foreach ($this->registry->menus() as $item) {
            $parentId = isset($item['category']) ? ($categoryModels[$item['category']]->id ?? null) : null;
            $menu = Menu::firstOrCreate(
                ['to' => $item['to']],
                [
                    'module_key' => $item['module_key'] ?? 'template',
                    'label' => $item['label'],
                    'menu_type' => $item['menu_type'] ?? 'item',
                    'subtitle' => $item['subtitle'] ?? null,
                    'icon' => $item['icon'] ?? 'Folder',
                    'tone' => $item['tone'] ?? 'blue',
                    'parent_id' => $parentId,
                    'order_num' => $item['order_num'] ?? 0,
                    'component_key' => $item['component_key'] ?? null,
                    'is_system' => (bool) ($item['is_system'] ?? false),
                    'is_active' => true,
                ]
            );
            if ($item['component_key'] ?? null) {
                $menuByComponent[$item['component_key']] = $menu;
            }

            if ($menu->roles()->count() === 0) {
                $ids = collect($item['roles'] ?? [])
                    ->map(fn (string $slug) => $roleModels[$slug]->id ?? null)
                    ->filter()
                    ->values()
                    ->all();
                $menu->roles()->sync($ids);
            }
        }

        $permMetaMap = $this->registry->permissionMetaMap();
        $permModels = [];
        foreach ($permMetaMap as $slug => $meta) {
            $menuKey = $meta['component_key'] ?? null;
            $permModels[$slug] = Permission::firstOrCreate(
                ['slug' => $slug],
                [
                    'module_key' => $meta['module_key'],
                    'menu_id' => $menuKey && isset($menuByComponent[$menuKey]) ? $menuByComponent[$menuKey]->id : null,
                    'name' => $slug,
                    'description' => $meta['description'],
                ]
            );
        }

        foreach (SchoolRbac::PERMISSIONS as $slug => $desc) {
            if (! isset($permModels[$slug])) {
                $permModels[$slug] = Permission::firstOrCreate(
                    ['slug' => $slug],
                    [
                        'module_key' => 'template',
                        'menu_id' => null,
                        'name' => $slug,
                        'description' => $desc,
                    ]
                );
            }
        }

        foreach (SchoolRbac::roles() as $slug => $meta) {
            $role = $roleModels[$slug] ?? null;
            if ($role && $role->permissions()->count() === 0) {
                $pIds = collect($meta['permissions'])
                    ->map(fn (string $p) => $permModels[$p]->id ?? null)
                    ->filter()
                    ->values()
                    ->all();
                $role->permissions()->sync($pIds);
            }
        }
    }

    public function syncUserDefaultRole(User $user): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $role = Role::where('slug', $user->role)->first();
        if (! $role) {
            return;
        }

        if (! $user->roles()->where('roles.id', $role->id)->exists()) {
            $hasAny = $user->roles()->exists();
            $user->roles()->attach($role->id, ['is_primary' => ! $hasAny]);
        }

        if ($user->role === SchoolRbac::ROLE_SUPERADMIN) {
            $allRoles = Role::where('is_active', true)->pluck('id');
            foreach ($allRoles as $rid) {
                if (! $user->roles()->where('roles.id', $rid)->exists()) {
                    $user->roles()->attach($rid, ['is_primary' => ((int) $rid === (int) $role->id)]);
                }
            }
        }

        if (! $user->active_role_id) {
            $user->forceFill(['active_role_id' => $role->id])->saveQuietly();
        }
    }

    public function resolveActiveRole(User $user): ?Role
    {
        if (! $this->tablesReady()) {
            return null;
        }

        if ($user->active_role_id) {
            $active = Role::where('id', $user->active_role_id)->where('is_active', true)->first();
            if ($active) {
                return $active;
            }
        }

        $primary = $user->roles()->where('is_active', true)->orderByDesc('role_user.is_primary')->first();
        if ($primary) {
            return $primary;
        }

        return Role::where('slug', $user->role)->where('is_active', true)->first();
    }

    /**
     * @return list<array{id: int, name: string, slug: string, is_primary: bool}>
     */
    public function resolveUserRoles(User $user): array
    {
        if (! $this->tablesReady()) {
            return [];
        }

        $assigned = $user->roles()
            ->where('is_active', true)
            ->orderByDesc('role_user.is_primary')
            ->orderBy('roles.id')
            ->get();

        $isSuperadmin = $user->role === SchoolRbac::ROLE_SUPERADMIN
            || $assigned->contains(fn (Role $r) => $r->slug === SchoolRbac::ROLE_SUPERADMIN);

        if ($isSuperadmin) {
            $primaryId = $assigned->firstWhere('pivot.is_primary', true)?->id
                ?? Role::where('slug', SchoolRbac::ROLE_SUPERADMIN)->value('id');

            return Role::query()
                ->where('is_active', true)
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) ($primaryId ?? 0)])
                ->orderBy('id')
                ->get()
                ->map(fn (Role $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'slug' => $r->slug,
                    'is_primary' => ((int) $r->id === (int) ($primaryId ?? 0)),
                ])
                ->values()
                ->all();
        }

        if ($assigned->isEmpty() && $user->role) {
            $fallback = Role::where('slug', $user->role)->where('is_active', true)->first();
            if ($fallback) {
                return [[
                    'id' => $fallback->id,
                    'name' => $fallback->name,
                    'slug' => $fallback->slug,
                    'is_primary' => true,
                ]];
            }
        }

        return $assigned->map(fn (Role $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'slug' => $r->slug,
            'is_primary' => (bool) $r->pivot?->is_primary,
        ])->values()->all();
    }

    /**
     * @return list<string>
     */
    public function resolvePermissions(User $user): array
    {
        $activeRole = $this->resolveActiveRole($user);
        $activeSlug = $activeRole?->slug ?? $user->role;

        if ($activeSlug === SchoolRbac::ROLE_SUPERADMIN) {
            if ($this->tablesReady()) {
                return array_values(array_unique(array_merge(
                    array_keys(SchoolRbac::PERMISSIONS),
                    Permission::pluck('slug')->all()
                )));
            }

            return array_keys(SchoolRbac::PERMISSIONS);
        }

        if ($activeRole) {
            $dbPerms = $activeRole->permissions()->pluck('slug')->all();
            if ($dbPerms !== []) {
                return array_values($dbPerms);
            }
        }

        return SchoolRbac::permissionsFor($activeSlug);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function resolveMenuTree(User $user): array
    {
        if (! $this->tablesReady()) {
            return [];
        }

        $activeRole = $this->resolveActiveRole($user);
        $activeSlug = $activeRole?->slug ?? $user->role;

        $allActive = Menu::query()
            ->where('is_active', true)
            ->orderBy('order_num')
            ->orderBy('id')
            ->get();

        if ($activeSlug === SchoolRbac::ROLE_SUPERADMIN) {
            $allowedIds = $allActive->pluck('id')->all();
        } elseif ($activeRole) {
            $directIds = $activeRole->menus()->where('menus.is_active', true)->pluck('menus.id')->all();
            $allowedSet = array_flip($directIds);

            $byId = $allActive->keyBy('id');
            foreach ($directIds as $id) {
                $cursor = $byId->get($id);
                while ($cursor && $cursor->parent_id) {
                    $allowedSet[$cursor->parent_id] = true;
                    $cursor = $byId->get($cursor->parent_id);
                }
            }
            $allowedIds = array_keys($allowedSet);
        } else {
            $allowedIds = [];
        }

        $allowedMap = array_flip($allowedIds);
        $visible = $allActive->filter(fn (Menu $m) => isset($allowedMap[$m->id]))->values();
        $tree = $this->buildTree($visible, null);

        return array_values(array_filter(
            $tree,
            fn (array $node) => $node['menu_type'] !== 'category' || count($node['children']) > 0
        ));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Menu>  $items
     * @return list<array<string, mixed>>
     */
    private function buildTree($items, ?int $parentId): array
    {
        $branch = [];
        foreach ($items as $item) {
            if ($item->parent_id !== $parentId) {
                continue;
            }
            $children = $this->buildTree($items, $item->id);
            $branch[] = [
                'id' => $item->id,
                'label' => $item->label,
                'menu_type' => $item->menu_type ?? 'item',
                'subtitle' => $item->subtitle,
                'icon' => $item->icon,
                'tone' => $item->tone,
                'to' => $item->to,
                'parent_id' => $item->parent_id,
                'order_num' => $item->order_num,
                'component_key' => $item->component_key,
                'children' => $children,
            ];
        }

        return $branch;
    }

    public function wouldCreateCycle(int $menuId, ?int $newParentId): bool
    {
        if ($newParentId === null) {
            return false;
        }
        if ($newParentId === $menuId) {
            return true;
        }

        $cursorId = $newParentId;
        $visited = [$menuId => true];
        while ($cursorId !== null) {
            if (isset($visited[$cursorId])) {
                return true;
            }
            $visited[$cursorId] = true;
            $cursorId = Menu::whereKey($cursorId)->value('parent_id');
        }

        return false;
    }
}
