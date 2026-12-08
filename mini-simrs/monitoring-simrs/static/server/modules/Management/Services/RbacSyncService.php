<?php

namespace Modules\Management\Services;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\Support\Rbac;
use Modules\Management\Models\Menu;
use Modules\Management\Models\Permission;
use Modules\Management\Models\Role;

class RbacSyncService
{
    public const COMPONENT_KEYS = [
        'overview',
        'clients',
        'orders',
        'activations',
        'users',
        'audit-logs',
        'management',
    ];

    public const AVAILABLE_ICONS = [
        'LayoutDashboard',
        'Building2',
        'ShoppingBag',
        'KeyRound',
        'Users',
        'ScrollText',
        'ShieldCheck',
        'Folder',
        'LayoutGrid',
    ];

    public const AVAILABLE_TONES = ['blue', 'mint', 'lavender', 'pink', 'yellow', 'peach'];

    public function tablesReady(): bool
    {
        return Schema::hasTable('roles') && Schema::hasTable('menus') && Schema::hasTable('permissions');
    }

    public function ensureDefaultsSeeded(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $roleModels = [];
        foreach (Rbac::roles() as $slug => $meta) {
            $roleModels[$slug] = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $meta['label'],
                    'scope' => $meta['scope'],
                    'description' => $meta['description'],
                    'is_active' => true,
                    'is_system' => in_array($slug, [Rbac::ROLE_SUPERADMIN, Rbac::ROLE_OWNER, Rbac::ROLE_ADMIN], true),
                ]
            );
        }

        $categories = [
            'klien' => ['label' => 'Ringkasan & Klien', 'to' => '#cat-klien', 'order_num' => 10, 'tone' => 'blue'],
            'komersial' => ['label' => 'Komersial & Lisensi', 'to' => '#cat-komersial', 'order_num' => 20, 'tone' => 'mint'],
            'sistem' => ['label' => 'Sistem & Akses', 'to' => '#cat-sistem', 'order_num' => 30, 'tone' => 'lavender'],
        ];

        $categoryModels = [];
        foreach ($categories as $key => $cat) {
            $categoryModels[$key] = Menu::updateOrCreate(
                ['to' => $cat['to']],
                [
                    'label' => $cat['label'],
                    'menu_type' => 'category',
                    'tone' => $cat['tone'],
                    'order_num' => $cat['order_num'],
                    'component_key' => null,
                    'is_active' => true,
                ]
            );
        }

        $allRoles = array_keys(Rbac::roles());
        $defaultMenus = [
            ['label' => 'Ringkasan Operasional', 'subtitle' => 'KPI instalasi & aktivitas', 'icon' => 'LayoutDashboard', 'tone' => 'blue', 'to' => '/overview', 'category' => 'klien', 'order_num' => 10, 'component_key' => 'overview', 'roles' => $allRoles],
            ['label' => 'Klinik, RS & Instalasi', 'subtitle' => 'Organisasi & server klien', 'icon' => 'Building2', 'tone' => 'mint', 'to' => '/clients', 'category' => 'klien', 'order_num' => 20, 'component_key' => 'clients', 'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'hardware', 'teknisi', 'client']],
            ['label' => 'Paket & Verifikasi Order', 'subtitle' => 'Order & pembayaran klien', 'icon' => 'ShoppingBag', 'tone' => 'yellow', 'to' => '/orders', 'category' => 'komersial', 'order_num' => 10, 'component_key' => 'orders', 'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'teknisi', 'client']],
            ['label' => 'Aktivasi, Saldo & Kunci', 'subtitle' => 'Token aktivasi & signing keys', 'icon' => 'KeyRound', 'tone' => 'peach', 'to' => '/activations', 'category' => 'komersial', 'order_num' => 20, 'component_key' => 'activations', 'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'teknisi', 'client']],
            ['label' => 'Pengguna & RBAC', 'subtitle' => 'Operator & matriks izin', 'icon' => 'Users', 'tone' => 'lavender', 'to' => '/users', 'category' => 'sistem', 'order_num' => 10, 'component_key' => 'users', 'roles' => ['superadmin', 'owner', 'admin']],
            ['label' => 'Audit Log Sistem', 'subtitle' => 'Jejak aktivitas operator', 'icon' => 'ScrollText', 'tone' => 'pink', 'to' => '/audit-logs', 'category' => 'sistem', 'order_num' => 20, 'component_key' => 'audit-logs', 'roles' => ['superadmin', 'owner', 'admin', 'finance', 'software']],
            ['label' => 'Manajemen Menu & Role', 'subtitle' => 'Direktori menu, role & multi-role', 'icon' => 'ShieldCheck', 'tone' => 'lavender', 'to' => '/manajemen-akses', 'category' => 'sistem', 'order_num' => 30, 'component_key' => 'management', 'roles' => ['superadmin']],
        ];

        $menuByComponent = [];
        foreach ($defaultMenus as $item) {
            $parentId = $categoryModels[$item['category']]->id ?? null;
            $menu = Menu::firstOrCreate(
                ['to' => $item['to']],
                [
                    'label' => $item['label'],
                    'menu_type' => 'item',
                    'subtitle' => $item['subtitle'],
                    'icon' => $item['icon'],
                    'tone' => $item['tone'],
                    'parent_id' => $parentId,
                    'order_num' => $item['order_num'],
                    'component_key' => $item['component_key'],
                    'is_active' => true,
                ]
            );
            $menuByComponent[$item['component_key']] = $menu;

            if ($menu->roles()->count() === 0) {
                $ids = collect($item['roles'])
                    ->map(fn (string $slug) => $roleModels[$slug]->id ?? null)
                    ->filter()
                    ->values()
                    ->all();
                $menu->roles()->sync($ids);
            }
        }

        $permToMenu = [
            'rbac.manage' => 'management',
            'dashboard.view' => 'overview',
            'users.view' => 'users',
            'users.manage' => 'users',
            'organizations.view' => 'clients',
            'organizations.manage' => 'clients',
            'installations.view' => 'clients',
            'installations.manage' => 'clients',
            'installations.hardware' => 'clients',
            'packages.view' => 'orders',
            'packages.manage' => 'orders',
            'orders.view' => 'orders',
            'orders.create' => 'orders',
            'orders.verify' => 'orders',
            'activations.view' => 'activations',
            'activations.issue' => 'activations',
            'activations.revoke' => 'activations',
            'activations.claim_own' => 'activations',
            'ledgers.view' => 'activations',
            'signing_keys.view' => 'activations',
            'signing_keys.rotate' => 'activations',
            'audit_logs.view' => 'audit-logs',
        ];

        $permModels = [];
        foreach (Rbac::PERMISSIONS as $slug => $desc) {
            $menuKey = $permToMenu[$slug] ?? null;
            $permModels[$slug] = Permission::firstOrCreate(
                ['slug' => $slug],
                [
                    'menu_id' => $menuKey && isset($menuByComponent[$menuKey]) ? $menuByComponent[$menuKey]->id : null,
                    'name' => $slug,
                    'description' => $desc,
                ]
            );
        }

        foreach (Rbac::roles() as $slug => $meta) {
            $role = $roleModels[$slug];
            if ($role->permissions()->count() === 0) {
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

        if ($activeSlug === Rbac::ROLE_SUPERADMIN) {
            if ($this->tablesReady()) {
                return array_values(array_unique(array_merge(
                    array_keys(Rbac::PERMISSIONS),
                    Permission::pluck('slug')->all()
                )));
            }

            return array_keys(Rbac::PERMISSIONS);
        }

        if ($activeRole) {
            $dbPerms = $activeRole->permissions()->pluck('slug')->all();
            if ($dbPerms !== []) {
                return array_values($dbPerms);
            }
        }

        return Rbac::permissionsFor($activeSlug);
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

        if ($activeSlug === Rbac::ROLE_SUPERADMIN) {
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
