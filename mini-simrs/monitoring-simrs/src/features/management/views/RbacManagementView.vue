<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { FolderTree, Plus, RefreshCw, ShieldCheck, Trash2, Users } from 'lucide-vue-next';
import { AppModal, HisButton, HisCheckbox, HisSelect, HisTextField } from '@/components/ui';
import { apiFetch, fetchMe } from '@/lib/api';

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
const editingMenuId = ref<number | null>(null);
const menuForm = reactive({
  label: '',
  menu_type: 'item' as 'category' | 'folder' | 'item',
  subtitle: '',
  icon: 'Folder',
  tone: 'blue',
  to: '/',
  parent_id: null as number | null,
  order_num: 10,
  component_key: '' as string | null,
  is_active: true,
  role_ids: [] as number[],
});

const roleModalOpen = ref(false);
const editingRoleId = ref<number | null>(null);
const roleForm = reactive({
  name: '',
  slug: '',
  description: '',
  is_active: true,
  menu_ids: [] as number[],
  permission_ids: [] as number[],
});

const userRoleModalOpen = ref(false);
const editingUser = ref<any | null>(null);
const userRoleForm = reactive({
  role_ids: [] as number[],
  primary_role_id: null as number | null,
});

const parentOptions = computed(() =>
  menus.value
    .filter((m) => m.id !== editingMenuId.value)
    .map((m) => ({ value: m.id, label: `${m.label} (${m.to})` })),
);

const menuTypeOptions = [
  { value: 'item', label: 'Item Menu Halaman' },
  { value: 'category', label: 'Kategori / Section Header' },
  { value: 'folder', label: 'Folder / Sub-menu' },
];

const componentOptions = computed(() => [
  { value: '', label: '— Folder / Kategori (Tanpa Halaman) —' },
  ...componentKeys.value.map((k) => ({ value: k, label: k })),
]);

const iconOptions = computed(() => icons.value.map((i) => ({ value: i, label: i })));
const toneOptions = computed(() => tones.value.map((t) => ({ value: t, label: t })));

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
  if (menu) {
    editingMenuId.value = menu.id;
    menuForm.label = menu.label;
    menuForm.menu_type = menu.menu_type || 'item';
    menuForm.subtitle = menu.subtitle || '';
    menuForm.icon = menu.icon || 'Folder';
    menuForm.tone = menu.tone || 'blue';
    menuForm.to = menu.to;
    menuForm.parent_id = menu.parent_id ?? null;
    menuForm.order_num = menu.order_num ?? 0;
    menuForm.component_key = menu.component_key || '';
    menuForm.is_active = Boolean(menu.is_active);
    menuForm.role_ids = [...(menu.role_ids || [])];
  } else {
    editingMenuId.value = null;
    menuForm.label = '';
    menuForm.menu_type = 'item';
    menuForm.subtitle = '';
    menuForm.icon = 'Folder';
    menuForm.tone = 'blue';
    menuForm.to = '/';
    menuForm.parent_id = null;
    menuForm.order_num = (menus.value.length + 1) * 10;
    menuForm.component_key = '';
    menuForm.is_active = true;
    menuForm.role_ids = [];
  }
  menuModalOpen.value = true;
}

function toggleId(list: number[], id: number) {
  const idx = list.indexOf(id);
  if (idx >= 0) list.splice(idx, 1);
  else list.push(id);
}

async function saveMenu() {
  error.value = '';
  notice.value = '';
  const payload = { ...menuForm, component_key: menuForm.component_key || null };
  try {
    if (editingMenuId.value) {
      await apiFetch(`/api/management/menus/${editingMenuId.value}`, { method: 'PATCH', body: JSON.stringify(payload) });
      notice.value = 'Menu & direktori diperbarui.';
    } else {
      await apiFetch('/api/management/menus', { method: 'POST', body: JSON.stringify(payload) });
      notice.value = 'Menu baru ditambahkan.';
    }
    menuModalOpen.value = false;
    await Promise.all([loadAll(), fetchMe(true)]);
  } catch (err: any) {
    error.value = err.message;
  }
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

function openRoleModal(role?: any) {
  error.value = '';
  if (role) {
    editingRoleId.value = role.id;
    roleForm.name = role.name;
    roleForm.slug = role.slug;
    roleForm.description = role.description || '';
    roleForm.is_active = Boolean(role.is_active);
    roleForm.menu_ids = [...(role.menu_ids || [])];
    roleForm.permission_ids = [...(role.permission_ids || [])];
  } else {
    editingRoleId.value = null;
    roleForm.name = '';
    roleForm.slug = '';
    roleForm.description = '';
    roleForm.is_active = true;
    roleForm.menu_ids = [];
    roleForm.permission_ids = [];
  }
  roleModalOpen.value = true;
}

async function saveRole() {
  error.value = '';
  notice.value = '';
  try {
    if (editingRoleId.value) {
      await apiFetch(`/api/management/roles/${editingRoleId.value}`, { method: 'PATCH', body: JSON.stringify(roleForm) });
      notice.value = 'Role & hak akses diperbarui.';
    } else {
      await apiFetch('/api/management/roles', { method: 'POST', body: JSON.stringify(roleForm) });
      notice.value = 'Role baru berhasil dibuat.';
    }
    roleModalOpen.value = false;
    await Promise.all([loadAll(), fetchMe(true)]);
  } catch (err: any) {
    error.value = err.message;
  }
}

function openUserRoleModal(user: any) {
  editingUser.value = user;
  userRoleForm.role_ids = [...(user.role_ids || [])];
  userRoleForm.primary_role_id = user.primary_role_id ?? user.role_ids?.[0] ?? null;
  userRoleModalOpen.value = true;
}

async function saveUserRoles() {
  if (!editingUser.value) return;
  error.value = '';
  try {
    await apiFetch(`/api/management/users/${editingUser.value.id}/roles`, { method: 'POST', body: JSON.stringify(userRoleForm) });
    notice.value = `Multi-role untuk ${editingUser.value.name} diperbarui.`;
    userRoleModalOpen.value = false;
    await Promise.all([loadAll(), fetchMe(true)]);
  } catch (err: any) {
    error.value = err.message;
  }
}

onMounted(loadAll);
</script>

<template>
  <section class="page-stack">
    <div class="toolbar">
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
      <div class="row-actions">
        <HisButton variant="secondary" :disabled="loading" @click="loadAll"><RefreshCw :size="14" /> Segarkan</HisButton>
        <HisButton v-if="activeTab === 'menus'" variant="primary" @click="openMenuModal()"><Plus :size="14" /> Tambah Menu</HisButton>
        <HisButton v-else-if="activeTab === 'roles'" variant="primary" @click="openRoleModal()"><Plus :size="14" /> Tambah Role</HisButton>
      </div>
    </div>

    <p v-if="error" class="form-message error">{{ error }}</p>
    <p v-if="notice" class="form-message ok">{{ notice }}</p>

    <div v-if="activeTab === 'menus'" class="panel-card">
      <table class="data-table">
        <thead>
          <tr><th>Urutan</th><th>Menu / Kategori</th><th>Route</th><th>Modul</th><th>Parent</th><th>Role</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="m in menus" :key="m.id">
            <td class="mono">{{ m.order_num }}</td>
            <td><strong>{{ m.label }}</strong><small v-if="m.subtitle" style="display:block;opacity:.7">{{ m.subtitle }}</small></td>
            <td class="mono">{{ m.to }}</td>
            <td>{{ m.menu_type === 'category' ? 'Kategori' : m.component_key || 'Folder' }}</td>
            <td>{{ menus.find((p) => p.id === m.parent_id)?.label || 'Root' }}</td>
            <td>{{ m.role_ids?.length || 0 }} role</td>
            <td class="row-actions">
              <HisButton variant="secondary" size="sm" @click="openMenuModal(m)">Edit</HisButton>
              <HisButton v-if="m.component_key !== 'management'" variant="danger" size="sm" @click="deleteMenu(m)"><Trash2 :size="13" /></HisButton>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="activeTab === 'roles'" class="panel-card">
      <table class="data-table">
        <thead><tr><th>Role</th><th>Slug</th><th>Menu</th><th>Permission</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="r in roles" :key="r.id">
            <td><strong>{{ r.name }}</strong></td>
            <td class="mono">{{ r.slug }}</td>
            <td>{{ r.menu_ids?.length || 0 }} menu</td>
            <td>{{ r.slug === 'superadmin' ? 'Semua (Full Access)' : `${r.permission_ids?.length || 0} izin` }}</td>
            <td>{{ r.is_active ? 'Aktif' : 'Nonaktif' }}</td>
            <td><HisButton variant="secondary" size="sm" @click="openRoleModal(r)">Atur Akses</HisButton></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="activeTab === 'users'" class="panel-card">
      <table class="data-table">
        <thead><tr><th>Operator</th><th>Username / Email</th><th>Role Aktif</th><th>Jumlah Role</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="u in users" :key="u.id">
            <td><strong>{{ u.name }}</strong></td>
            <td><span class="mono">{{ u.username || '-' }}</span><small style="display:block;opacity:.7">{{ u.email }}</small></td>
            <td class="mono">{{ u.role }}</td>
            <td>{{ u.role_ids?.length || 0 }} role</td>
            <td><HisButton variant="secondary" size="sm" @click="openUserRoleModal(u)">Atur Multi-Role</HisButton></td>
          </tr>
        </tbody>
      </table>
    </div>

    <AppModal :open="menuModalOpen" :title="editingMenuId ? 'Edit Menu / Kategori' : 'Tambah Menu / Kategori'" @close="menuModalOpen = false">
      <form class="form-card" @submit.prevent="saveMenu">
        <HisTextField v-model.trim="menuForm.label" label="Nama Menu / Kategori" required />
        <HisSelect v-model="menuForm.menu_type" label="Tipe Node" :options="menuTypeOptions" />
        <HisTextField v-model.trim="menuForm.subtitle" label="Subjudul (Opsional)" />
        <HisTextField v-model.trim="menuForm.to" label="Route Path" required />
        <HisSelect v-model="menuForm.component_key" label="Target Modul Fitur" :options="componentOptions" />
        <HisSelect v-model="menuForm.parent_id" label="Parent Kategori / Folder" :options="parentOptions" clearable />
        <HisTextField v-model.number="menuForm.order_num" type="number" label="Urutan Tampil" required />
        <HisSelect v-model="menuForm.icon" label="Ikon Sidebar" :options="iconOptions" />
        <HisSelect v-model="menuForm.tone" label="Warna Pastel Ikon" :options="toneOptions" />
        <HisCheckbox v-model="menuForm.is_active" label="Menu Aktif" />
        <div class="checkbox-grid">
          <strong style="font-size:12px">Role yang Diizinkan:</strong>
          <div class="checkbox-grid-items">
            <label v-for="r in roles" :key="r.id" class="check-chip">
              <input type="checkbox" :checked="menuForm.role_ids.includes(r.id)" @change="toggleId(menuForm.role_ids, r.id)" />
              <span>{{ r.name }}</span>
            </label>
          </div>
        </div>
        <div class="modal-foot">
          <HisButton variant="secondary" @click="menuModalOpen = false">Batal</HisButton>
          <HisButton type="submit" variant="primary">Simpan</HisButton>
        </div>
      </form>
    </AppModal>

    <AppModal :open="roleModalOpen" :title="editingRoleId ? `Atur Role: ${roleForm.name}` : 'Tambah Role'" @close="roleModalOpen = false">
      <form class="form-card" @submit.prevent="saveRole">
        <HisTextField v-model.trim="roleForm.name" label="Nama Role" required />
        <HisTextField v-if="!editingRoleId" v-model.trim="roleForm.slug" label="Slug Role (Opsional)" />
        <HisTextField v-model.trim="roleForm.description" label="Deskripsi" />
        <HisCheckbox v-model="roleForm.is_active" label="Role Aktif" />
        <div class="checkbox-grid">
          <strong style="font-size:12px">Menu yang Diizinkan:</strong>
          <div class="checkbox-grid-items">
            <label v-for="m in menus" :key="m.id" class="check-chip">
              <input type="checkbox" :checked="roleForm.menu_ids.includes(m.id)" @change="toggleId(roleForm.menu_ids, m.id)" />
              <span>{{ m.label }}</span>
            </label>
          </div>
        </div>
        <div class="checkbox-grid">
          <strong style="font-size:12px">Permission Action:</strong>
          <div class="checkbox-grid-items">
            <label v-for="p in permissions" :key="p.id" class="check-chip" :title="p.description">
              <input type="checkbox" :checked="roleForm.permission_ids.includes(p.id)" @change="toggleId(roleForm.permission_ids, p.id)" />
              <span class="mono">{{ p.slug }}</span>
            </label>
          </div>
        </div>
        <div class="modal-foot">
          <HisButton variant="secondary" @click="roleModalOpen = false">Batal</HisButton>
          <HisButton type="submit" variant="primary">Simpan Role</HisButton>
        </div>
      </form>
    </AppModal>

    <AppModal :open="userRoleModalOpen" :title="`Multi-Role: ${editingUser?.name || ''}`" @close="userRoleModalOpen = false">
      <form class="form-card" @submit.prevent="saveUserRoles">
        <div class="checkbox-grid">
          <strong style="font-size:12px">Pilih Role Operator:</strong>
          <div class="checkbox-grid-items">
            <label v-for="r in roles" :key="r.id" class="check-chip">
              <input type="checkbox" :checked="userRoleForm.role_ids.includes(r.id)" @change="toggleId(userRoleForm.role_ids, r.id)" />
              <span>{{ r.name }}</span>
            </label>
          </div>
        </div>
        <HisSelect
          v-model="userRoleForm.primary_role_id"
          label="Role Utama Default"
          :options="roles.filter((r) => userRoleForm.role_ids.includes(r.id)).map((r) => ({ value: r.id, label: r.name }))"
        />
        <div class="modal-foot">
          <HisButton variant="secondary" @click="userRoleModalOpen = false">Batal</HisButton>
          <HisButton type="submit" variant="primary">Simpan Multi-Role</HisButton>
        </div>
      </form>
    </AppModal>
  </section>
</template>
