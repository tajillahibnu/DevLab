<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { FolderTree, RefreshCw, ShieldCheck, Trash2, Users } from 'lucide-vue-next';
import { AppButton, PageHeader } from '@/components/ui';
import { apiFetch, fetchMe, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import MenuFormModal from '../components/MenuFormModal.vue';
import RoleFormModal from '../components/RoleFormModal.vue';
import UserMultiRoleModal from '../components/UserMultiRoleModal.vue';

const activeTab = ref<'menus' | 'roles' | 'users'>('menus');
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

const roleModalOpen = ref(false);
const editingRole = ref<any | null>(null);

const userRoleModalOpen = ref(false);
const editingUser = ref<any | null>(null);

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

function openMenuModal(menu?: any) {
  error.value = '';
  editingMenu.value = menu ?? null;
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

const searchQuery = useHeaderSearch({
  placeholder: () => {
    if (activeTab.value === 'menus') return 'Cari nama menu, route, atau modul...';
    if (activeTab.value === 'roles') return 'Cari nama role atau slug...';
    return 'Cari nama operator, username, email, atau role...';
  },
  scopeKey: () => activeTab.value,
});

const filteredMenus = computed(() => {
  const q = activeTab.value === 'menus' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return menus.value;
  return menus.value.filter((m) =>
    [m.label, m.subtitle, m.to, m.component_key, m.menu_type]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredRoles = computed(() => {
  const q = activeTab.value === 'roles' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return roles.value;
  return roles.value.filter((r) =>
    [r.name, r.slug]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredUsers = computed(() => {
  const q = activeTab.value === 'users' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return users.value;
  return users.value.filter((u) =>
    [u.name, u.username, u.email, u.role]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

onMounted(loadAll);

useHeaderCreateActions(() => {
  if (!hasPermission('rbac.manage')) return [];
  if (activeTab.value === 'menus') {
    return [{ id: 'menu', label: 'Tambah Menu', onClick: () => openMenuModal() }];
  }
  if (activeTab.value === 'roles') {
    return [{ id: 'role', label: 'Tambah Role', onClick: () => openRoleModal() }];
  }
  return [];
});
</script>

<template>
  <section class="page-stack">
    <PageHeader />

    <div class="hero-banner">
      <div>
        <span class="pill-badge" data-tone="lavender"><ShieldCheck :size="13" /> SUPERADMIN RBAC CONTROL</span>
        <h2>Manajemen Menu Dinamis, Direktori &amp; Multi-Role</h2>
        <p>Atur struktur folder menu, pemetaan route ke modul fitur, izin akses per role, dan multi-role operator sistem.</p>
      </div>
      <div class="hero-actions">
        <AppButton variant="secondary" :disabled="loading" @click="loadAll"><RefreshCw :size="14" /> Segarkan</AppButton>
      </div>
    </div>

    <div class="tab-toolbar">
      <div class="segmented-tabs">
        <button type="button" :class="{ active: activeTab === 'menus' }" @click="activeTab = 'menus'">
          <FolderTree :size="14" /> Menu &amp; Direktori
        </button>
        <button type="button" :class="{ active: activeTab === 'roles' }" @click="activeTab = 'roles'">
          <ShieldCheck :size="14" /> Role &amp; Permission
        </button>
        <button type="button" :class="{ active: activeTab === 'users' }" @click="activeTab = 'users'">
          <Users :size="14" /> Multi-Role Operator
        </button>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div v-if="activeTab === 'menus'" class="panel-card">
      <table class="data-table">
        <thead>
          <tr><th>Urutan</th><th>Menu / Kategori</th><th>Route</th><th>Modul</th><th>Parent</th><th>Role</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="m in filteredMenus" :key="m.id">
            <td class="mono">{{ m.order_num }}</td>
            <td><strong>{{ m.label }}</strong><small v-if="m.subtitle" style="display:block;color:var(--ink-muted)">{{ m.subtitle }}</small></td>
            <td class="mono">{{ m.to }}</td>
            <td>{{ m.menu_type === 'category' ? 'Kategori' : m.component_key || 'Folder' }}</td>
            <td>{{ menus.find((p) => p.id === m.parent_id)?.label || 'Root' }}</td>
            <td>{{ m.role_ids?.length || 0 }} role</td>
            <td class="row-actions">
              <AppButton variant="secondary" size="sm" @click="openMenuModal(m)">Edit</AppButton>
              <AppButton v-if="m.component_key !== 'management'" variant="danger" size="sm" @click="deleteMenu(m)"><Trash2 :size="13" /></AppButton>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="activeTab === 'roles'" class="panel-card">
      <table class="data-table">
        <thead><tr><th>Role</th><th>Slug</th><th>Menu</th><th>Permission</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="r in filteredRoles" :key="r.id">
            <td><strong>{{ r.name }}</strong></td>
            <td class="mono">{{ r.slug }}</td>
            <td>{{ r.menu_ids?.length || 0 }} menu</td>
            <td>{{ r.slug === 'superadmin' ? 'Semua (Full Access)' : `${r.permission_ids?.length || 0} izin` }}</td>
            <td>
              <span class="pill-badge" :data-tone="r.is_active ? 'mint' : 'pink'">
                {{ r.is_active ? 'Aktif' : 'Nonaktif' }}
              </span>
            </td>
            <td><AppButton variant="secondary" size="sm" @click="openRoleModal(r)">Atur Akses</AppButton></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="activeTab === 'users'" class="panel-card">
      <table class="data-table">
        <thead><tr><th>Operator</th><th>Username / Email</th><th>Role Aktif</th><th>Jumlah Role</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="u in filteredUsers" :key="u.id">
            <td><strong>{{ u.name }}</strong></td>
            <td><span class="mono">{{ u.username || '-' }}</span><small style="display:block;color:var(--ink-muted)">{{ u.email }}</small></td>
            <td class="mono">{{ u.role }}</td>
            <td>{{ u.role_ids?.length || 0 }} role</td>
            <td><AppButton variant="secondary" size="sm" @click="openUserRoleModal(u)">Atur Multi-Role</AppButton></td>
          </tr>
        </tbody>
      </table>
    </div>

    <MenuFormModal
      :open="menuModalOpen"
      :menu="editingMenu"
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
