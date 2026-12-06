<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { apiFetch, refreshPrintStatus } from '../lib/api';

const statusData = ref<any>(null);
const requestCode = ref('');
const ledgers = ref<any[]>([]);
const outbox = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const configForm = reactive({
  facility_name: '',
  installation_uid: '',
  connectivity_mode: 'offline' as 'offline' | 'online',
  monitoring_base_url: '',
  api_token: '',
  public_key_pem: '',
});

const offlinePayload = ref('');
const onlineClaimToken = ref('');

async function loadAll() {
  error.value = '';
  try {
    const [st, led] = await Promise.all([
      apiFetch('/api/license/status'),
      apiFetch('/api/license/ledgers'),
    ]);
    statusData.value = st;
    ledgers.value = led.ledgers;
    outbox.value = led.outbox;

    configForm.facility_name = st.setting.facility_name;
    configForm.installation_uid = st.setting.installation_uid;
    configForm.connectivity_mode = st.setting.connectivity_mode;
    configForm.monitoring_base_url = st.setting.monitoring_base_url || '';
    configForm.public_key_pem = st.setting.public_key_pem || '';
  } catch (err: any) {
    error.value = err.message;
  }
}

async function saveConfig() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/license/config', { method: 'PATCH', body: JSON.stringify(configForm) });
    configForm.api_token = '';
    notice.value = 'Konfigurasi instalasi disimpan.';
    await loadAll();
    await refreshPrintStatus();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function generateReqCode() {
  error.value = '';
  try {
    const res = await apiFetch<{ request_code: string }>('/api/license/request-code');
    requestCode.value = res.request_code;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function activateOffline() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/license/activate-offline', {
      method: 'POST',
      body: JSON.stringify({ signed_payload: offlinePayload.value, public_key_pem: configForm.public_key_pem || null }),
    });
    offlinePayload.value = '';
    notice.value = 'Lisensi berhasil diaktifkan secara offline (ES256 terverifikasi).';
    await loadAll();
    await refreshPrintStatus();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function handleLicUpload(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file) return;
  offlinePayload.value = (await file.text()).trim();
}

async function claimOnline() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/license/claim-online', {
      method: 'POST',
      body: JSON.stringify({ claim_token: onlineClaimToken.value }),
    });
    onlineClaimToken.value = '';
    notice.value = 'Aktivasi online berhasil di-claim.';
    await loadAll();
    await refreshPrintStatus();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function syncOutboxNow() {
  error.value = '';
  try {
    const res = await apiFetch('/api/license/sync-outbox', { method: 'POST' });
    notice.value = `Sinkronisasi selesai — synced: ${res.sync_result.synced}, failed: ${res.sync_result.failed}`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

onMounted(loadAll);
</script>

<template>
  <section class="stack">
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="card" v-if="statusData">
      <h3>Status Lisensi & Print Gate</h3>
      <div class="kpi-row">
        <div><small>UID INSTALASI</small><strong>{{ statusData.setting.installation_uid }}</strong></div>
        <div><small>MODE</small><strong>{{ statusData.setting.connectivity_mode.toUpperCase() }}</strong></div>
        <div><small>STATUS LISENSI</small><strong>{{ statusData.setting.license_status.toUpperCase() }}</strong></div>
        <div>
          <small>KUOTA / BERLAKU</small>
          <strong>
            {{ statusData.setting.active_plan_type === 'balance' ? `${statusData.setting.local_balance} kunjungan` : (statusData.setting.expires_at ? new Date(statusData.setting.expires_at).toLocaleDateString('id-ID') : 'Belum aktif') }}
          </strong>
        </div>
      </div>
    </div>

    <div class="two-col">
      <form class="card form-stack" @submit.prevent="saveConfig">
        <h3>1. Identitas Server & Kunci Publik ES256</h3>
        <label>Nama Faskes<input v-model.trim="configForm.facility_name" required /></label>
        <label>Installation UID (samakan dengan monitoring-simrs)<input v-model.trim="configForm.installation_uid" required /></label>
        <label>Mode Konektivitas
          <select v-model="configForm.connectivity_mode">
            <option value="offline">Offline LAN (Kontrak Masa Berlaku)</option>
            <option value="online">Online Internet (Saldo & Kontrak)</option>
          </select>
        </label>
        <label>URL Monitoring SIMRS (untuk mode online)<input v-model.trim="configForm.monitoring_base_url" placeholder="http://127.0.0.1:8001" /></label>
        <label>API Token Sinkronisasi (opsional, untuk potong saldo online)<input v-model.trim="configForm.api_token" placeholder="Tempel jika merotasi token" /></label>
        <label>Public Key PEM ES256 (dari monitoring-simrs)<textarea v-model.trim="configForm.public_key_pem" rows="4"></textarea></label>
        <button class="btn-primary" type="submit">Simpan Konfigurasi</button>
      </form>

      <div class="stack">
        <div class="card form-stack">
          <h3>2. Jalur Offline — Request Code & Upload Secret (.lic)</h3>
          <button type="button" class="btn-secondary" @click="generateReqCode">Generate Request Code</button>
          <textarea v-if="requestCode" readonly :value="requestCode" rows="3"></textarea>
          <label>Upload File .lic <input type="file" accept=".lic,.txt" @change="handleLicUpload" /></label>
          <label>Atau Tempel Signed Secret Payload<textarea v-model.trim="offlinePayload" rows="3" placeholder="Tempel payload ES256 dari monitoring-simrs"></textarea></label>
          <button type="button" class="btn-primary" :disabled="!offlinePayload" @click="activateOffline">Aktivasi Offline</button>
        </div>

        <div class="card form-stack">
          <h3>3. Jalur Online — Direct Claim & Sinkronisasi Saldo</h3>
          <label>Online Claim Token<input v-model.trim="onlineClaimToken" placeholder="clm_..." /></label>
          <div class="row-actions">
            <button type="button" class="btn-primary" :disabled="!onlineClaimToken" @click="claimOnline">Claim Online</button>
            <button type="button" class="btn-secondary" @click="syncOutboxNow">Sinkronkan Outbox ({{ statusData?.outbox_pending || 0 }})</button>
          </div>
        </div>
      </div>
    </div>

    <div class="two-col">
      <div class="card">
        <h3>Riwayat Pemakaian Saldo Lokal</h3>
        <table class="tbl">
          <thead><tr><th>Event</th><th>Delta</th><th>Saldo</th><th>Catatan</th></tr></thead>
          <tbody>
            <tr v-for="l in ledgers" :key="l.id">
              <td><code>{{ l.event_type }}</code></td><td>{{ l.delta }}</td><td>{{ l.balance_before }} → {{ l.balance_after }}</td><td>{{ l.note }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="card">
        <h3>Antrean Sinkronisasi Saldo (Outbox)</h3>
        <table class="tbl">
          <thead><tr><th>Kunjungan</th><th>Status</th><th>Attempts</th></tr></thead>
          <tbody>
            <tr v-for="o in outbox" :key="o.id">
              <td><code>{{ o.idempotency_key }}</code></td><td>{{ o.status }}</td><td>{{ o.attempts }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</template>
