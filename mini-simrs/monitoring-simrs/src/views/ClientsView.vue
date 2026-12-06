<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import AppModal from '../components/AppModal.vue';
import { HisGroupField, HisSelect, HisTextField } from '../components/his';
import { apiFetch, formatDateTime, hasPermission } from '../lib/api';

const showOrgModal = ref(false);
const showInstModal = ref(false);
const instGroupPopup = ref<'org' | 'spec' | null>(null);

const organizations = ref<any[]>([]);
const installations = ref<any[]>([]);
const error = ref('');
const notice = ref('');
const rotatedToken = ref<{ uid: string; token: string } | null>(null);

const orgForm = reactive({
  name: '',
  facility_type: 'klinik' as 'klinik' | 'rs',
  email: '',
  phone: '',
  address: '',
});

const instForm = reactive({
  organization_id: '' as string | number,
  name: '',
  connectivity_mode: 'offline' as 'offline' | 'online',
  hardware_notes: '',
});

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
    if (!instForm.organization_id && organizations.value.length) {
      instForm.organization_id = organizations.value[0].id;
    }
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createOrg() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/organizations', { method: 'POST', body: JSON.stringify(orgForm) });
    orgForm.name = '';
    orgForm.email = '';
    orgForm.phone = '';
    orgForm.address = '';
    showOrgModal.value = false;
    notice.value = 'Faskes berhasil ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createInst() {
  error.value = '';
  notice.value = '';
  rotatedToken.value = null;
  try {
    const res = await apiFetch<{ installation: any; api_token: string | null }>('/api/installations', {
      method: 'POST',
      body: JSON.stringify({ ...instForm, organization_id: Number(instForm.organization_id) }),
    });
    instForm.name = '';
    instForm.hardware_notes = '';
    showInstModal.value = false;
    instGroupPopup.value = null;
    notice.value = 'Instalasi baru berhasil didaftarkan.';
    if (res.api_token) {
      rotatedToken.value = { uid: res.installation.installation_uid, token: res.api_token };
    }
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function rotateToken(inst: any) {
  error.value = '';
  rotatedToken.value = null;
  try {
    const res = await apiFetch<{ installation: any; api_token: string }>(`/api/installations/${inst.id}/rotate-token`, {
      method: 'POST',
    });
    rotatedToken.value = { uid: res.installation.installation_uid, token: res.api_token };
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

onMounted(loadAll);
</script>

<template>
  <section class="panel-stack">
    <p v-if="error" class="alert-error">{{ error }}</p>
    <p v-if="notice" class="alert-success">{{ notice }}</p>

    <div v-if="rotatedToken" class="secret-banner">
      <strong>API Token Instalasi Online ({{ rotatedToken.uid }}) — Simpan sekarang, hanya tampil sekali:</strong>
      <code>{{ rotatedToken.token }}</code>
    </div>

    <section class="surface-card">
      <div class="card-head">
        <h3>Daftar Faskes ({{ organizations.length }})</h3>
        <div class="actions-cell">
          <button v-if="hasPermission('organizations.manage')" type="button" class="btn-primary" @click="showOrgModal = true">+ Tambah Faskes</button>
          <button v-if="hasPermission('installations.manage')" type="button" class="btn-outline-dark" @click="showInstModal = true">+ Daftarkan Instalasi</button>
        </div>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama</th>
            <th>Tipe</th>
            <th>Kontak</th>
            <th>Instalasi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="org in organizations" :key="org.id">
            <td><code>{{ org.code }}</code></td>
            <td>{{ org.name }}</td>
            <td>{{ org.facility_type.toUpperCase() }}</td>
            <td>{{ org.email || '-' }} · {{ org.phone || '-' }}</td>
            <td>{{ org.installations_count ?? '-' }}</td>
          </tr>
        </tbody>
      </table>
    </section>

    <section class="surface-card">
      <div class="card-head">
        <h3>Instalasi SIMRS Client ({{ installations.length }})</h3>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>UID & Nama</th>
            <th>Faskes</th>
            <th>Mode</th>
            <th>Lisensi / Saldo</th>
            <th>Catatan Hardware</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="inst in installations" :key="inst.id">
            <td>
              <code>{{ inst.installation_uid }}</code>
              <div class="sub-text">{{ inst.name }}</div>
            </td>
            <td>{{ inst.organization?.name }}</td>
            <td>
              <span class="status-badge" :data-status="inst.connectivity_mode">{{ inst.connectivity_mode }}</span>
              <div class="sub-text" v-if="inst.last_seen_at">Last seen: {{ formatDateTime(inst.last_seen_at) }}</div>
            </td>
            <td>
              <span class="status-badge" :data-status="inst.license_status">{{ inst.license_status }}</span>
              <div class="sub-text" v-if="inst.active_plan_type === 'balance'">Saldo: {{ inst.current_balance }} kunjungan</div>
              <div class="sub-text" v-else-if="inst.expires_at">Berlaku s/d {{ formatDateTime(inst.expires_at) }}</div>
            </td>
            <td>
              <div v-if="editingHardwareId === inst.id" class="inline-edit">
                <input v-model="hardwareDraft" />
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

    <AppModal :open="showOrgModal" title="Tambah Klinik / Rumah Sakit" @close="showOrgModal = false">
      <form id="mon-org-form" class="form-card" @submit.prevent="createOrg">
        <HisTextField v-model.trim="orgForm.name" label="Nama Faskes" placeholder="RSUD / Klinik Pratama" required />
        <HisSelect
          v-model="orgForm.facility_type"
          label="Tipe Faskes"
          :options="[
            { value: 'klinik', label: 'Klinik' },
            { value: 'rs', label: 'Rumah Sakit' },
          ]"
        />
        <HisTextField v-model.trim="orgForm.email" type="email" label="Email" placeholder="it@faskes.id" />
        <HisTextField v-model.trim="orgForm.phone" type="tel" label="Telepon" placeholder="021-..." />
        <HisTextField v-model.trim="orgForm.address" label="Alamat Lengkap" placeholder="Jalan, Kota, Provinsi" />
      </form>
      <template #footer>
        <button type="button" class="btn-outline-dark" @click="showOrgModal = false">Batal</button>
        <button type="submit" form="mon-org-form" class="btn-primary">Simpan Faskes</button>
      </template>
    </AppModal>

    <AppModal :open="showInstModal" title="Daftarkan Instalasi Server Klien" @close="showInstModal = false; instGroupPopup = null">
      <div class="form-card">
        <HisGroupField
          title="1. Klinik / RS & Nama Server"
          :has-data="Boolean(instForm.organization_id || instForm.name)"
          badge="Wajib"
          :items="[
            { label: 'Faskes', value: organizations.find((o) => o.id === instForm.organization_id)?.name || '-' },
            { label: 'Nama Server / Unit', value: instForm.name || '-' },
          ]"
          @open="instGroupPopup = 'org'"
        />
        <HisGroupField
          title="2. Konektivitas & Spesifikasi Hardware"
          :has-data="Boolean(instForm.connectivity_mode || instForm.hardware_notes)"
          :items="[
            { label: 'Mode Konektivitas', value: instForm.connectivity_mode.toUpperCase() },
            { label: 'Catatan Hardware', value: instForm.hardware_notes || '-' },
          ]"
          @open="instGroupPopup = 'spec'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-outline-dark" @click="showInstModal = false; instGroupPopup = null">Batal</button>
        <button type="button" class="btn-primary" @click="createInst">Daftarkan Instalasi</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(instGroupPopup)"
      nested
      show-back
      :title="instGroupPopup === 'org' ? 'Klinik / RS & Nama Server' : 'Konektivitas & Hardware'"
      @back="instGroupPopup = null"
      @close="instGroupPopup = null"
    >
      <div v-if="instGroupPopup === 'org'" class="form-card">
        <HisSelect
          v-model="instForm.organization_id"
          label="Klinik / RS"
          searchable
          :options="organizations.map((org) => ({ value: org.id, label: `${org.name} (${org.code})` }))"
        />
        <HisTextField v-model.trim="instForm.name" label="Nama Server / Unit" placeholder="Server Utama LAN" required />
      </div>
      <div v-else-if="instGroupPopup === 'spec'" class="form-card">
        <HisSelect
          v-model="instForm.connectivity_mode"
          label="Mode Konektivitas"
          :options="[
            { value: 'offline', label: 'Offline LAN', subtitle: 'Hanya kontrak masa berlaku' },
            { value: 'online', label: 'Online Internet', subtitle: 'Saldo kunjungan & kontrak' },
          ]"
        />
        <HisTextField v-model.trim="instForm.hardware_notes" label="Catatan Hardware" placeholder="Spec server, kiosk, printer" />
      </div>
      <template #footer>
        <button type="button" class="btn-primary" @click="instGroupPopup = null">Simpan Bagian</button>
      </template>
    </AppModal>
  </section>
</template>
