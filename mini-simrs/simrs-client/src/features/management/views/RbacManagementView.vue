<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { FolderTree, RefreshCw, ShieldCheck, Users } from 'lucide-vue-next';
import { AppButton } from '@/components/ui';
import { apiFetch, fetchMe, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import MenuFormModal from '../components/MenuFormModal.vue';
import MenuTreeBranch, { type MenuTreeNode } from '../components/MenuTreeBranch.vue';
import RoleFormModal from '../components/RoleFormModal.vue';
import UserMultiRoleModal from '../components/UserMultiRoleModal.vue';

const activeTab = ref<'menus' | 'roles' | 'users'>('menus');
const expandedIds = ref<Set<number>>(new Set());
const searchQuery = useHeaderSearch('Cari menu, modul, role, atau staf...');
const loading = ref(false);
const error = ref('');
const notice = ref('');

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
  const q = searchQuery.value.trim().toLowerCase();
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
  const q = searchQuery.value.trim().toLowerCase();
  return q ? menuTree.value.length : menus.value.length;
});

const filteredRoles = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return roles.value;
  return roles.value.filter((r) =>
    [r.name, r.slug, r.description].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredUsers = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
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

function toggleExpand(id: number) {
  const next = new Set(expandedIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedIds.value = next;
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

    <div class="mgmt-toolbar">
      <div class="mgmt-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          class="mgmt-tab"
          :class="{ active: activeTab === 'menus' }"
          @click="activeTab = 'menus'"
        >
          <FolderTree :size="14" />
          <span>Menu &amp; Direktori</span>
          <span class="mgmt-tab-count">{{ filteredMenusCount }}</span>
        </button>
        <button
          type="button"
          role="tab"
          class="mgmt-tab"
          :class="{ active: activeTab === 'roles' }"
          @click="activeTab = 'roles'"
        >
          <ShieldCheck :size="14" />
          <span>Role &amp; Permission</span>
          <span class="mgmt-tab-count">{{ filteredRoles.length }}</span>
        </button>
        <button
          type="button"
          role="tab"
          class="mgmt-tab"
          :class="{ active: activeTab === 'users' }"
          @click="activeTab = 'users'"
        >
          <Users :size="14" />
          <span>Multi-Role Pengguna</span>
          <span class="mgmt-tab-count">{{ filteredUsers.length }}</span>
        </button>
      </div>

      <button
        type="button"
        class="icon-ghost-btn"
        :disabled="loading"
        title="Segarkan data"
        aria-label="Segarkan data"
        @click="loadAll"
      >
        <RefreshCw :size="14" :class="{ 'spin-icon': loading }" />
      </button>
    </div>

    <MenuTreeBranch
      v-if="activeTab === 'menus'"
      :nodes="menuTree"
      :expanded-ids="expandedIds"
      @toggle="toggleExpand"
      @add-child="(parent) => openMenuModal(undefined, parent.id)"
      @edit="openMenuModal"
      @delete="deleteMenu"
    />

    <div v-if="activeTab === 'roles'" class="mgmt-role-grid">
      <article v-for="r in filteredRoles" :key="r.id" class="mgmt-role-card">
        <div class="mgmt-role-head">
          <div>
            <div style="display:flex;align-items:center;gap:6px">
              <strong style="font-size:14px;color:var(--ink-primary)">{{ r.name }}</strong>
              <span class="mgmt-status-dot" :class="r.is_active ? 'is-on' : 'is-off'" />
            </div>
            <div style="margin-top:4px">
              <code style="font:11px 'IBM Plex Mono',monospace;background:var(--bg-subtle);padding:2px 6px;border-radius:4px">{{ r.slug }}</code>
            </div>
            <p v-if="r.description" class="sub" style="margin:6px 0 0">{{ r.description }}</p>
          </div>
          <span class="mgmt-badge-sm" :data-tone="r.is_active ? 'mint' : 'pink'">
            {{ r.is_active ? 'Aktif' : 'Nonaktif' }}
          </span>
        </div>

        <div class="mgmt-role-foot">
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <span class="mgmt-badge-sm" data-tone="blue">{{ r.menu_ids?.length || 0 }} menu</span>
            <span class="mgmt-badge-sm" data-tone="lavender">
              {{ r.slug === 'superadmin' ? 'Full Access' : `${r.permission_ids?.length || 0} izin` }}
            </span>
          </div>
          <AppButton variant="secondary" size="sm" @click="openRoleModal(r)">Atur Akses</AppButton>
        </div>
      </article>
    </div>

    <div v-if="activeTab === 'users'" class="mgmt-user-list">
      <div v-for="u in filteredUsers" :key="u.id" class="mgmt-user-row">
        <div style="display:flex;align-items:center;gap:12px;min-width:0">
          <span class="avatar-circle avatar-circle--sm" data-tone="lavender" style="border-radius:4px">
            {{ (u.name || 'U').split(/\s+/).slice(0, 2).map((p: string) => p[0]?.toUpperCase() || '').join('') }}
          </span>
          <div style="min-width:0">
            <strong style="font-size:13.5px;color:var(--ink-primary)">{{ u.name }}</strong>
            <div class="mgmt-node-meta">
              <code>{{ u.username || '-' }}</code>
              <span>{{ u.email }}</span>
            </div>
          </div>
        </div>

        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <span class="mgmt-badge-sm" data-tone="blue">{{ u.role }}</span>
          <span class="mgmt-badge-sm" data-tone="mint">{{ u.role_ids?.length || 0 }} role</span>
          <AppButton variant="secondary" size="sm" @click="openUserRoleModal(u)">Atur Multi-Role</AppButton>
        </div>
      </div>
    </div>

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
