<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { CreditCard, Printer, RefreshCw, ShieldCheck, Wallet } from 'lucide-vue-next';
import { AppDataTable, AppFormModal, AppFormSection, AppModal, AppSelect, AppTableWidgetMenu, AppTabs, AppTextField } from '@/components/ui';
import { apiFetch, executePrint, formatIdr } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const activeTab = ref<'invoices' | 'insurers'>('invoices');
const searchQuery = useHeaderSearch({
  placeholder: () =>
    activeTab.value === 'invoices'
      ? 'Cari no. invoice, pasien, atau penjamin...'
      : 'Cari kode penjamin, nama asuransi, atau skema...',
  scopeKey: () => activeTab.value,
});

const encounters = ref<any[]>([]);
const invoices = ref<any[]>([]);
const insurers = ref<any[]>([]);
const allowPartial = ref(true);
const error = ref('');
const notice = ref('');

const showGenModal = ref(false);
const showInsurerModal = ref(false);

useHeaderCreateActions(() => [
  {
    id: 'invoice',
    label: 'Generate Tagihan',
    subtitle: 'Buat tagihan kunjungan pasien',
    icon: CreditCard,
    onClick: () => {
      showGenModal.value = true;
    },
  },
  {
    id: 'insurer',
    label: 'Tambah Penjamin / Asuransi',
    subtitle: 'Tambahkan master penjamin pembayaran',
    icon: ShieldCheck,
    onClick: () => {
      showInsurerModal.value = true;
    },
  },
]);
const payingInvoice = ref<any>(null);
const enableFeeAdjust = ref(false);
const payForm = reactive({ amount: 0, payment_method: 'cash', reference_no: '' });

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

const totalReceivable = computed(() =>
  invoices.value.filter((i) => i.insurance_claim_status === 'pending_claim').reduce((acc, i) => acc + (i.insurer_covered_idr || 0), 0),
);

useHeaderWidgets(() => [
  {
    id: 'total-invoices',
    label: 'TOTAL INVOICE',
    value: invoices.value.length,
    meta: 'Umum, Cashless & Reimburse',
    tone: 'peach',
    icon: CreditCard,
  },
  {
    id: 'receivable',
    label: 'PIUTANG ASURANSI',
    value: formatIdr(totalReceivable.value),
    meta: 'Potong langsung pending klaim',
    tone: 'yellow',
    icon: Wallet,
    mono: true,
  },
  {
    id: 'insurers',
    label: 'MASTER PENJAMIN',
    value: insurers.value.length,
    meta: 'Asuransi & Perusahaan mitra',
    tone: 'blue',
    icon: ShieldCheck,
  },
  {
    id: 'partial-policy',
    label: 'KEBIJAKAN CICILAN',
    value: allowPartial.value ? 'Aktif' : 'Penuh',
    meta: 'Diatur dinamis per RS',
    tone: 'mint',
    icon: CreditCard,
  },
]);
const filteredInvoices = computed(() => {
  const q = activeTab.value === 'invoices' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return invoices.value;
  return invoices.value.filter((i) => `${i.invoice_no} ${i.patient?.name || ''} ${i.insurer?.name || ''}`.toLowerCase().includes(q));
});
const filteredInsurers = computed(() => {
  const q = activeTab.value === 'insurers' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return insurers.value;
  return insurers.value.filter((ins) =>
    `${ins.code} ${ins.name} ${ins.insurer_type || ''} ${ins.default_claim_type || ''}`.toLowerCase().includes(q),
  );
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
    showInsurerModal.value = false;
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
    showGenModal.value = false;
    notice.value = 'Tagihan dihitung otomatis dari Tindakan, Penunjang & Farmasi.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function openPayModal(inv: any) {
  payingInvoice.value = inv;
  payForm.amount = Math.max(0, inv.patient_payable_idr - inv.paid_idr);
  payForm.payment_method = 'cash';
  payForm.reference_no = '';
}

async function submitPayment() {
  if (!payingInvoice.value) return;
  error.value = '';
  try {
    await apiFetch(`/api/invoices/${payingInvoice.value.id}/pay`, {
      method: 'POST',
      body: JSON.stringify({
        payment_method: payForm.payment_method,
        paid_idr: Number(payForm.amount),
        reference_no: payForm.reference_no || null,
      }),
    });
    notice.value = `Pembayaran ${payingInvoice.value.invoice_no} berhasil dicatat.`;
    payingInvoice.value = null;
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

    <div class="toolbar-row">
      <AppTabs
        v-model="activeTab"
        :items="[
          { value: 'invoices', label: 'Tagihan & Kasir', count: filteredInvoices.length },
          { value: 'insurers', label: 'Master Asuransi / Penjamin', count: filteredInsurers.length },
        ]"
        aria-label="Tab Billing & Asuransi"
      />
    </div>

    <AppDataTable
      v-if="activeTab === 'invoices'"
      title="Daftar Tagihan & Klaim Asuransi"
      :badge="`${filteredInvoices.length} Invoice`"
      :is-empty="filteredInvoices.length === 0"
      empty-text="Belum ada tagihan atau klaim asuransi."
      :shown-count="filteredInvoices.length"
      :total-count="invoices.length"
      item-label="invoice"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
        <AppTableWidgetMenu />
      </template>
      <template #head>
        <tr><th>Invoice</th><th>Pasien &amp; Skema</th><th>Total</th><th>Porsi Asuransi vs Pasien</th><th>Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="inv in filteredInvoices" :key="inv.id">
          <td><code>{{ inv.invoice_no }}</code></td>
          <td><strong>{{ inv.patient?.name }}</strong><div class="sub">{{ inv.insurer?.name || 'Umum' }} · {{ inv.insurance_claim_type }}</div></td>
          <td class="mono-num"><strong>{{ formatIdr(inv.total_idr) }}</strong></td>
          <td class="mono-num">
            <div v-if="inv.insurer_covered_idr > 0">Asuransi: {{ formatIdr(inv.insurer_covered_idr) }}</div>
            <div>Pasien: {{ formatIdr(inv.patient_payable_idr) }} (Bayar: {{ formatIdr(inv.paid_idr) }})</div>
          </td>
          <td>
            <span class="pill-badge" :data-tone="inv.status === 'paid' ? 'mint' : (inv.status === 'partial' ? 'yellow' : 'peach')">{{ inv.status }}</span>
            <div class="sub" v-if="inv.insurance_claim_status !== 'none'">Klaim: {{ inv.insurance_claim_status }}</div>
          </td>
          <td class="row-actions">
            <button v-if="inv.status !== 'paid'" type="button" class="btn-small" @click="openPayModal(inv)">{{ allowPartial ? 'Bayar / Cicil' : 'Lunasi' }}</button>
            <button v-if="inv.insurance_claim_status === 'pending_claim'" type="button" class="btn-small" @click="settleClaim(inv)">Settle Klaim</button>
            <button type="button" class="btn-small" @click="printReceipt(inv)"><Printer :size="12" /> Kwitansi</button>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable
      v-else
      title="Master Penjamin & Asuransi"
      :badge="`${filteredInsurers.length} Penjamin`"
      :is-empty="filteredInsurers.length === 0"
      empty-text="Belum ada master penjamin / asuransi yang cocok."
      :shown-count="filteredInsurers.length"
      :total-count="insurers.length"
      item-label="penjamin"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
        <AppTableWidgetMenu />
      </template>
      <template #head>
        <tr><th>Kode &amp; Nama</th><th>Tipe</th><th>Skema Default</th><th>Tanggungan</th></tr>
      </template>
      <template #body>
        <tr v-for="ins in filteredInsurers" :key="ins.id">
          <td><code>{{ ins.code }}</code> · <strong>{{ ins.name }}</strong></td>
          <td>{{ ins.insurer_type }}</td>
          <td><span class="pill-badge" :data-tone="ins.default_claim_type === 'direct_deduct' ? 'blue' : 'lavender'">{{ ins.default_claim_type }}</span></td>
          <td class="mono-num">{{ ins.coverage_mode }} ({{ ins.coverage_value }})</td>
        </tr>
      </template>
    </AppDataTable>

    <AppFormModal
      :open="showGenModal"
      title="Generate Tagihan Kunjungan"
      submit-label="Hitung &amp; Buat Tagihan"
      @close="showGenModal = false"
      @submit="generateInvoice"
    >
      <AppFormSection title="1. Kunjungan Pasien">
        <AppSelect
          v-model="genForm.encounter_id"
          label="Kunjungan Pasien *"
          searchable
          :options="encounters.map((e) => ({ value: e.id, label: `${e.encounter_no} — ${e.patient?.name}` }))"
        />
      </AppFormSection>

      <AppFormSection title="2. Penjamin / Asuransi & Skema Klaim">
        <AppSelect
          v-model="genForm.insurer_id"
          label="Penjamin / Asuransi"
          placeholder="Umum / Pribadi"
          clearable
          :options="insurers.map((ins) => ({ value: ins.id, label: ins.name, subtitle: ins.default_claim_type }))"
          @select="syncDefaultClaimType"
          @clear="syncDefaultClaimType"
        />
        <AppSelect
          v-if="genForm.insurer_id"
          v-model="genForm.insurance_claim_type"
          label="Tipe Klaim"
          :options="[
            { value: 'direct_deduct', label: 'Potong Langsung (Cashless)' },
            { value: 'reimburse', label: 'Reimburse (Kwitansi Klaim)' },
          ]"
        />
        <AppTextField v-if="genForm.insurer_id" v-model.trim="genForm.insurance_policy_no" label="Nomor Polis" placeholder="No. kartu / polis asuransi" />
      </AppFormSection>

      <AppFormSection
        v-model:enabled="enableFeeAdjust"
        mode="switch"
        title="3. Jasa Konsultasi & Diskon (Opsional)"
        subtitle="Tambahkan jasa konsultasi ekstra atau potongan diskon tagihan"
      >
        <AppTextField v-model.number="genForm.consultation_fee_idr" type="number" min="0" label="Jasa Konsultasi Tambahan (IDR)" />
        <AppTextField v-model.number="genForm.discount_idr" type="number" min="0" label="Diskon (IDR)" />
      </AppFormSection>
    </AppFormModal>

    <AppModal :open="showInsurerModal" title="Tambah Master Penjamin / Asuransi" @close="showInsurerModal = false">
      <form id="bill-insurer-form" class="form-stack" @submit.prevent="createInsurer">
        <AppTextField v-model.trim="insurerForm.code" label="Kode Penjamin" placeholder="INS-01" required />
        <AppTextField v-model.trim="insurerForm.name" label="Nama Penjamin" placeholder="BPJS / Asuransi Swasta" required />
        <AppSelect
          v-model="insurerForm.default_claim_type"
          label="Tipe Klaim Default"
          :options="[
            { value: 'direct_deduct', label: 'Potong Langsung' },
            { value: 'reimburse', label: 'Reimburse' },
          ]"
        />
        <AppSelect
          v-model="insurerForm.coverage_mode"
          label="Mode Tanggungan"
          :options="[
            { value: 'full', label: '100% Penuh' },
            { value: 'percentage', label: 'Persentase (%)' },
            { value: 'fixed_cap', label: 'Maksimal Plafon (IDR)' },
          ]"
        />
        <AppTextField v-model.number="insurerForm.coverage_value" type="number" min="0" label="Nilai (% atau IDR)" required />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showInsurerModal = false">Batal</button>
        <button type="submit" form="bill-insurer-form" class="btn-primary">Simpan Penjamin</button>
      </template>
    </AppModal>

    <AppModal :open="Boolean(payingInvoice)" title="Catat Pembayaran Pasien" @close="payingInvoice = null">
      <form id="bill-pay-form" class="form-stack" @submit.prevent="submitPayment" v-if="payingInvoice">
        <p class="sub">Invoice: <code>{{ payingInvoice.invoice_no }}</code> · Sisa tagihan pasien: <strong>{{ formatIdr(payingInvoice.patient_payable_idr - payingInvoice.paid_idr) }}</strong></p>
        <AppTextField v-model.number="payForm.amount" type="number" min="1" label="Nominal Dibayar (IDR)" required />
        <AppSelect
          v-model="payForm.payment_method"
          label="Metode Pembayaran"
          :options="[
            { value: 'cash', label: 'Tunai' },
            { value: 'qris', label: 'QRIS' },
            { value: 'transfer', label: 'Transfer Bank' },
            { value: 'debit', label: 'Kartu Debit' },
          ]"
        />
        <AppTextField v-model.trim="payForm.reference_no" label="No. Referensi (Opsional)" placeholder="No. trace EDC / transfer" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="payingInvoice = null">Batal</button>
        <button type="submit" form="bill-pay-form" class="btn-primary">Simpan Pembayaran</button>
      </template>
    </AppModal>
  </section>
</template>
