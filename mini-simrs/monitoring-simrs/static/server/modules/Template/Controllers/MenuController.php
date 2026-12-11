<?php

namespace Modules\Template\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Audit\Services\AuditService;
use Modules\Template\Models\Menu;
use Modules\Template\Services\RbacSyncService;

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
            ->map(fn (Menu $menu) => [
                'id' => $menu->id,
                'module_key' => $menu->module_key ?? 'template',
                'label' => $menu->label,
                'menu_type' => $menu->menu_type ?? 'item',
                'subtitle' => $menu->subtitle,
                'icon' => $menu->icon,
                'tone' => $menu->tone,
                'to' => $menu->to,
                'parent_id' => $menu->parent_id,
                'order_num' => $menu->order_num,
                'component_key' => $menu->component_key,
                'is_system' => (bool) $menu->is_system,
                'is_active' => $menu->is_active,
                'role_ids' => $menu->roles->pluck('id')->values()->all(),
            ]);

        return response()->json([
            'menus' => $menus,
            'component_keys' => $rbac->componentKeys(),
            'icons' => $rbac->availableIcons(),
            'tones' => RbacSyncService::AVAILABLE_TONES,
        ]);
    }

    public function store(Request $request, RbacSyncService $rbac, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'module_key' => ['sometimes', 'string', 'max:48'],
            'label' => ['required', 'string', 'max:80'],
            'menu_type' => ['sometimes', Rule::in(['category', 'folder', 'item'])],
            'subtitle' => ['nullable', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:48'],
            'tone' => ['sometimes', Rule::in(RbacSyncService::AVAILABLE_TONES)],
            'to' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:menus,id'],
            'order_num' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'component_key' => ['nullable', Rule::in($rbac->componentKeys())],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);

        $menu = Menu::create([
            'module_key' => $data['module_key'] ?? 'template',
            'label' => $data['label'],
            'menu_type' => $data['menu_type'] ?? 'item',
            'subtitle' => $data['subtitle'] ?? null,
            'icon' => $data['icon'] ?? 'Folder',
            'tone' => $data['tone'] ?? 'blue',
            'to' => $data['to'],
            'parent_id' => $data['parent_id'] ?? null,
            'order_num' => $data['order_num'] ?? 0,
            'component_key' => $data['component_key'] ?? null,
            'is_system' => false,
            'is_active' => $data['is_active'] ?? true,
        ]);

        if (isset($data['role_ids'])) {
            $menu->roles()->sync($data['role_ids']);
        }

        $audit->record($request->user(), 'rbac.menu_created', 'Menu', $menu->id, "Menambahkan menu {$menu->label}", null, $request);

        return response()->json(['menu' => $menu->load('roles:id,name,slug')], 201);
    }

    public function update(Request $request, Menu $menu, RbacSyncService $rbac, AuditService $audit): JsonResponse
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
            'component_key' => ['nullable', Rule::in($rbac->componentKeys())],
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

    public function destroy(Request $request, Menu $menu, AuditService $audit): JsonResponse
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
