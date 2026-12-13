<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { KeyRound, RefreshCw, ShieldCheck, Upload } from 'lucide-vue-next';
import { AppDataTable, AppSelect, AppTableWidgetMenu, AppTextArea, AppTextField } from '@/components/ui';
import { apiFetch, refreshPrintStatus } from '@/lib/api';
import { useHeaderWidgets } from '@/lib/headerWidgets';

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

useHeaderWidgets(() =>
  statusData.value
    ? [
        {
          id: 'uid',
          label: 'UID INSTALASI',
          value: statusData.value.setting.installation_uid,
          meta: 'Identitas server lokal',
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
              ? `${statusData.value.setting.local_balance} kunjungan`
              : statusData.value.setting.expires_at
                ? new Date(statusData.value.setting.expires_at).toLocaleDateString('id-ID')
                : 'Belum aktif',
          meta: `Outbox pending: ${statusData.value.outbox_pending}`,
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
  try {
    await apiFetch('/api/license/activate-offline', {
      method: 'POST',
      body: JSON.stringify({ signed_payload: offlinePayload.value, public_key_pem: configForm.public_key_pem || null }),
    });
    offlinePayload.value = '';
    notice.value = 'Lisensi diaktifkan secara offline (ES256 terverifikasi).';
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
  try {
    await apiFetch('/api/license/claim-online', { method: 'POST', body: JSON.stringify({ claim_token: onlineClaimToken.value }) });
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

    <div class="two-col">
      <form class="card form-stack" @submit.prevent="saveConfig">
        <h3>1. Identitas Server & Kunci Publik ES256</h3>
        <AppTextField v-model.trim="configForm.facility_name" label="Nama Faskes" placeholder="RS Harapan Sehat" required />
        <AppTextField v-model.trim="configForm.installation_uid" label="Installation UID" placeholder="UID instalasi lokal" required />
        <AppSelect
          v-model="configForm.connectivity_mode"
          label="Mode Konektivitas"
          :options="[
            { value: 'offline', label: 'Offline LAN', subtitle: 'Kontrak Masa Berlaku tanpa internet' },
            { value: 'online', label: 'Online Internet', subtitle: 'Saldo kunjungan & sinkronisasi cloud' },
          ]"
        />
        <AppTextField v-model.trim="configForm.monitoring_base_url" label="URL Monitoring SIMRS" placeholder="http://127.0.0.1:8000" />
        <AppTextField v-model.trim="configForm.api_token" label="API Token Sinkronisasi" placeholder="Tempel jika merotasi token" />
        <AppTextArea v-model.trim="configForm.public_key_pem" label="Public Key PEM ES256" placeholder="-----BEGIN PUBLIC KEY-----" :rows="3" />
        <button class="btn-primary" type="submit">Simpan Konfigurasi</button>
      </form>

      <div class="stack">
        <div class="card form-stack">
          <h3>2. Jalur Offline — Request Code & Secret (.lic)</h3>
          <button type="button" class="btn-secondary" @click="generateReqCode">Generate Request Code</button>
          <AppTextArea v-if="requestCode" readonly :model-value="requestCode" :clearable="false" label="Request Code Instalasi" :rows="3" />
          <label>Upload File .lic <input type="file" accept=".lic,.txt" @change="handleLicUpload" /></label>
          <AppTextArea v-model.trim="offlinePayload" label="Signed Secret Payload" placeholder="Atau tempel payload secret .lic" :rows="3" />
          <button type="button" class="btn-primary" :disabled="!offlinePayload" @click="activateOffline"><Upload :size="14" /> Aktivasi Offline</button>
        </div>

        <div class="card form-stack">
          <h3>3. Jalur Online — Direct Claim & Sinkronisasi</h3>
          <AppTextField v-model.trim="onlineClaimToken" label="Online Claim Token" placeholder="clm_..." />
          <div class="row-actions">
            <button type="button" class="btn-primary" :disabled="!onlineClaimToken" @click="claimOnline">Claim Online</button>
            <button type="button" class="btn-secondary" @click="syncOutboxNow">Sinkronkan Outbox</button>
          </div>
        </div>
      </div>
    </div>

    <div class="two-col">
      <AppDataTable
        title="Riwayat Saldo Lokal"
        :badge="`${ledgers.length} Entri`"
        :is-empty="ledgers.length === 0"
        empty-text="Belum ada riwayat mutasi saldo."
        :shown-count="ledgers.length"
        :total-count="ledgers.length"
        item-label="mutasi"
      >
        <template #head-actions>
          <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
          <AppTableWidgetMenu />
        </template>
        <template #head>
          <tr><th>Event</th><th>Delta</th><th>Saldo</th><th>Catatan</th></tr>
        </template>
        <template #body>
          <tr v-for="l in ledgers" :key="l.id">
            <td><code>{{ l.event_type }}</code></td>
            <td class="mono-num">{{ l.delta }}</td>
            <td class="mono-num">{{ l.balance_before }} → {{ l.balance_after }}</td>
            <td>{{ l.note }}</td>
          </tr>
        </template>
      </AppDataTable>

      <AppDataTable
        title="Antrean Sinkronisasi Outbox"
        :badge="`${outbox.length} Item`"
        :is-empty="outbox.length === 0"
        empty-text="Antrean sinkronisasi kosong."
        :shown-count="outbox.length"
        :total-count="outbox.length"
        item-label="item"
      >
        <template #head>
          <tr><th>Kunjungan</th><th>Status</th><th>Attempts</th></tr>
        </template>
        <template #body>
          <tr v-for="o in outbox" :key="o.id">
            <td><code>{{ o.idempotency_key }}</code></td>
            <td><span class="pill-badge" :data-tone="o.status === 'synced' ? 'mint' : 'yellow'">{{ o.status }}</span></td>
            <td class="mono-num">{{ o.attempts }}</td>
          </tr>
        </template>
      </AppDataTable>
    </div>
  </section>
</template>
