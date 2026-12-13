<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { KeyRound } from 'lucide-vue-next';
import { PageHeader } from '@/components/ui';
import { apiFetch, formatDateTime, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import ActivationIssueModal from '../components/ActivationIssueModal.vue';
import ActivationRevokeModal from '../components/ActivationRevokeModal.vue';

const showIssueModal = ref(false);
const orders = ref<any[]>([]);
const activations = ref<any[]>([]);
const ledgers = ref<any[]>([]);
const signingKeys = ref<any[]>([]);
const error = ref('');
const notice = ref('');
const issuedOutput = ref<{ activation: any; claim_token: string | null } | null>(null);
const revokingAct = ref<any>(null);

const verifiedOrders = computed(() => orders.value.filter((o) => o.payment_status === 'verified'));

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
  } catch (err: any) {
    error.value = err.message;
  }
}

async function handleIssued(payload: { message: string; output: { activation: any; claim_token: string | null } }) {
  notice.value = payload.message;
  issuedOutput.value = payload.output;
  await loadAll();
}

async function handleRevoked(message: string) {
  notice.value = message;
  await loadAll();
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

const searchQuery = useHeaderSearch('Cari kode aktivasi, instalasi, atau status...');

const filteredActivations = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return activations.value;
  return activations.value.filter((act) =>
    [
      act.activation_code,
      act.installation?.name,
      act.installation?.organization?.name,
      act.package?.name,
      act.channel,
      act.status,
    ]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

onMounted(loadAll);

useHeaderCreateActions(() =>
  hasPermission('activations.issue')
    ? [
        {
          id: 'issue',
          label: 'Terbitkan Aktivasi ES256',
          onClick: () => {
            issuedOutput.value = null;
            showIssueModal.value = true;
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
        <span class="hero-eyebrow">KRIPTOGRAFI LISENSI &amp; LEDGER SALDO</span>
        <h2>Aktivasi ES256, Ledger &amp; Signing Keys</h2>
        <p>Terbitkan payload aktivasi bertanda tangan digital (offline .lic &amp; online claim), pantau mutasi ledger saldo, serta rotasi pasangan kunci ES256.</p>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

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

    <section class="card">
      <div class="card-head">
        <h3>Riwayat Aktivasi ({{ filteredActivations.length }})</h3>
        <span class="pill-badge" data-tone="peach"><KeyRound :size="12" /> {{ filteredActivations.length }} AKTIVASI</span>
      </div>
      <table class="data-table">
        <thead>
          <tr><th>Kode &amp; Seq</th><th>Instalasi</th><th>Paket &amp; Berlaku</th><th>Jalur</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
          <tr v-for="act in filteredActivations" :key="act.id">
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
                @click="revokingAct = act"
              >
                Cabut
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <div class="two-col">
      <section class="card">
        <div class="card-head"><h3>Riwayat Ledger Saldo &amp; Reset</h3></div>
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

      <section class="card">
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

    <ActivationIssueModal
      :open="showIssueModal"
      :verified-orders="verifiedOrders"
      @close="showIssueModal = false"
      @issued="handleIssued"
    />
    <ActivationRevokeModal
      :activation="revokingAct"
      @close="revokingAct = null"
      @revoked="handleRevoked"
    />
  </section>
</template>
