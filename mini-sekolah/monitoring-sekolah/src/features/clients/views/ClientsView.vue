<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { School, Server } from 'lucide-vue-next';
import { AppInput, PageHeader } from '@/components/ui';
import { apiFetch, formatDateTime, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import InstallationFormModal from '../components/InstallationFormModal.vue';
import OrganizationFormModal from '../components/OrganizationFormModal.vue';

const showOrgModal = ref(false);
const showInstModal = ref(false);

const organizations = ref<any[]>([]);
const installations = ref<any[]>([]);
const error = ref('');
const notice = ref('');
const rotatedToken = ref<{ uid: string; token: string } | null>(null);

const editingHardwareId = ref<number | null>(null);
const hardwareDraft = ref('');

async function loadAll() {
  error.value = '';
  try {
    const [orgRes, instRes] = await Promise.all([
      apiFetch<{ organizations: any[] }>('/api/organizations'),
      apiFetch<{ installations: any[] }>('/api/installations'),
    ]);
    organizations.value = orgRes.organizations;
    installations.value = instRes.installations;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function handleOrgSaved(message: string) {
  notice.value = message;
  await loadAll();
}

async function handleInstSaved(payload: { message: string; rotatedToken: { uid: string; token: string } | null }) {
  notice.value = payload.message;
  rotatedToken.value = payload.rotatedToken;
  await loadAll();
}

async function rotateToken(inst: any) {
  error.value = '';
  rotatedToken.value = null;
  try {
    const res = await apiFetch<{ plain_api_token?: string; api_token?: string }>(`/api/installations/${inst.id}/rotate-token`, {
      method: 'POST',
    });
    rotatedToken.value = { uid: inst.installation_uid, token: res.plain_api_token || res.api_token || '' };
    notice.value = `Token API untuk ${inst.name} berhasil dirotasi.`;
  } catch (err: any) {
    error.value = err.message;
  }
}

function startHardwareEdit(inst: any) {
  editingHardwareId.value = inst.id;
  hardwareDraft.value = inst.hardware_notes || '';
}

async function saveHardwareNotes(inst: any) {
  error.value = '';
  try {
    await apiFetch(`/api/installations/${inst.id}`, {
      method: 'PATCH',
      body: JSON.stringify({ hardware_notes: hardwareDraft.value }),
    });
    editingHardwareId.value = null;
    notice.value = 'Catatan hardware diperbarui.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

const searchQuery = useHeaderSearch('Cari sekolah, NPSN, kode, atau instalasi...');

const filteredOrganizations = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return organizations.value;
  return organizations.value.filter((org) =>
    [org.code, org.npsn, org.name, org.school_level, org.email, org.phone]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredInstallations = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return installations.value;
  return installations.value.filter((inst) =>
    [
      inst.installation_uid,
      inst.name,
      inst.organization?.name,
      inst.connectivity_mode,
      inst.license_status,
      inst.hardware_notes,
    ]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

onMounted(loadAll);

useHeaderCreateActions(() => {
  const actions = [];
  if (hasPermission('organizations.manage')) {
    actions.push({
      id: 'org',
      label: 'Tambah Sekolah',
      subtitle: 'Daftarkan sekolah atau yayasan baru',
      icon: School,
      onClick: () => {
        showOrgModal.value = true;
      },
    });
  }
  if (hasPermission('installations.manage')) {
    actions.push({
      id: 'inst',
      label: 'Daftarkan Instalasi',
      subtitle: 'Tambahkan node server Sekolah Client lokal',
      icon: Server,
      onClick: () => {
        showInstModal.value = true;
      },
    });
  }
  return actions;
});
</script>

<template>
  <section class="stack">
    <PageHeader />

    <div class="hero-banner">
      <div>
        <span class="hero-eyebrow">MANAJEMEN SEKOLAH &amp; INSTALASI LOKAL</span>
        <h2>Sekolah, Yayasan &amp; Server Klien</h2>
        <p>Kelola direktori sekolah (SD/SMP/SMA/SMK), pendaftaran node server Sekolah Client offline/online, catatan kesiapan hardware, dan rotasi token API.</p>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div v-if="rotatedToken" class="secret-banner">
      <strong>API Token Instalasi Online ({{ rotatedToken.uid }}) — Simpan sekarang, hanya tampil sekali:</strong>
      <code>{{ rotatedToken.token }}</code>
    </div>

    <section class="card">
      <div class="card-head">
        <h3>Daftar Sekolah &amp; Yayasan ({{ filteredOrganizations.length }})</h3>
        <span class="pill-badge" data-tone="mint"><School :size="12" /> {{ filteredOrganizations.length }} SEKOLAH</span>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>Kode / NPSN</th>
            <th>Nama</th>
            <th>Jenjang</th>
            <th>Kontak</th>
            <th>Instalasi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="org in filteredOrganizations" :key="org.id">
            <td>
              <code>{{ org.code }}</code>
              <div v-if="org.npsn" class="sub-text">NPSN: {{ org.npsn }}</div>
            </td>
            <td>{{ org.name }}</td>
            <td>{{ String(org.school_level || '').toUpperCase() }}</td>
            <td>{{ org.email || '-' }} · {{ org.phone || '-' }}</td>
            <td>{{ org.installations_count ?? '-' }}</td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="card">
      <div class="card-head">
        <h3>Instalasi Sekolah Client ({{ filteredInstallations.length }})</h3>
        <span class="pill-badge" data-tone="blue"><Server :size="12" /> {{ filteredInstallations.length }} SERVER</span>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>UID &amp; Nama</th>
            <th>Sekolah</th>
            <th>Mode</th>
            <th>Lisensi / Saldo</th>
            <th>Catatan Hardware</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="inst in filteredInstallations" :key="inst.id">
            <td>
              <code>{{ inst.installation_uid }}</code>
              <div class="sub-text">{{ inst.name }}</div>
            </td>
            <td>{{ inst.organization?.name }}</td>
            <td>
              <span class="status-badge" :data-status="inst.connectivity_mode">{{ inst.connectivity_mode }}</span>
              <div v-if="inst.last_seen_at" class="sub-text">Last seen: {{ formatDateTime(inst.last_seen_at) }}</div>
            </td>
            <td>
              <span class="status-badge" :data-status="inst.license_status">{{ inst.license_status }}</span>
              <div v-if="inst.active_plan_type === 'balance'" class="sub-text">Saldo: {{ inst.current_balance }} kuota</div>
              <div v-else-if="inst.expires_at" class="sub-text">Berlaku s/d {{ formatDateTime(inst.expires_at) }}</div>
            </td>
            <td>
              <div v-if="editingHardwareId === inst.id" class="inline-edit">
                <AppInput v-model="hardwareDraft" size="sm" placeholder="Catatan hardware..." />
                <button type="button" class="btn-small" @click="saveHardwareNotes(inst)">Simpan</button>
              </div>
              <span v-else>{{ inst.hardware_notes || '—' }}</span>
            </td>
            <td class="actions-cell">
              <button v-if="hasPermission('installations.hardware')" type="button" class="btn-small" @click="startHardwareEdit(inst)">
                Hardware
              </button>
              <button
                v-if="inst.connectivity_mode === 'online' && hasPermission('installations.manage')"
                type="button"
                class="btn-small"
                @click="rotateToken(inst)"
              >
                Rotasi Token
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <OrganizationFormModal :open="showOrgModal" @close="showOrgModal = false" @saved="handleOrgSaved" />
    <InstallationFormModal
      :open="showInstModal"
      :organizations="organizations"
      @close="showInstModal = false"
      @saved="handleInstSaved"
    />
  </section>
</template>
