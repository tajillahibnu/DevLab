<?php

namespace Modules\Template\Services;

use Illuminate\Support\Facades\Schema;

class ModuleRegistry
{
    public const BASE_ICONS = ['Folder', 'LayoutGrid', 'ShieldCheck'];

    /**
     * Discover all module manifests under modules/<Module>/Menu/module.php.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $paths = glob(base_path('modules/*/Menu/module.php')) ?: [];
        sort($paths);

        $manifests = [];
        foreach ($paths as $path) {
            $data = require $path;
            if (is_array($data) && isset($data['key'])) {
                $manifests[] = $data;
            }
        }

        return $manifests;
    }

    /**
     * Return only modules whose required tables are migrated (or that require no tables).
     *
     * @return list<array<string, mixed>>
     */
    public function active(): array
    {
        return array_values(array_filter($this->all(), function (array $manifest): bool {
            $required = $manifest['required_tables'] ?? [];
            foreach ($required as $table) {
                if (! Schema::hasTable($table)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @return list<string>
     */
    public function componentKeys(): array
    {
        $keys = [];
        foreach ($this->active() as $manifest) {
            foreach ($manifest['component_keys'] ?? [] as $key) {
                $keys[] = $key;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return list<string>
     */
    public function availableIcons(): array
    {
        $icons = self::BASE_ICONS;
        foreach ($this->active() as $manifest) {
            foreach ($manifest['icons'] ?? [] as $icon) {
                $icons[] = $icon;
            }
        }

        return array_values(array_unique($icons));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function categories(): array
    {
        $categories = [];
        foreach ($this->active() as $manifest) {
            foreach ($manifest['categories'] ?? [] as $catKey => $catMeta) {
                $categories[$catKey] = array_merge($catMeta, [
                    'module_key' => $categories[$catKey]['module_key'] ?? ($manifest['key'] ?? 'template'),
                ]);
            }
        }

        uasort($categories, fn (array $a, array $b) => ($a['order_num'] ?? 0) <=> ($b['order_num'] ?? 0));

        return $categories;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function menus(): array
    {
        $menus = [];
        foreach ($this->active() as $manifest) {
            $moduleKey = $manifest['key'] ?? 'template';
            $isSystem = (bool) ($manifest['is_system'] ?? false);
            foreach ($manifest['menus'] ?? [] as $menu) {
                $menus[] = array_merge($menu, [
                    'module_key' => $moduleKey,
                    'is_system' => $menu['is_system'] ?? $isSystem,
                ]);
            }
        }

        return $menus;
    }

    /**
     * @return array<string, array{module_key: string, component_key: ?string, description: string}>
     */
    public function permissionMetaMap(): array
    {
        $map = [];
        foreach ($this->active() as $manifest) {
            $moduleKey = $manifest['key'] ?? 'template';
            foreach ($manifest['permissions'] ?? [] as $perm) {
                $slug = $perm['slug'];
                $map[$slug] = [
                    'module_key' => $moduleKey,
                    'component_key' => $perm['component_key'] ?? null,
                    'description' => $perm['description'] ?? $slug,
                ];
            }
        }

        return $map;
    }
}
