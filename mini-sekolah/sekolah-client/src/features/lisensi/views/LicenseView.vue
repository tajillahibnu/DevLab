<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { KeyRound, RefreshCw, ShieldCheck, Upload } from 'lucide-vue-next';
import { AppButton, AppSelect, AppTableWidgetMenu, AppTextArea, AppTextField } from '@/components/ui';
import { apiFetch, refreshPrintStatus } from '@/lib/api';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const statusData = ref<any>(null);
const requestCode = ref('');
const ledgers = ref<any[]>([]);
const outbox = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const configForm = reactive({
  school_name: '',
  npsn: '',
  installation_uid: '',
  connectivity_mode: 'offline' as 'offline' | 'online',
  monitoring_base_url: '',
  api_token: '',
  public_key_pem: '',
});

const offlinePayload = ref('');
const onlineClaimToken = ref('');

useHeaderWidgets(() =>
  statusData.value
    ? [
        {
          id: 'uid',
          label: 'UID INSTALASI',
          value: statusData.value.setting.installation_uid,
          meta: 'Identitas server sekolah',
          tone: 'blue',
          icon: KeyRound,
          mono: true,
        },
        {
          id: 'connectivity',
          label: 'MODE KONEKTIVITAS',
          value: String(statusData.value.setting.connectivity_mode || '').toUpperCase(),
          meta: 'Offline LAN vs Online',
          tone: 'lavender',
          icon: ShieldCheck,
        },
        {
          id: 'license-status',
          label: 'STATUS LISENSI',
          value: String(statusData.value.setting.license_status || '').toUpperCase(),
          meta: 'Print Gate otomatis',
          tone: statusData.value.setting.license_status === 'active' ? 'mint' : 'pink',
          icon: ShieldCheck,
        },
        {
          id: 'quota',
          label: 'KUOTA / BERLAKU',
          value:
            statusData.value.setting.active_plan_type === 'balance'
              ? `${statusData.value.setting.local_balance} dokumen`
              : statusData.value.setting.expires_at
                ? new Date(statusData.value.setting.expires_at).toLocaleDateString('id-ID')
                : 'Belum aktif',
          meta: `Outbox pending: ${statusData.value.pending_outbox_count ?? 0}`,
          tone: 'peach',
          icon: RefreshCw,
        },
      ]
    : [],
);

async function loadAll() {
  error.value = '';
  try {
    const [st, led] = await Promise.all([apiFetch('/api/license/status'), apiFetch('/api/license/ledgers')]);
    statusData.value = st;
    ledgers.value = led.ledgers;
    outbox.value = led.outbox;

    configForm.school_name = st.setting.school_name;
    configForm.npsn = st.setting.npsn || '';
    configForm.installation_uid = st.setting.installation_uid;
    configForm.connectivity_mode = st.setting.connectivity_mode;
    configForm.monitoring_base_url = st.setting.monitoring_base_url || '';
  } catch (err: any) {
    error.value = err.message;
  }
}

async function saveConfig() {
  error.value = '';
  try {
    await apiFetch('/api/license/config', { method: 'PATCH', body: JSON.stringify(configForm) });
    configForm.api_token = '';
    notice.value = 'Konfigurasi instalasi sekolah disimpan.';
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
  try {
    await apiFetch('/api/license/activate-offline', {
      method: 'POST',
      body: JSON.stringify({ signed_payload: offlinePayload.value, public_key_pem: configForm.public_key_pem || null }),
    });
    offlinePayload.value = '';
    notice.value = 'Aktivasi ES256 berhasil diterapkan. Print Gate terbuka!';
    await loadAll();
    await refreshPrintStatus();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function claimOnline() {
  error.value = '';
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

async function syncOutbox() {
  error.value = '';
  try {
    const res = await apiFetch('/api/license/sync-outbox', { method: 'POST' });
    notice.value = `Sinkronisasi outbox selesai (Tersinkron: ${res.sync_result.synced}, Gagal: ${res.sync_result.failed}).`;
    await loadAll();
    await refreshPrintStatus();
  } catch (err: any) {
    error.value = err.message;
  }
}

onMounted(loadAll);
</script>

<template>
  <section class="page-stack">
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row" style="justify-content:flex-end">
      <div class="row-actions">
        <AppButton size="sm" variant="secondary" @click="syncOutbox"><Upload :size="14" /> Sinkronkan Outbox</AppButton>
        <button type="button" class="btn-icon-only" title="Segarkan" @click="loadAll"><RefreshCw :size="15" /></button>
        <AppTableWidgetMenu />
      </div>
    </div>

    <div class="grid-2">
      <section class="card">
        <div class="card-head">
          <h3>Konfigurasi Server Sekolah</h3>
          <span class="pill-badge" data-tone="blue">ON-PREMISE</span>
        </div>
        <div class="form-stack">
          <AppTextField v-model.trim="configForm.school_name" label="Nama Sekolah *" />
          <AppTextField v-model.trim="configForm.npsn" label="NPSN" />
          <AppTextField v-model.trim="configForm.installation_uid" label="UID Instalasi *" />
          <AppSelect
            v-model="configForm.connectivity_mode"
            label="Mode Konektivitas"
            :options="[
              { value: 'offline', label: 'Offline LAN (Kontrak)' },
              { value: 'online', label: 'Online Internet (Kuota / Kontrak)' },
            ]"
          />
          <AppTextField v-model.trim="configForm.monitoring_base_url" label="URL Monitoring Sekolah (Opsional)" placeholder="http://127.0.0.1:8001" />
          <AppTextField v-model.trim="configForm.api_token" label="API Token Instalasi (Opsional)" placeholder="inst_..." />
          <AppTextArea v-model.trim="configForm.public_key_pem" label="Public Key ES256 (PEM)" :rows="3" placeholder="-----BEGIN PUBLIC KEY-----" />
          <AppButton variant="primary" @click="saveConfig">Simpan Konfigurasi</AppButton>
        </div>
      </section>

      <section class="card">
        <div class="card-head">
          <h3>Aktivasi Lisensi ES256</h3>
          <span class="pill-badge" data-tone="mint">PRINT GATE</span>
        </div>
        <div class="form-stack">
          <div>
            <AppButton size="sm" variant="secondary" @click="generateReqCode">Buat Request Code</AppButton>
            <AppTextArea v-if="requestCode" v-model="requestCode" label="Request Code Sekolah" :rows="3" readonly style="margin-top:8px" />
          </div>
          <AppTextArea v-model.trim="offlinePayload" label="Tempel Token Aktivasi ES256 (Offline / Manual)" :rows="4" placeholder="eyJ..." />
          <AppButton variant="primary" :disabled="!offlinePayload" @click="activateOffline">Terapkan Aktivasi Offline</AppButton>

          <hr style="border:0;border-top:1px solid var(--border-soft);margin:8px 0" />
          <AppTextField v-model.trim="onlineClaimToken" label="Claim Token Online (clm_...)" placeholder="clm_..." />
          <AppButton variant="secondary" :disabled="!onlineClaimToken" @click="claimOnline">Claim Aktivasi Online</AppButton>
        </div>
      </section>
    </div>

    <section class="card">
      <div class="card-head">
        <h3>Riwayat Pemakaian Kuota Lokal ({{ ledgers.length }})</h3>
        <span class="pill-badge" data-tone="lavender">LEDGER LOKAL</span>
      </div>
      <table class="tbl">
        <thead>
          <tr><th>Waktu</th><th>Event</th><th>Referensi</th><th>Perubahan</th><th>Saldo</th><th>Catatan</th></tr>
        </thead>
        <tbody>
          <tr v-for="l in ledgers" :key="l.id">
            <td class="mono">{{ new Date(l.created_at).toLocaleString('id-ID') }}</td>
            <td><span class="pill-badge" :data-tone="l.event_type === 'grant' ? 'mint' : 'peach'">{{ l.event_type }}</span></td>
            <td class="mono">{{ l.reference_code || '—' }}</td>
            <td class="mono">{{ l.delta > 0 ? `+${l.delta}` : l.delta }}</td>
            <td class="mono">{{ l.balance_before }} → {{ l.balance_after }}</td>
            <td>{{ l.note || '—' }}</td>
          </tr>
        </tbody>
      </table>
    </section>
  </section>
</template>
