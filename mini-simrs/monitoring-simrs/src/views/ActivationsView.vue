<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { apiFetch, formatDateTime, hasPermission } from '../lib/api';

const orders = ref<any[]>([]);
const activations = ref<any[]>([]);
const ledgers = ref<any[]>([]);
const signingKeys = ref<any[]>([]);
const error = ref('');
const notice = ref('');
const issuedOutput = ref<{ activation: any; claim_token: string | null } | null>(null);

const form = reactive({
  order_id: '' as string | number,
  channel: 'offline_secret' as 'offline_secret' | 'online_link',
  request_code_raw: '',
  remaining_balance_handling_note: '',
});

const verifiedOrders = computed(() => orders.value.filter((o) => o.payment_status === 'verified'));
const selectedOrder = computed(() => verifiedOrders.value.find((o) => o.id === Number(form.order_id)) || null);
const requiresBalanceNote = computed(() => (selectedOrder.value?.installation?.current_balance || 0) > 0);

async function loadAll() {
  error.value = '';
  try {
    const [ordRes, actRes, ledRes, keyRes] = await Promise.all([
      apiFetch<{ orders: any[] }>('/api/orders'),
      apiFetch<{ activations: any[] }>('/api/activations'),
      apiFetch<{ ledgers: any[] }>('/api/balance-ledgers'),
      apiFetch<{ signing_keys: any[] }>('/api/signing-keys'),
    ]);
    orders.value = ordRes.orders;
    activations.value = actRes.activations;
    ledgers.value = ledRes.ledgers;
    signingKeys.value = keyRes.signing_keys;
    if (!form.order_id && verifiedOrders.value.length) {
      form.order_id = verifiedOrders.value[0].id;
      syncChannelDefault();
    }
  } catch (err: any) {
    error.value = err.message;
  }
}

function syncChannelDefault() {
  if (selectedOrder.value?.installation?.connectivity_mode === 'offline') {
    form.channel = 'offline_secret';
  }
}

async function issueActivation() {
  error.value = '';
  notice.value = '';
  issuedOutput.value = null;
  try {
    const res = await apiFetch<{ activation: any; claim_token: string | null }>('/api/activations/issue', {
      method: 'POST',
      body: JSON.stringify({
        order_id: Number(form.order_id),
        channel: form.channel,
        request_code_raw: form.request_code_raw || null,
        remaining_balance_handling_note: form.remaining_balance_handling_note || null,
      }),
    });
    issuedOutput.value = res;
    form.request_code_raw = '';
    form.remaining_balance_handling_note = '';
    notice.value = `Aktivasi ${res.activation.activation_code} berhasil diterbitkan.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function revokeActivation(act: any) {
  const reason = window.prompt(`Masukkan alasan pencabutan aktivasi ${act.activation_code}:`);
  if (!reason) return;
  error.value = '';
  try {
    await apiFetch(`/api/activations/${act.id}/revoke`, {
      method: 'POST',
      body: JSON.stringify({ reason }),
    });
    notice.value = `Aktivasi ${act.activation_code} dicabut.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function rotateKey() {
  error.value = '';
  try {
    await apiFetch('/api/signing-keys/rotate', { method: 'POST' });
    notice.value = 'Kunci penandatanganan ES256 berhasil dirotasi.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function downloadSecretFile(act: any) {
  const blob = new Blob([act.signed_payload], { type: 'text/plain;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `${act.activation_code}.lic`;
  link.click();
  URL.revokeObjectURL(url);
}

async function copyText(text: string) {
  await navigator.clipboard?.writeText(text);
  notice.value = 'Disalin ke clipboard.';
}

onMounted(loadAll);
</script>

<template>
  <section class="panel-stack">
    <p v-if="error" class="alert-error">{{ error }}</p>
    <p v-if="notice" class="alert-success">{{ notice }}</p>

    <form v-if="hasPermission('activations.issue')" class="surface-card form-card" @submit.prevent="issueActivation">
      <h3>Terbitkan Secret Data / Link Aktivasi</h3>
      <div class="form-grid">
        <label>Order Terverifikasi
          <select v-model="form.order_id" required @change="syncChannelDefault">
            <option v-if="!verifiedOrders.length" value="" disabled>Belum ada order terverifikasi</option>
            <option v-for="ord in verifiedOrders" :key="ord.id" :value="ord.id">
              {{ ord.order_number }} · {{ ord.organization?.name }} · {{ ord.installation?.name }} ({{ ord.installation?.connectivity_mode }}) — {{ ord.package?.name }}
            </option>
          </select>
        </label>

        <label>Jalur Aktivasi
          <select v-model="form.channel">
            <option value="offline_secret">Secret Data Offline (Copy / File .lic)</option>
            <option value="online_link" :disabled="selectedOrder?.installation?.connectivity_mode === 'offline'">
              Link / Token Claim Online
            </option>
          </select>
        </label>
      </div>

      <label>Request Code dari simrs-client (Opsional — Base64URL/JSON)
        <textarea v-model.trim="form.request_code_raw" rows="2" placeholder="Tempel request code dari server RS jika ada"></textarea>
      </label>

      <label>
        Catatan Penanganan Saldo Sisa
        <span v-if="requiresBalanceNote" class="req-badge">WAJIB — Sisa saldo saat ini: {{ selectedOrder?.installation?.current_balance }}</span>
        <textarea
          v-model.trim="form.remaining_balance_handling_note"
          rows="2"
          :required="requiresBalanceNote"
          placeholder="Contoh: Sisa saldo dihapus & diselesaikan manual via potongan invoice / kompensasi finance."
        ></textarea>
      </label>

      <button class="btn-primary" type="submit" :disabled="!verifiedOrders.length">Generate Aktivasi ES256</button>
    </form>

    <div v-if="issuedOutput" class="secret-banner">
      <strong>Hasil Aktivasi ({{ issuedOutput.activation.activation_code }}):</strong>
      <div v-if="issuedOutput.claim_token" class="token-box">
        <small>Online Claim Token:</small>
        <code>{{ issuedOutput.claim_token }}</code>
        <button type="button" class="btn-small" @click="copyText(issuedOutput.claim_token!)">Salin Token</button>
      </div>
      <div class="token-box">
        <small>Signed Secret Payload (ES256):</small>
        <code>{{ issuedOutput.activation.signed_payload }}</code>
        <button type="button" class="btn-small" @click="copyText(issuedOutput.activation.signed_payload)">Salin Secret</button>
        <button type="button" class="btn-small" @click="downloadSecretFile(issuedOutput.activation)">Unduh .lic</button>
      </div>
    </div>

    <section class="surface-card">
      <div class="card-head"><h3>Riwayat Aktivasi ({{ activations.length }})</h3></div>
      <table class="data-table">
        <thead>
          <tr><th>Kode & Seq</th><th>Instalasi</th><th>Paket & Berlaku</th><th>Jalur</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="act in activations" :key="act.id">
            <td><code>{{ act.activation_code }}</code><div class="sub-text">Seq #{{ act.sequence_no }}</div></td>
            <td>{{ act.installation?.organization?.name }}<div class="sub-text">{{ act.installation?.name }}</div></td>
            <td>
              {{ act.package?.name }}
              <div class="sub-text">{{ act.expires_at ? `s/d ${formatDateTime(act.expires_at)}` : `Kuota ${act.package?.quota_amount}` }}</div>
            </td>
            <td>{{ act.channel }}</td>
            <td><span class="status-badge" :data-status="act.status">{{ act.status }}</span></td>
            <td class="actions-cell">
              <button type="button" class="btn-small" @click="downloadSecretFile(act)">.lic</button>
              <button v-if="act.claim_token" type="button" class="btn-small" @click="copyText(act.claim_token)">Token</button>
              <button
                v-if="act.status !== 'revoked' && hasPermission('activations.revoke')"
                type="button"
                class="btn-small danger"
                @click="revokeActivation(act)"
              >
                Cabut
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <div class="two-col">
      <section class="surface-card">
        <div class="card-head"><h3>Riwayat Ledger Saldo & Reset</h3></div>
        <table class="data-table">
          <thead><tr><th>Instalasi</th><th>Event</th><th>Delta</th><th>Saldo</th><th>Catatan</th></tr></thead>
          <tbody>
            <tr v-for="row in ledgers" :key="row.id">
              <td>{{ row.installation?.name }}</td>
              <td><code>{{ row.event_type }}</code></td>
              <td>{{ row.delta >= 0 ? `+${row.delta}` : row.delta }}</td>
              <td>{{ row.balance_before }} → {{ row.balance_after }}</td>
              <td>{{ row.handling_note || row.external_encounter_ref || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <section class="surface-card">
        <div class="card-head">
          <h3>Signing Keys (ES256)</h3>
          <button v-if="hasPermission('signing_keys.rotate')" type="button" class="btn-small" @click="rotateKey">Rotasi Kunci</button>
        </div>
        <div v-for="k in signingKeys" :key="k.id" class="key-item">
          <div>
            <code>{{ k.kid }}</code> · <span class="status-badge" :data-status="k.is_active ? 'active' : 'expired'">{{ k.is_active ? 'aktif' : 'arsip' }}</span>
          </div>
          <pre class="pem-preview">{{ k.public_key_pem }}</pre>
        </div>
      </section>
    </div>
  </section>
</template>
