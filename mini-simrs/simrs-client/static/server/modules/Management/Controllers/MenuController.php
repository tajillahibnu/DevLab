<?php

namespace Modules\Management\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\His\Services\ClinicalAuditService;
use Modules\Management\Models\Menu;
use Modules\Management\Services\RbacSyncService;

class MenuController extends Controller
{
    public function myMenus(Request $request, RbacSyncService $rbac): JsonResponse
    {
        return response()->json([
            'menus' => $rbac->resolveMenuTree($request->user()),
        ]);
    }

    public function index(RbacSyncService $rbac): JsonResponse
    {
        $menus = Menu::query()
            ->with('roles:id,name,slug')
            ->orderBy('order_num')
            ->orderBy('id')
            ->get()
            ->map(function (Menu $menu) {
                return [
                    'id' => $menu->id,
                    'label' => $menu->label,
                    'menu_type' => $menu->menu_type ?? 'item',
                    'subtitle' => $menu->subtitle,
                    'icon' => $menu->icon,
                    'tone' => $menu->tone,
                    'to' => $menu->to,
                    'parent_id' => $menu->parent_id,
                    'order_num' => $menu->order_num,
                    'component_key' => $menu->component_key,
                    'is_active' => $menu->is_active,
                    'role_ids' => $menu->roles->pluck('id')->values()->all(),
                ];
            });

        return response()->json([
            'menus' => $menus,
            'component_keys' => RbacSyncService::COMPONENT_KEYS,
            'icons' => RbacSyncService::AVAILABLE_ICONS,
            'tones' => RbacSyncService::AVAILABLE_TONES,
        ]);
    }

    public function store(Request $request, RbacSyncService $rbac, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'menu_type' => ['sometimes', Rule::in(['category', 'folder', 'item'])],
            'subtitle' => ['nullable', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:48'],
            'tone' => ['sometimes', Rule::in(RbacSyncService::AVAILABLE_TONES)],
            'to' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:menus,id'],
            'order_num' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'component_key' => ['nullable', Rule::in(RbacSyncService::COMPONENT_KEYS)],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);

        $menu = Menu::create([
            'label' => $data['label'],
            'menu_type' => $data['menu_type'] ?? 'item',
            'subtitle' => $data['subtitle'] ?? null,
            'icon' => $data['icon'] ?? 'Folder',
            'tone' => $data['tone'] ?? 'blue',
            'to' => $data['to'],
            'parent_id' => $data['parent_id'] ?? null,
            'order_num' => $data['order_num'] ?? 0,
            'component_key' => $data['component_key'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        if (isset($data['role_ids'])) {
            $menu->roles()->sync($data['role_ids']);
        }

        $audit->record($request->user(), 'rbac.menu_created', 'Menu', $menu->id, "Menambahkan menu {$menu->label}", null, $request);

        return response()->json(['menu' => $menu->load('roles:id,name,slug')], 201);
    }

    public function update(Request $request, Menu $menu, RbacSyncService $rbac, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'label' => ['sometimes', 'string', 'max:80'],
            'menu_type' => ['sometimes', Rule::in(['category', 'folder', 'item'])],
            'subtitle' => ['nullable', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:48'],
            'tone' => ['sometimes', Rule::in(RbacSyncService::AVAILABLE_TONES)],
            'to' => ['sometimes', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:menus,id'],
            'order_num' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'component_key' => ['nullable', Rule::in(RbacSyncService::COMPONENT_KEYS)],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);

        if (array_key_exists('parent_id', $data) && $rbac->wouldCreateCycle($menu->id, $data['parent_id'])) {
            throw ValidationException::withMessages([
                'parent_id' => ['Parent menu tidak valid karena membentuk siklus direktori.'],
            ]);
        }

        $roleIds = $data['role_ids'] ?? null;
        unset($data['role_ids']);

        $menu->update($data);
        if ($roleIds !== null) {
            $menu->roles()->sync($roleIds);
        }

        $audit->record($request->user(), 'rbac.menu_updated', 'Menu', $menu->id, "Memperbarui menu {$menu->label}", null, $request);

        return response()->json(['menu' => $menu->fresh('roles:id,name,slug')]);
    }

    public function destroy(Request $request, Menu $menu, ClinicalAuditService $audit): JsonResponse
    {
        if ($menu->component_key === 'management') {
            throw ValidationException::withMessages([
                'menu' => ['Menu Manajemen Menu & Role tidak dapat dihapus.'],
            ]);
        }

        $label = $menu->label;
        $menuId = $menu->id;
        $menu->delete();

        $audit->record($request->user(), 'rbac.menu_deleted', 'Menu', $menuId, "Menghapus menu {$label}", null, $request);

        return response()->json(['message' => 'Menu berhasil dihapus.']);
    }
}
