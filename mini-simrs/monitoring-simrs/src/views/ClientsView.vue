<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { apiFetch, formatDateTime, hasPermission } from '../lib/api';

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

    <div class="two-col" v-if="hasPermission('organizations.manage') || hasPermission('installations.manage')">
      <form v-if="hasPermission('organizations.manage')" class="surface-card form-card" @submit.prevent="createOrg">
        <h3>Tambah Klinik / Rumah Sakit</h3>
        <div class="form-grid">
          <label>Nama Faskes<input v-model.trim="orgForm.name" required placeholder="RSUD / Klinik Pratama" /></label>
          <label>Tipe
            <select v-model="orgForm.facility_type">
              <option value="klinik">Klinik</option>
              <option value="rs">Rumah Sakit</option>
            </select>
          </label>
          <label>Email<input v-model.trim="orgForm.email" type="email" placeholder="it@faskes.id" /></label>
          <label>Telepon<input v-model.trim="orgForm.phone" placeholder="021-..." /></label>
        </div>
        <label>Alamat<input v-model.trim="orgForm.address" placeholder="Alamat lengkap" /></label>
        <button class="btn-primary" type="submit">Simpan Faskes</button>
      </form>

      <form v-if="hasPermission('installations.manage')" class="surface-card form-card" @submit.prevent="createInst">
        <h3>Daftarkan Instalasi Server Klien</h3>
        <div class="form-grid">
          <label>Klinik / RS
            <select v-model="instForm.organization_id" required>
              <option v-for="org in organizations" :key="org.id" :value="org.id">{{ org.name }} ({{ org.code }})</option>
            </select>
          </label>
          <label>Nama Server / Unit<input v-model.trim="instForm.name" required placeholder="Server Utama LAN" /></label>
          <label>Mode Konektivitas
            <select v-model="instForm.connectivity_mode">
              <option value="offline">Offline LAN (Hanya Kontrak Masa Berlaku)</option>
              <option value="online">Online Internet (Saldo & Kontrak)</option>
            </select>
          </label>
          <label>Catatan Hardware<input v-model.trim="instForm.hardware_notes" placeholder="Spec server, kiosk, printer" /></label>
        </div>
        <button class="btn-primary" type="submit">Daftarkan Instalasi</button>
      </form>
    </div>

    <section class="surface-card">
      <div class="card-head">
        <h3>Daftar Faskes ({{ organizations.length }})</h3>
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
  </section>
</template>
