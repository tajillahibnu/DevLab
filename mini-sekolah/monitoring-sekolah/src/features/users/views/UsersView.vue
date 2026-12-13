<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Users } from 'lucide-vue-next';
import { PageHeader } from '@/components/ui';
import { apiFetch, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import UserFormModal from '../components/UserFormModal.vue';

const showUserModal = ref(false);
const users = ref<any[]>([]);
const organizations = ref<any[]>([]);
const rolesMap = ref<Record<string, { label: string; scope: string; description: string; permissions: string[] }>>({});
const error = ref('');
const notice = ref('');

async function loadAll() {
  error.value = '';
  try {
    const [usrRes, rbacRes, orgRes] = await Promise.all([
      apiFetch<{ users: any[] }>('/api/users'),
      apiFetch<{ roles: Record<string, any> }>('/api/rbac/roles'),
      apiFetch<{ organizations: any[] }>('/api/organizations'),
    ]);
    users.value = usrRes.users;
    rolesMap.value = rbacRes.roles;
    organizations.value = orgRes.organizations;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function handleSaved(message: string) {
  notice.value = message;
  await loadAll();
}

async function toggleActive(usr: any) {
  error.value = '';
  try {
    await apiFetch(`/api/users/${usr.id}`, {
      method: 'PATCH',
      body: JSON.stringify({ is_active: !usr.is_active }),
    });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

const searchQuery = useHeaderSearch('Cari nama, email, peran, atau sekolah...');

const filteredUsers = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return users.value;
  return users.value.filter((u) =>
    [u.name, u.email, u.role, u.role_label, u.organization?.name || 'Internal Vendor']
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

onMounted(loadAll);

useHeaderCreateActions(() =>
  hasPermission('users.manage')
    ? [
        {
          id: 'user',
          label: 'Tambah Pengguna',
          onClick: () => {
            showUserModal.value = true;
          },
        },
      ]
    : [],
);
</script>

<template>
  <section class="stack">
    <PageHeader />

    <div class="hero-banner">
      <div>
        <span class="hero-eyebrow">OTORISASI OPERATOR &amp; KLIEN SEKOLAH</span>
        <h2>Pengguna &amp; Matriks Peran RBAC</h2>
        <p>Kelola akun operator internal maupun pengguna scope organisasi klien serta tinjau pemetaan izin pada setiap peran sistem.</p>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <section class="card">
      <div class="card-head">
        <h3>Daftar Pengguna ({{ filteredUsers.length }})</h3>
        <span class="pill-badge" data-tone="lavender"><Users :size="12" /> {{ filteredUsers.length }} AKUN</span>
      </div>
      <table class="data-table">
        <thead>
          <tr><th>Nama</th><th>Email</th><th>Peran</th><th>Scope Sekolah</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="u in filteredUsers" :key="u.id">
            <td>{{ u.name }}</td>
            <td>{{ u.email }}</td>
            <td><code>{{ u.role }}</code> ({{ u.role_label }})</td>
            <td>{{ u.organization?.name || 'Internal Vendor' }}</td>
            <td><span class="status-badge" :data-status="u.is_active ? 'active' : 'revoked'">{{ u.is_active ? 'aktif' : 'nonaktif' }}</span></td>
            <td>
              <button v-if="hasPermission('users.manage')" type="button" class="btn-small" @click="toggleActive(u)">
                {{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="card">
      <div class="card-head"><h3>Matriks Peran RBAC</h3></div>
      <table class="data-table">
        <thead>
          <tr><th>Peran</th><th>Scope</th><th>Deskripsi</th><th>Izin</th></tr>
        </thead>
        <tbody>
          <tr v-for="(info, key) in rolesMap" :key="key">
            <td><code>{{ key }}</code><div class="sub-text">{{ info.label }}</div></td>
            <td>{{ info.scope }}</td>
            <td>{{ info.description }}</td>
            <td class="perms-cell">
              <span v-for="p in info.permissions" :key="p" class="perm-chip">{{ p }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <UserFormModal
      :open="showUserModal"
      :roles-map="rolesMap"
      :organizations="organizations"
      @close="showUserModal = false"
      @saved="handleSaved"
    />
  </section>
</template>
