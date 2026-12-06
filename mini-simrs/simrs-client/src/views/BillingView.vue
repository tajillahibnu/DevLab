<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { apiFetch, executePrint, formatIdr } from '../lib/api';

const encounters = ref<any[]>([]);
const invoices = ref<any[]>([]);
const insurers = ref<any[]>([]);
const allowPartial = ref(true);
const error = ref('');
const notice = ref('');

const insurerForm = reactive({
  code: '',
  name: '',
  insurer_type: 'private_insurance',
  default_claim_type: 'direct_deduct',
  coverage_mode: 'percentage',
  coverage_value: 80,
});

const genForm = reactive({
  encounter_id: '' as string | number,
  consultation_fee_idr: 0,
  discount_idr: 0,
  insurer_id: '' as string | number,
  insurance_claim_type: 'none' as 'none' | 'direct_deduct' | 'reimburse',
  insurance_policy_no: '',
});

async function loadAll() {
  error.value = '';
  try {
    const [invRes, encRes] = await Promise.all([
      apiFetch<{ invoices: any[]; insurers: any[]; allow_partial_payment: boolean }>('/api/invoices'),
      apiFetch<{ encounters: any[] }>('/api/encounters'),
    ]);
    invoices.value = invRes.invoices;
    insurers.value = invRes.insurers || [];
    allowPartial.value = invRes.allow_partial_payment;
    encounters.value = encRes.encounters;
    if (!genForm.encounter_id && encounters.value.length) genForm.encounter_id = encounters.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  }
}

function syncDefaultClaimType() {
  if (!genForm.insurer_id) {
    genForm.insurance_claim_type = 'none';
    return;
  }
  const found = insurers.value.find((i) => i.id === Number(genForm.insurer_id));
  if (found) genForm.insurance_claim_type = found.default_claim_type;
}

async function createInsurer() {
  error.value = '';
  try {
    await apiFetch('/api/insurers', { method: 'POST', body: JSON.stringify(insurerForm) });
    insurerForm.code = '';
    insurerForm.name = '';
    notice.value = 'Penjamin / Asuransi berhasil ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function generateInvoice() {
  error.value = '';
  try {
    await apiFetch('/api/invoices/generate', {
      method: 'POST',
      body: JSON.stringify({
        encounter_id: Number(genForm.encounter_id),
        consultation_fee_idr: Number(genForm.consultation_fee_idr),
        discount_idr: Number(genForm.discount_idr),
        insurer_id: genForm.insurer_id ? Number(genForm.insurer_id) : null,
        insurance_claim_type: genForm.insurer_id ? genForm.insurance_claim_type : 'none',
        insurance_policy_no: genForm.insurance_policy_no || null,
      }),
    });
    notice.value = 'Tagihan dihitung otomatis dari Tindakan, Penunjang & Farmasi.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function payInvoice(inv: any) {
  const remaining = Math.max(0, inv.patient_payable_idr - inv.paid_idr);
  const input = window.prompt(`Masukkan nominal pembayaran pasien (Sisa: ${remaining}):`, String(remaining));
  if (!input) return;
  const amount = Number(input);
  error.value = '';
  try {
    await apiFetch(`/api/invoices/${inv.id}/pay`, {
      method: 'POST',
      body: JSON.stringify({ payment_method: 'cash', paid_idr: amount }),
    });
    notice.value = `Pembayaran tagihan ${inv.invoice_no} dicatat.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function settleClaim(inv: any) {
  error.value = '';
  try {
    await apiFetch(`/api/invoices/${inv.id}/settle-claim`, { method: 'POST' });
    notice.value = `Klaim asuransi ${inv.invoice_no} ditandai lunas (settled).`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function printReceipt(inv: any) {
  error.value = '';
  try {
    await executePrint('billing_receipt', inv.id);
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
      <form class="card form-stack" @submit.prevent="generateInvoice">
        <h3>Buat / Hitung Tagihan (Umum, Potong Langsung & Reimburse)</h3>
        <div class="form-grid">
          <label>Kunjungan
            <select v-model="genForm.encounter_id" required>
              <option v-for="e in encounters" :key="e.id" :value="e.id">{{ e.encounter_no }} — {{ e.patient?.name }}</option>
            </select>
          </label>
          <label>Penjamin / Asuransi
            <select v-model="genForm.insurer_id" @change="syncDefaultClaimType">
              <option value="">Umum / Pribadi</option>
              <option v-for="ins in insurers" :key="ins.id" :value="ins.id">{{ ins.name }}</option>
            </select>
          </label>
          <label v-if="genForm.insurer_id">Tipe Klaim Asuransi
            <select v-model="genForm.insurance_claim_type">
              <option value="direct_deduct">Potong Langsung (Cashless)</option>
              <option value="reimburse">Reimburse (Pasien Bayar Penuh, Klaim Kwitansi)</option>
            </select>
          </label>
          <label v-if="genForm.insurer_id">Nomor Polis / Kartu<input v-model.trim="genForm.insurance_policy_no" /></label>
          <label>Konsultasi Tambahan (jika belum di Master Layanan)<input v-model.number="genForm.consultation_fee_idr" type="number" min="0" /></label>
          <label>Diskon (IDR)<input v-model.number="genForm.discount_idr" type="number" min="0" /></label>
        </div>
        <button class="btn-primary" type="submit">Generate Tagihan</button>
      </form>

      <form class="card form-stack" @submit.prevent="createInsurer">
        <h3>Tambah Master Asuransi / Penjamin</h3>
        <div class="form-grid">
          <label>Kode<input v-model.trim="insurerForm.code" required placeholder="ALLIANZ-01" /></label>
          <label>Nama Penjamin<input v-model.trim="insurerForm.name" required /></label>
          <label>Tipe Default<select v-model="insurerForm.default_claim_type"><option value="direct_deduct">Potong Langsung</option><option value="reimburse">Reimburse</option></select></label>
          <label>Mode Tanggungan
            <select v-model="insurerForm.coverage_mode">
              <option value="full">100% Penuh</option>
              <option value="percentage">Persentase (%)</option>
              <option value="fixed_cap">Maksimal Plafon (IDR)</option>
            </select>
          </label>
          <label>Nilai (% atau IDR)<input v-model.number="insurerForm.coverage_value" type="number" min="0" required /></label>
        </div>
        <button class="btn-primary" type="submit">Simpan Penjamin</button>
      </form>
    </div>

    <div class="card">
      <h3>Daftar Tagihan, Piutang Asuransi & Kasir ({{ invoices.length }})</h3>
      <table class="tbl">
        <thead><tr><th>No. Invoice</th><th>Pasien & Penjamin</th><th>Total Tagihan</th><th>Asuransi vs Pasien</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="inv in invoices" :key="inv.id">
            <td><code>{{ inv.invoice_no }}</code></td>
            <td>
              {{ inv.patient?.mrn }} · {{ inv.patient?.name }}
              <div class="sub">{{ inv.insurer?.name || 'Umum' }} ({{ inv.insurance_claim_type }})</div>
            </td>
            <td><strong>{{ formatIdr(inv.total_idr) }}</strong></td>
            <td>
              <div v-if="inv.insurer_covered_idr > 0">Asuransi: {{ formatIdr(inv.insurer_covered_idr) }}</div>
              <div>Pasien: {{ formatIdr(inv.patient_payable_idr) }} (Bayar: {{ formatIdr(inv.paid_idr) }})</div>
            </td>
            <td>
              <code>{{ inv.status }}</code>
              <div class="sub" v-if="inv.insurance_claim_status !== 'none'">Klaim: {{ inv.insurance_claim_status }}</div>
            </td>
            <td class="row-actions">
              <button v-if="inv.status !== 'paid'" type="button" class="btn-small" @click="payInvoice(inv)">
                {{ allowPartial ? 'Bayar / Cicil' : 'Lunasi' }}
              </button>
              <button v-if="inv.insurance_claim_status === 'pending_claim'" type="button" class="btn-small" @click="settleClaim(inv)">
                Selesaikan Klaim
              </button>
              <button type="button" class="btn-small" @click="printReceipt(inv)">Cetak Kwitansi</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
