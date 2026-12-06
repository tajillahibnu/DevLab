<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import AppModal from '../components/AppModal.vue';
import { HisSelect, HisTextField } from '../components/his';
import { apiFetch, hasPermission } from '../lib/api';

const showUserModal = ref(false);

const users = ref<any[]>([]);
const organizations = ref<any[]>([]);
const rolesMap = ref<Record<string, { label: string; scope: string; description: string; permissions: string[] }>>({});
const error = ref('');
const notice = ref('');

const form = reactive({
  name: '',
  email: '',
  password: '',
  role: 'admin',
  organization_id: '' as string | number,
});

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

async function createUser() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/users', {
      method: 'POST',
      body: JSON.stringify({
        ...form,
        organization_id: form.role === 'client' && form.organization_id ? Number(form.organization_id) : null,
      }),
    });
    form.name = '';
    form.email = '';
    form.password = '';
    showUserModal.value = false;
    notice.value = 'Pengguna baru berhasil ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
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

onMounted(loadAll);
</script>

<template>
  <section class="panel-stack">
    <p v-if="error" class="alert-error">{{ error }}</p>
    <p v-if="notice" class="alert-success">{{ notice }}</p>

    <section class="surface-card">
      <div class="card-head">
        <h3>Daftar Pengguna ({{ users.length }})</h3>
        <button v-if="hasPermission('users.manage')" type="button" class="btn-primary" @click="showUserModal = true">+ Tambah Pengguna</button>
      </div>
      <table class="data-table">
        <thead>
          <tr><th>Nama</th><th>Email</th><th>Peran</th><th>Scope Faskes</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="u in users" :key="u.id">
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

    <section class="surface-card">
      <div class="card-head"><h3>Matriks 9 Peran RBAC</h3></div>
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

    <AppModal :open="showUserModal" title="Tambah Pengguna & Peran RBAC" @close="showUserModal = false">
      <form id="mon-user-form" class="form-card" @submit.prevent="createUser">
        <HisTextField v-model.trim="form.name" label="Nama Pengguna" placeholder="Nama lengkap" required />
        <HisTextField v-model.trim="form.email" type="email" label="Email" placeholder="nama@organisasi.id" required />
        <HisTextField v-model="form.password" type="password" show-password-toggle :clearable="false" minlength="8" label="Kata Sandi (min 8 karakter)" required />
        <HisSelect
          v-model="form.role"
          label="Peran (RBAC)"
          :options="Object.entries(rolesMap).map(([key, info]) => ({ value: key, label: info.label, subtitle: info.scope }))"
        />
        <HisSelect
          v-if="form.role === 'client'"
          v-model="form.organization_id"
          label="Organisasi RS/Klinik (Wajib untuk Client)"
          placeholder="Pilih Faskes"
          searchable
          :options="organizations.map((org) => ({ value: org.id, label: org.name, subtitle: org.code }))"
        />
      </form>
      <template #footer>
        <button type="button" class="btn-outline-dark" @click="showUserModal = false">Batal</button>
        <button type="submit" form="mon-user-form" class="btn-primary">Simpan Pengguna</button>
      </template>
    </AppModal>
  </section>
</template>
