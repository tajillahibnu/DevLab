<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { ChevronDown, ChevronRight, FolderTree, Pencil, Plus, RefreshCw, ShieldCheck, Trash2, Users } from 'lucide-vue-next';
import {
  AppButton,
  AppDataTable,
  AppRowMenu,
  AppTableWidgetMenu,
  AppTabs,
  type AppRowMenuItem,
  type AppTabItem,
} from '@/components/ui';
import { apiFetch, fetchMe, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';
import { resolveMenuIcon } from '@/lib/menuIcons';
import MenuFormModal from '../components/MenuFormModal.vue';
import { type MenuTreeNode } from '../components/MenuTreeBranch.vue';
import RoleFormModal from '../components/RoleFormModal.vue';
import UserMultiRoleModal from '../components/UserMultiRoleModal.vue';

const activeTab = ref<'menus' | 'roles' | 'users'>('menus');
const expandedIds = ref<Set<string | number>>(new Set());
const searchQuery = useHeaderSearch({
  placeholder: () => {
    if (activeTab.value === 'menus') return 'Cari nama menu, route, atau modul...';
    if (activeTab.value === 'roles') return 'Cari nama role, slug, atau deskripsi...';
    return 'Cari nama staf, username, email, atau role...';
  },
  scopeKey: () => activeTab.value,
});

const mgmtTabs = computed<AppTabItem[]>(() => [
  { value: 'menus', label: 'Menu & Direktori', icon: FolderTree, count: filteredMenusCount.value },
  { value: 'roles', label: 'Role & Permission', icon: ShieldCheck, count: filteredRoles.value.length },
  { value: 'users', label: 'Multi-Role Pengguna', icon: Users, count: filteredUsers.value.length },
]);
const loading = ref(false);
const error = ref('');
const notice = ref('');

useHeaderWidgets(() => [
  {
    id: 'rbac-menus',
    label: 'DIREKTORI MENU',
    value: menus.value.length,
    meta: 'Struktur navigasi & kategori',
    tone: 'blue',
    icon: FolderTree,
  },
  {
    id: 'rbac-roles',
    label: 'ROLE & HAK AKSES',
    value: roles.value.length,
    meta: `${roles.value.filter((r) => r.is_active).length} role aktif`,
    tone: 'mint',
    icon: ShieldCheck,
  },
  {
    id: 'rbac-users',
    label: 'PENGGUNA TERDAFTAR',
    value: users.value.length,
    meta: 'Multi-role & role default login',
    tone: 'lavender',
    icon: Users,
  },
]);

const menus = ref<any[]>([]);
const componentKeys = ref<string[]>([]);
const icons = ref<string[]>([]);
const tones = ref<string[]>([]);

const roles = ref<any[]>([]);
const permissions = ref<any[]>([]);
const users = ref<any[]>([]);

const menuModalOpen = ref(false);
const editingMenu = ref<any | null>(null);
const presetParentId = ref<number | null>(null);

const roleModalOpen = ref(false);
const editingRole = ref<any | null>(null);

const userRoleModalOpen = ref(false);
const editingUser = ref<any | null>(null);

const menuTree = computed<MenuTreeNode[]>(() => {
  const q = activeTab.value === 'menus' ? searchQuery.value.trim().toLowerCase() : '';
  const list = [...menus.value].sort((a, b) => (a.order_num ?? 0) - (b.order_num ?? 0) || a.id - b.id);
  if (q) {
    return list
      .filter((m) =>
        [m.label, m.subtitle, m.to, m.component_key, m.module_key, m.menu_type]
          .filter(Boolean)
          .some((v) => String(v).toLowerCase().includes(q)),
      )
      .map((m) => ({ ...m, children: [] }));
  }

  const byId = new Map<number, MenuTreeNode>();
  for (const item of list) {
    byId.set(item.id, { ...item, children: [] });
  }

  const roots: MenuTreeNode[] = [];
  for (const item of list) {
    const node = byId.get(item.id)!;
    if (item.parent_id && byId.has(item.parent_id)) {
      byId.get(item.parent_id)!.children.push(node);
    } else {
      roots.push(node);
    }
  }
  return roots;
});

const filteredMenusCount = computed(() => {
  const q = activeTab.value === 'menus' ? searchQuery.value.trim().toLowerCase() : '';
  return q ? menuTree.value.length : menus.value.length;
});

const filteredRoles = computed(() => {
  const q = activeTab.value === 'roles' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return roles.value;
  return roles.value.filter((r) =>
    [r.name, r.slug, r.description].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredUsers = computed(() => {
  const q = activeTab.value === 'users' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return users.value;
  return users.value.filter((u) =>
    [u.name, u.username, u.email, u.role].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)),
  );
});

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const [menuRes, roleRes] = await Promise.all([
      apiFetch('/api/management/menus'),
      apiFetch('/api/management/roles'),
    ]);
    menus.value = menuRes.menus || [];
    componentKeys.value = menuRes.component_keys || [];
    icons.value = menuRes.icons || [];
    tones.value = menuRes.tones || [];
    roles.value = roleRes.roles || [];
    permissions.value = roleRes.permissions || [];
    users.value = roleRes.users || [];
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

function menuRowActions(node: MenuTreeNode): AppRowMenuItem[] {
  const actions: AppRowMenuItem[] = [
    { id: 'add', label: 'Tambah Sub-menu', icon: Plus, onClick: () => openMenuModal(undefined, node.id) },
    { id: 'edit', label: 'Edit Menu', icon: Pencil, onClick: () => openMenuModal(node) },
  ];
  if (!node.is_system && node.component_key !== 'management') {
    actions.push({ id: 'delete', label: 'Hapus Menu', icon: Trash2, danger: true, onClick: () => deleteMenu(node) });
  }
  return actions;
}

function roleRowActions(r: any): AppRowMenuItem[] {
  return [
    { id: 'access', label: 'Atur Akses Role', icon: ShieldCheck, onClick: () => openRoleModal(r) },
  ];
}

function userRowActions(u: any): AppRowMenuItem[] {
  return [
    { id: 'multi-role', label: 'Atur Multi-Role', icon: Users, onClick: () => openUserRoleModal(u) },
  ];
}

function openMenuModal(menu?: any, parentId?: number | null) {
  error.value = '';
  editingMenu.value = menu ?? null;
  presetParentId.value = parentId ?? null;
  menuModalOpen.value = true;
}

function openRoleModal(role?: any) {
  error.value = '';
  editingRole.value = role ?? null;
  roleModalOpen.value = true;
}

function openUserRoleModal(user: any) {
  error.value = '';
  editingUser.value = user;
  userRoleModalOpen.value = true;
}

async function handleSaved(message: string) {
  notice.value = message;
  await Promise.all([loadAll(), fetchMe(true)]);
}

async function deleteMenu(menu: any) {
  error.value = '';
  try {
    await apiFetch(`/api/management/menus/${menu.id}`, { method: 'DELETE' });
    notice.value = `Menu "${menu.label}" dihapus.`;
    await Promise.all([loadAll(), fetchMe(true)]);
  } catch (err: any) {
    error.value = err.message;
  }
}

onMounted(loadAll);

useHeaderCreateActions(() => {
  if (!hasPermission('rbac.manage')) return [];
  return [
    {
      id: 'menu',
      label: 'Tambah Menu / Folder',
      subtitle: 'Tambahkan menu halaman, folder, atau kategori baru',
      icon: FolderTree,
      onClick: () => openMenuModal(),
    },
    {
      id: 'role',
      label: 'Tambah Role',
      subtitle: 'Buat role baru dan atur hak aksesnya',
      icon: ShieldCheck,
      onClick: () => openRoleModal(),
    },
  ];
});
</script>

<template>
  <section class="page-stack">
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <AppTabs v-model="activeTab" :items="mgmtTabs" aria-label="Tab Manajemen Menu & Role" />
    </div>

    <AppDataTable
      v-if="activeTab === 'menus'"
      v-model:expanded-ids="expandedIds"
      title="Direktori Menu & Hierarki Navigasi"
      :badge="`${filteredMenusCount} Item`"
      :tree-items="menuTree"
      empty-text="Tidak ada menu yang cocok."
      item-label="menu"
      :shown-count="filteredMenusCount"
      :total-count="menus.length"
    >
      <template #head-actions="{ expandAll, collapseAll, hasExpanded }">
        <AppButton
          v-if="!hasExpanded"
          variant="secondary"
          size="sm"
          @click="expandAll"
        >
          Expand Semua
        </AppButton>
        <AppButton
          v-else
          variant="secondary"
          size="sm"
          @click="collapseAll"
        >
          Tutup Semua
        </AppButton>
        <button
          type="button"
          class="tbl-reload-btn"
          :disabled="loading"
          title="Muat ulang data"
          @click="loadAll"
        >
          <RefreshCw :size="13" :class="{ 'spin-icon': loading }" />
          <span>Muat Ulang</span>
        </button>
        <AppTableWidgetMenu />
      </template>

      <template #head>
        <tr>
          <th>Menu &amp; Direktori</th>
          <th>Tipe / Modul</th>
          <th>Route &amp; Urutan</th>
          <th>Akses</th>
          <th style="width:64px">Aksi</th>
        </tr>
      </template>

      <template #body="{ rows, toggleExpand }">
        <tr
          v-for="{ item: node, depth, hasChildren, isExpanded } in rows"
          :key="node.id"
          :class="{
            'tbl-row-category': node.menu_type === 'category',
            'tbl-row-child': depth > 0,
            'tbl-row-inactive': !node.is_active,
          }"
        >
          <td>
            <div class="tbl-tree-cell" :style="{ paddingLeft: `${depth * 22}px` }">
              <button
                v-if="hasChildren"
                type="button"
                class="tbl-expand-btn"
                :aria-label="isExpanded ? 'Tutup cabang' : 'Buka cabang'"
                @click="toggleExpand(node.id)"
              >
                <ChevronDown v-if="isExpanded" :size="15" />
                <ChevronRight v-else :size="15" />
              </button>
              <span v-else class="tbl-expand-spacer" aria-hidden="true">
                <span class="tbl-expand-dot" />
              </span>

              <span class="mgmt-node-icon" :data-tone="node.tone || 'blue'">
                <component :is="resolveMenuIcon(node.icon)" :size="15" />
              </span>

              <div style="min-width:0">
                <div style="display:flex;align-items:center;gap:6px">
                  <strong>{{ node.label }}</strong>
                  <span
                    class="mgmt-status-dot"
                    :class="node.is_active ? 'is-on' : 'is-off'"
                    :title="node.is_active ? 'Aktif' : 'Nonaktif'"
                  />
                </div>
                <div v-if="node.subtitle" class="sub">{{ node.subtitle }}</div>
              </div>
            </div>
          </td>
          <td>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
              <span
                class="mgmt-badge-sm"
                :data-tone="node.menu_type === 'category' ? 'lavender' : node.component_key ? 'blue' : 'yellow'"
              >
                {{ node.menu_type === 'category' ? 'Kategori' : node.component_key || 'Folder' }}
              </span>
              <span v-if="node.module_key" class="mgmt-badge-sm" data-tone="mint">
                {{ node.module_key }}
              </span>
            </div>
          </td>
          <td>
            <code class="mono-num">{{ node.to }}</code>
            <div class="sub">Urutan {{ node.order_num ?? 0 }}</div>
          </td>
          <td>
            <span v-if="node.menu_type !== 'category'" class="pill-badge" data-tone="blue">
              {{ node.role_ids?.length || 0 }} role
            </span>
            <span v-else class="sub">—</span>
          </td>
          <td>
            <AppRowMenu :items="menuRowActions(node)" title="Aksi Menu" aria-label="Aksi Menu" />
          </td>
        </tr>
      </template>

      <template #mobile="{ rows, toggleExpand }">
        <article
          v-for="{ item: node, depth, hasChildren, isExpanded } in rows"
          :key="`m-${node.id}`"
          class="m-card"
          :style="{ marginLeft: `${Math.min(depth, 2) * 12}px` }"
        >
          <div class="m-card-head">
            <div class="m-card-person">
              <button
                v-if="hasChildren"
                type="button"
                class="tbl-expand-btn"
                :aria-label="isExpanded ? 'Tutup cabang' : 'Buka cabang'"
                @click="toggleExpand(node.id)"
              >
                <ChevronDown v-if="isExpanded" :size="15" />
                <ChevronRight v-else :size="15" />
              </button>
              <span class="mgmt-node-icon" :data-tone="node.tone || 'blue'">
                <component :is="resolveMenuIcon(node.icon)" :size="15" />
              </span>
              <div>
                <strong>{{ node.label }}</strong>
                <span class="sub mono-num">{{ node.to }}</span>
              </div>
            </div>
            <AppRowMenu :items="menuRowActions(node)" title="Aksi Menu" aria-label="Aksi Menu" />
          </div>
        </article>
      </template>
    </AppDataTable>

    <AppDataTable
      v-if="activeTab === 'roles'"
      title="Daftar Role & Hak Akses"
      :badge="`${filteredRoles.length} Role`"
      :is-empty="filteredRoles.length === 0"
      empty-text="Tidak ada role yang cocok."
      item-label="role"
      :shown-count="filteredRoles.length"
      :total-count="roles.length"
    >
      <template #head-actions>
        <button
          type="button"
          class="tbl-reload-btn"
          :disabled="loading"
          title="Muat ulang data"
          @click="loadAll"
        >
          <RefreshCw :size="13" :class="{ 'spin-icon': loading }" />
          <span>Muat Ulang</span>
        </button>
        <AppTableWidgetMenu />
      </template>

      <template #head>
        <tr>
          <th>Role</th>
          <th>Slug</th>
          <th>Cakupan Menu</th>
          <th>Izin Akses</th>
          <th>Status</th>
          <th style="width:64px">Aksi</th>
        </tr>
      </template>

      <template #body>
        <tr v-for="r in filteredRoles" :key="r.id">
          <td>
            <div style="display:flex;align-items:center;gap:6px">
              <strong>{{ r.name }}</strong>
              <span class="mgmt-status-dot" :class="r.is_active ? 'is-on' : 'is-off'" />
            </div>
            <div v-if="r.description" class="sub">{{ r.description }}</div>
          </td>
          <td><code class="mono-num">{{ r.slug }}</code></td>
          <td>
            <span class="mgmt-badge-sm" data-tone="blue">{{ r.menu_ids?.length || 0 }} menu</span>
          </td>
          <td>
            <span class="mgmt-badge-sm" data-tone="lavender">
              {{ r.slug === 'superadmin' ? 'Full Access' : `${r.permission_ids?.length || 0} izin` }}
            </span>
          </td>
          <td>
            <span class="mgmt-badge-sm" :data-tone="r.is_active ? 'mint' : 'pink'">
              {{ r.is_active ? 'Aktif' : 'Nonaktif' }}
            </span>
          </td>
          <td>
            <AppRowMenu :items="roleRowActions(r)" title="Aksi Role" aria-label="Aksi Role" />
          </td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="r in filteredRoles" :key="`m-role-${r.id}`" class="m-card">
          <div class="m-card-head">
            <div>
              <strong>{{ r.name }}</strong>
              <span class="sub mono-num">{{ r.slug }}</span>
            </div>
            <AppRowMenu :items="roleRowActions(r)" title="Aksi Role" aria-label="Aksi Role" />
          </div>
          <div class="m-card-sub" v-if="r.description">{{ r.description }}</div>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <span class="mgmt-badge-sm" data-tone="blue">{{ r.menu_ids?.length || 0 }} menu</span>
            <span class="mgmt-badge-sm" data-tone="lavender">
              {{ r.slug === 'superadmin' ? 'Full Access' : `${r.permission_ids?.length || 0} izin` }}
            </span>
            <span class="mgmt-badge-sm" :data-tone="r.is_active ? 'mint' : 'pink'">
              {{ r.is_active ? 'Aktif' : 'Nonaktif' }}
            </span>
          </div>
        </article>
      </template>
    </AppDataTable>

    <AppDataTable
      v-if="activeTab === 'users'"
      title="Daftar Multi-Role Pengguna"
      :badge="`${filteredUsers.length} Pengguna`"
      :is-empty="filteredUsers.length === 0"
      empty-text="Tidak ada pengguna yang cocok."
      item-label="pengguna"
      :shown-count="filteredUsers.length"
      :total-count="users.length"
    >
      <template #head-actions>
        <button
          type="button"
          class="tbl-reload-btn"
          :disabled="loading"
          title="Muat ulang data"
          @click="loadAll"
        >
          <RefreshCw :size="13" :class="{ 'spin-icon': loading }" />
          <span>Muat Ulang</span>
        </button>
        <AppTableWidgetMenu />
      </template>

      <template #head>
        <tr>
          <th>Pengguna</th>
          <th>Username &amp; Email</th>
          <th>Role Aktif</th>
          <th>Jumlah Role</th>
          <th style="width:64px">Aksi</th>
        </tr>
      </template>

      <template #body>
        <tr v-for="u in filteredUsers" :key="u.id">
          <td>
            <div class="cell-person">
              <span class="avatar-circle avatar-circle--sm" data-tone="lavender">
                {{ (u.name || 'U').split(/\s+/).slice(0, 2).map((p: string) => p[0]?.toUpperCase() || '').join('') }}
              </span>
              <strong>{{ u.name }}</strong>
            </div>
          </td>
          <td>
            <code class="mono-num">{{ u.username || '-' }}</code>
            <div class="sub">{{ u.email }}</div>
          </td>
          <td>
            <span class="mgmt-badge-sm" data-tone="blue">{{ u.role }}</span>
          </td>
          <td>
            <span class="mgmt-badge-sm" data-tone="mint">{{ u.role_ids?.length || 0 }} role</span>
          </td>
          <td>
            <AppRowMenu :items="userRowActions(u)" title="Aksi Pengguna" aria-label="Aksi Pengguna" />
          </td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="u in filteredUsers" :key="`m-usr-${u.id}`" class="m-card">
          <div class="m-card-head">
            <div class="m-card-person">
              <span class="avatar-circle avatar-circle--sm" data-tone="lavender">
                {{ (u.name || 'U').split(/\s+/).slice(0, 2).map((p: string) => p[0]?.toUpperCase() || '').join('') }}
              </span>
              <div>
                <strong>{{ u.name }}</strong>
                <span class="sub mono-num">{{ u.username || u.email }}</span>
              </div>
            </div>
            <AppRowMenu :items="userRowActions(u)" title="Aksi Pengguna" aria-label="Aksi Pengguna" />
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <span class="mgmt-badge-sm" data-tone="blue">{{ u.role }}</span>
            <span class="mgmt-badge-sm" data-tone="mint">{{ u.role_ids?.length || 0 }} role</span>
          </div>
        </article>
      </template>
    </AppDataTable>

    <MenuFormModal
      :open="menuModalOpen"
      :menu="editingMenu"
      :preset-parent-id="presetParentId"
      :menus="menus"
      :roles="roles"
      :component-keys="componentKeys"
      :icons="icons"
      :tones="tones"
      @close="menuModalOpen = false"
      @saved="handleSaved"
    />

    <RoleFormModal
      :open="roleModalOpen"
      :role="editingRole"
      :menus="menus"
      :permissions="permissions"
      @close="roleModalOpen = false"
      @saved="handleSaved"
    />

    <UserMultiRoleModal
      :open="userRoleModalOpen"
      :user="editingUser"
      :roles="roles"
      @close="userRoleModalOpen = false"
      @saved="handleSaved"
    />
  </section>
</template>
