<?php

namespace Modules\Management\Services;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\Support\HospitalRbac;
use Modules\Management\Models\Menu;
use Modules\Management\Models\Permission;
use Modules\Management\Models\Role;

class RbacSyncService
{
    public const COMPONENT_KEYS = [
        'antrian',
        'rawat-jalan',
        'layanan',
        'farmasi',
        'inventaris',
        'billing',
        'hris',
        'lisensi',
        'management',
    ];

    public const AVAILABLE_ICONS = [
        'CalendarClock',
        'Stethoscope',
        'Activity',
        'Pill',
        'Package',
        'CreditCard',
        'Users',
        'KeyRound',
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

        // 1. Seed Roles
        $roleModels = [];
        foreach (HospitalRbac::roles() as $slug => $meta) {
            $roleModels[$slug] = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $meta['label'],
                    'is_active' => true,
                    'is_system' => in_array($slug, [HospitalRbac::ROLE_SUPER_ADMIN, HospitalRbac::ROLE_ADMIN_RS], true),
                ]
            );
        }

        // 2. Seed Default Categories & Menus
        $categories = [
            'klinis' => ['label' => 'Pelayanan Klinis', 'to' => '#cat-klinis', 'order_num' => 10, 'tone' => 'blue'],
            'farmasi' => ['label' => 'Farmasi & Logistik', 'to' => '#cat-farmasi', 'order_num' => 20, 'tone' => 'mint'],
            'operasional' => ['label' => 'Operasional & Keuangan', 'to' => '#cat-operasional', 'order_num' => 30, 'tone' => 'peach'],
            'sistem' => ['label' => 'Sistem & Akses', 'to' => '#cat-sistem', 'order_num' => 40, 'tone' => 'lavender'],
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

        $defaultMenus = [
            ['label' => 'Antrian & Reservasi', 'subtitle' => 'Antrean multi-layanan & kiosk', 'icon' => 'CalendarClock', 'tone' => 'yellow', 'to' => '/antrian', 'category' => 'klinis', 'order_num' => 10, 'component_key' => 'antrian', 'roles' => ['superadmin', 'admin_rs', 'pendaftaran', 'perawat']],
            ['label' => 'Rawat Jalan & SOAP', 'subtitle' => 'Asesmen awal & pemeriksaan dokter', 'icon' => 'Stethoscope', 'tone' => 'blue', 'to' => '/rawat-jalan', 'category' => 'klinis', 'order_num' => 20, 'component_key' => 'rawat-jalan', 'roles' => ['superadmin', 'admin_rs', 'pendaftaran', 'perawat', 'dokter', 'farmasi', 'kasir', 'hrd']],
            ['label' => 'Master Layanan', 'subtitle' => 'Tindakan & penunjang medis', 'icon' => 'Activity', 'tone' => 'peach', 'to' => '/layanan', 'category' => 'klinis', 'order_num' => 30, 'component_key' => 'layanan', 'roles' => ['superadmin', 'admin_rs', 'dokter', 'perawat']],
            ['label' => 'Farmasi & Telaah', 'subtitle' => 'Resep, racikan & penyerahan obat', 'icon' => 'Pill', 'tone' => 'mint', 'to' => '/farmasi', 'category' => 'farmasi', 'order_num' => 10, 'component_key' => 'farmasi', 'roles' => ['superadmin', 'admin_rs', 'dokter', 'farmasi']],
            ['label' => 'Inventaris & Batch', 'subtitle' => 'Stok obat, batch & kedaluwarsa', 'icon' => 'Package', 'tone' => 'mint', 'to' => '/inventaris', 'category' => 'farmasi', 'order_num' => 20, 'component_key' => 'inventaris', 'roles' => ['superadmin', 'admin_rs', 'farmasi', 'gudang']],
            ['label' => 'Billing & Asuransi', 'subtitle' => 'Tagihan, pembayaran & klaim', 'icon' => 'CreditCard', 'tone' => 'peach', 'to' => '/billing', 'category' => 'operasional', 'order_num' => 10, 'component_key' => 'billing', 'roles' => ['superadmin', 'admin_rs', 'kasir']],
            ['label' => 'HRIS & Penjadwalan', 'subtitle' => 'Unit, pegawai, jadwal & akun', 'icon' => 'Users', 'tone' => 'lavender', 'to' => '/hris', 'category' => 'operasional', 'order_num' => 20, 'component_key' => 'hris', 'roles' => ['superadmin', 'admin_rs', 'hrd']],
            ['label' => 'Aktivasi & Lisensi', 'subtitle' => 'Lisensi & status Print Gate', 'icon' => 'KeyRound', 'tone' => 'pink', 'to' => '/lisensi', 'category' => 'sistem', 'order_num' => 10, 'component_key' => 'lisensi', 'roles' => ['superadmin', 'admin_rs']],
            ['label' => 'Manajemen Menu & Role', 'subtitle' => 'Direktori menu, role & hak akses', 'icon' => 'ShieldCheck', 'tone' => 'lavender', 'to' => '/manajemen-akses', 'category' => 'sistem', 'order_num' => 20, 'component_key' => 'management', 'roles' => ['superadmin']],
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
            if ($menu->parent_id === null && $parentId !== null) {
                $menu->update(['parent_id' => $parentId, 'order_num' => $item['order_num']]);
            }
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

        // 3. Seed Permissions & link to Menus
        $permToMenu = [
            'rbac.manage' => 'management',
            'license.manage' => 'lisensi',
            'queue.manage' => 'antrian',
            'patients.manage' => 'rawat-jalan',
            'rajal.view' => 'rawat-jalan',
            'rajal.soap' => 'rawat-jalan',
            'pharmacy.dispense' => 'farmasi',
            'inventory.manage' => 'inventaris',
            'billing.manage' => 'billing',
            'hris.manage' => 'hris',
            'print.execute' => 'lisensi',
        ];

        $permModels = [];
        foreach (HospitalRbac::PERMISSIONS as $slug => $desc) {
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

        // 4. Attach default permissions to roles if role has no permissions yet
        foreach (HospitalRbac::roles() as $slug => $meta) {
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

        if ($activeSlug === HospitalRbac::ROLE_SUPER_ADMIN) {
            if ($this->tablesReady()) {
                return array_values(array_unique(array_merge(
                    array_keys(HospitalRbac::PERMISSIONS),
                    Permission::pluck('slug')->all()
                )));
            }

            return array_keys(HospitalRbac::PERMISSIONS);
        }

        if ($activeRole) {
            $dbPerms = $activeRole->permissions()->pluck('slug')->all();
            if ($dbPerms !== []) {
                return array_values($dbPerms);
            }
        }

        return HospitalRbac::permissionsFor($activeSlug);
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

        if ($activeSlug === HospitalRbac::ROLE_SUPER_ADMIN) {
            $allowedIds = $allActive->pluck('id')->all();
        } elseif ($activeRole) {
            $directIds = $activeRole->menus()->where('menus.is_active', true)->pluck('menus.id')->all();
            $allowedSet = array_flip($directIds);

            // Include active parent folders of any allowed child so hierarchy never orphans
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

        // Hide empty category headers so restricted roles never see empty sections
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
