<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { CreditCard, Printer, Receipt, RefreshCw, ShieldCheck } from 'lucide-vue-next';
import {
  AppButton,
  AppDataTable,
  AppFilterBar,
  AppFormModal,
  AppFormSection,
  AppSelect,
  AppTabs,
  AppTextField,
  type AppTabItem,
} from '@/components/ui';
import { apiFetch, executePrint, formatIdr } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const activeTab = ref<'invoices' | 'funding'>('invoices');
const searchQuery = useHeaderSearch('Cari no. tagihan SPP, siswa, NISN, atau sumber dana...');

const invoices = ref<any[]>([]);
const fundingSources = ref<any[]>([]);
const students = ref<any[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');

const showGenModal = ref(false);
const showPayModal = ref(false);
const showFundModal = ref(false);
const payingInvoice = ref<any>(null);

const genForm = reactive({ student_id: '' as string | number, funding_source_id: '' as string | number, billing_period: '2026-12', description: 'SPP Bulanan', unit_price_idr: 350000 });
const payForm = reactive({ amount_idr: 0, payment_method: 'tunai' as 'tunai' | 'qris' | 'transfer' | 'va_bank', paid_by_name: '', notes: '' });
const fundForm = reactive({ code: '', name: '', scheme: 'beasiswa_pip' as 'mandiri' | 'bos' | 'beasiswa_pip' | 'yayasan', discount_percent: 50 });

const tabs = computed<AppTabItem[]>(() => [
  { value: 'invoices', label: 'Tagihan SPP & Keuangan', icon: Receipt, count: filteredInvoices.value.length },
  { value: 'funding', label: 'Sumber Dana / BOS / Beasiswa', icon: ShieldCheck, count: fundingSources.value.length },
]);

useHeaderWidgets(() => [
  { id: 'sp-total', label: 'TOTAL TAGIHAN', value: invoices.value.length, meta: 'Diterbitkan', tone: 'peach', icon: Receipt },
  { id: 'sp-unpaid', label: 'BELUM LUNAS', value: invoices.value.filter((i) => i.status !== 'paid').length, meta: 'Menunggu bayar/cicil', tone: 'yellow', icon: CreditCard },
  { id: 'sp-paid', label: 'LUNAS', value: invoices.value.filter((i) => i.status === 'paid').length, meta: 'Selesai dibayar', tone: 'mint', icon: ShieldCheck },
]);

useHeaderCreateActions(() => [
  { id: 'gen-inv', label: 'Terbitkan Tagihan SPP', subtitle: 'Buat tagihan bulanan atau kegiatan', icon: Receipt, onClick: () => (showGenModal.value = true) },
  { id: 'add-fund', label: 'Tambah Sumber Dana', subtitle: 'BOS, Beasiswa PIP, atau Yayasan', icon: ShieldCheck, onClick: () => (showFundModal.value = true) },
]);

const filteredInvoices = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return invoices.value;
  return invoices.value.filter((inv) => [inv.invoice_number, inv.student?.name, inv.student?.nisn, inv.billing_period, inv.status].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)));
});

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const [bRes, stRes] = await Promise.all([apiFetch('/api/invoices'), apiFetch('/api/students')]);
    invoices.value = bRes.invoices || [];
    fundingSources.value = bRes.funding_sources || [];
    students.value = stRes.students || [];
    if (!genForm.student_id && students.value.length) genForm.student_id = students.value[0].id;
    if (!genForm.funding_source_id && fundingSources.value.length) genForm.funding_source_id = fundingSources.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitGenerate() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/invoices/generate', {
      method: 'POST',
      body: JSON.stringify({
        student_id: Number(genForm.student_id),
        funding_source_id: genForm.funding_source_id ? Number(genForm.funding_source_id) : null,
        billing_period: genForm.billing_period,
        items: [{ item_type: 'spp', description: genForm.description, qty: 1, unit_price_idr: genForm.unit_price_idr }],
      }),
    });
    showGenModal.value = false;
    notice.value = 'Tagihan SPP berhasil diterbitkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

function openPay(inv: any) {
  payingInvoice.value = inv;
  payForm.amount_idr = Math.max(0, inv.student_due_idr - inv.paid_amount_idr);
  payForm.paid_by_name = inv.student?.guardian_name || '';
  showPayModal.value = true;
}

async function submitPay() {
  if (!payingInvoice.value) return;
  saving.value = true;
  error.value = '';
  try {
    await apiFetch(`/api/invoices/${payingInvoice.value.id}/pay`, { method: 'POST', body: JSON.stringify(payForm) });
    showPayModal.value = false;
    notice.value = 'Pembayaran SPP dicatat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function settleClaim(inv: any) {
  error.value = '';
  try {
    await apiFetch(`/api/invoices/${inv.id}/settle-claim`, { method: 'POST' });
    notice.value = `Klaim subsidi ${inv.invoice_number} diselesaikan.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function submitFund() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/funding-sources', { method: 'POST', body: JSON.stringify(fundForm) });
    fundForm.code = '';
    fundForm.name = '';
    showFundModal.value = false;
    notice.value = 'Sumber dana ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function printReceipt(id: number) {
  error.value = '';
  try {
    await executePrint('spp_receipt', id);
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

    <div class="toolbar-row">
      <AppTabs v-model="activeTab" :items="tabs" />
      <button type="button" class="btn-icon-only" title="Segarkan" :disabled="loading" @click="loadAll"><RefreshCw :size="15" /></button>
    </div>

    <AppDataTable v-if="activeTab === 'invoices'" title="Tagihan SPP & Keuangan Siswa" :is-empty="filteredInvoices.length === 0" empty-text="Belum ada tagihan SPP.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>No. Tagihan</th><th>Siswa</th><th>Subtotal / Subsidi</th><th>Tagihan Siswa</th><th>Status</th><th>Aksi</th></tr></template>
      <template #body>
        <tr v-for="inv in filteredInvoices" :key="inv.id">
          <td class="mono">{{ inv.invoice_number }}<div class="sub">{{ inv.billing_period }}</div></td>
          <td><strong>{{ inv.student?.name }}</strong><div class="sub">{{ inv.funding_source?.name || 'Mandiri' }}</div></td>
          <td class="mono">{{ formatIdr(inv.subtotal_idr) }}<div class="sub">Subsidi: {{ formatIdr(inv.covered_by_fund_idr) }}</div></td>
          <td class="mono"><strong>{{ formatIdr(inv.student_due_idr) }}</strong><div class="sub">Terbayar: {{ formatIdr(inv.paid_amount_idr) }}</div></td>
          <td><span class="pill-badge" :data-tone="inv.status === 'paid' ? 'mint' : inv.status === 'partial' ? 'yellow' : 'pink'">{{ inv.status }}</span></td>
          <td>
            <div class="row-actions">
              <AppButton v-if="inv.status !== 'paid'" size="sm" variant="primary" @click="openPay(inv)">Bayar</AppButton>
              <AppButton v-if="inv.fund_claim_status === 'pending'" size="sm" variant="secondary" @click="settleClaim(inv)">Klaim BOS</AppButton>
              <AppButton size="sm" variant="ghost" @click="printReceipt(inv.id)"><Printer :size="13" /></AppButton>
            </div>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else title="Sumber Dana, BOS & Beasiswa" :is-empty="fundingSources.length === 0" empty-text="Belum ada sumber dana.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Kode</th><th>Nama Program</th><th>Skema</th><th>Potongan / Subsidi</th></tr></template>
      <template #body>
        <tr v-for="f in fundingSources" :key="f.id">
          <td class="mono">{{ f.code }}</td>
          <td><strong>{{ f.name }}</strong></td>
          <td><span class="pill-badge" data-tone="peach">{{ f.scheme }}</span></td>
          <td class="mono">{{ f.discount_percent }}%</td>
        </tr>
      </template>
    </AppDataTable>

    <AppFormModal :open="showGenModal" title="Terbitkan Tagihan SPP" submit-label="Terbitkan" :loading="saving" @close="showGenModal = false" @submit="submitGenerate">
      <AppFormSection title="Rincian Tagihan">
        <AppSelect v-model="genForm.student_id" label="Siswa" searchable :options="students.map((s) => ({ value: s.id, label: `${s.name} (${s.nisn})` }))" />
        <AppSelect v-model="genForm.funding_source_id" label="Sumber Dana / Beasiswa" :options="fundingSources.map((f) => ({ value: f.id, label: `${f.name} (${f.discount_percent}%)` }))" />
        <AppTextField v-model.trim="genForm.billing_period" label="Periode Tagihan *" placeholder="2026-12" required />
        <AppTextField v-model.trim="genForm.description" label="Komponen Biaya *" required />
        <AppTextField v-model.number="genForm.unit_price_idr" type="number" min="0" label="Nominal (IDR) *" required />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showPayModal" title="Catat Pembayaran SPP" submit-label="Simpan Pembayaran" :loading="saving" @close="showPayModal = false" @submit="submitPay">
      <AppFormSection title="Detail Pembayaran">
        <AppTextField v-model.number="payForm.amount_idr" type="number" min="1" label="Nominal Dibayar (IDR) *" required />
        <AppSelect v-model="payForm.payment_method" label="Metode" :options="[{ value: 'tunai', label: 'Tunai' }, { value: 'qris', label: 'QRIS' }, { value: 'transfer', label: 'Transfer Bank' }, { value: 'va_bank', label: 'Virtual Account' }]" />
        <AppTextField v-model.trim="payForm.paid_by_name" label="Nama Pembayar / Wali" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showFundModal" title="Tambah Sumber Dana / Beasiswa" submit-label="Simpan" :loading="saving" @close="showFundModal = false" @submit="submitFund">
      <AppFormSection title="Skema Pembiayaan">
        <AppTextField v-model.trim="fundForm.code" label="Kode *" required />
        <AppTextField v-model.trim="fundForm.name" label="Nama Program *" required />
        <AppSelect v-model="fundForm.scheme" label="Skema" :options="[{ value: 'mandiri', label: 'Mandiri' }, { value: 'bos', label: 'Dana BOS' }, { value: 'beasiswa_pip', label: 'Beasiswa PIP' }, { value: 'yayasan', label: 'Subsidi Yayasan' }]" />
        <AppTextField v-model.number="fundForm.discount_percent" type="number" min="0" max="100" label="Persentase Subsidi (%)" />
      </AppFormSection>
    </AppFormModal>
  </section>
</template>
