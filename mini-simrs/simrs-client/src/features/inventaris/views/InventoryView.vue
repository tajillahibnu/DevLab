<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { AlertTriangle, Package, Plus, RefreshCw, Search, Settings2 } from 'lucide-vue-next';
import { AppCheckbox, AppDataTable, AppGroupField, AppModal, AppSelect, AppTextField } from '@/components/ui';
import { apiFetch, formatIdr, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';

const searchQuery = useHeaderSearch('Cari barang, kode, atau mutasi stok...');
const items = ref<any[]>([]);
const movements = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const showItemModal = ref(false);
const showBatchModal = ref(false);
const showPolicyModal = ref(false);

useHeaderCreateActions(() =>
  hasPermission('inventory.manage')
    ? [
        {
          id: 'item',
          label: 'Tambah Master Barang',
          subtitle: 'Daftarkan obat atau alkes baru',
          icon: Package,
          onClick: () => {
            showItemModal.value = true;
          },
        },
        {
          id: 'batch',
          label: 'Tambah Stok / Batch',
          subtitle: 'Catat penerimaan stok masuk baru',
          icon: Plus,
          onClick: () => {
            showBatchModal.value = true;
          },
        },
      ]
    : [],
);
const itemGroupPopup = ref<'identity' | 'spec' | 'batch' | null>(null);

const policyForm = reactive({
  stock_allocation_strategy: 'fefo',
  require_pharmacy_verification: true,
  default_embalase_fee_idr: 2000,
  default_racikan_fee_idr: 5000,
  allow_partial_payment: true,
});

const form = reactive({
  sku: '',
  name: '',
  category: 'medicine',
  drug_class: 'bebas',
  dosage_form: 'tablet',
  strength: '',
  kfa_code: '',
  unit_label: 'tablet',
  stock_qty: 100,
  min_stock: 10,
  sell_price_idr: 2000,
  initial_batch_no: '',
  initial_expired_at: '',
});

const batchForm = reactive({
  item_id: '' as string | number,
  batch_no: '',
  expired_at: '',
  qty: 50,
  buy_price_idr: 1000,
});

const nearOrExpiredCount = computed(() =>
  items.value.flatMap((i) => i.batches || []).filter((b: any) => b.expiry_status !== 'valid' && b.qty_remaining > 0).length,
);
const lowStockCount = computed(() => items.value.filter((i) => i.stock_qty <= i.min_stock).length);
const filteredItems = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return items.value;
  return items.value.filter((i) => `${i.sku} ${i.name} ${i.drug_class}`.toLowerCase().includes(q));
});

async function loadAll() {
  error.value = '';
  try {
    const res = await apiFetch<{ items: any[]; movements: any[]; policy: any }>('/api/inventory');
    items.value = res.items;
    movements.value = res.movements;
    if (res.policy) Object.assign(policyForm, res.policy);
    if (!batchForm.item_id && items.value.length) batchForm.item_id = items.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function savePolicy() {
  error.value = '';
  try {
    await apiFetch('/api/inventory/policy', { method: 'PATCH', body: JSON.stringify(policyForm) });
    showPolicyModal.value = false;
    notice.value = 'Kebijakan dinamis farmasi & billing berhasil diperbarui.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createItem() {
  error.value = '';
  try {
    await apiFetch('/api/inventory/items', { method: 'POST', body: JSON.stringify(form) });
    form.sku = '';
    form.name = '';
    form.strength = '';
    form.kfa_code = '';
    form.initial_batch_no = '';
    form.initial_expired_at = '';
    showItemModal.value = false;
    notice.value = 'Item obat/alkes standar Indonesia ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function receiveBatch() {
  error.value = '';
  try {
    await apiFetch(`/api/inventory/items/${batchForm.item_id}/batches`, { method: 'POST', body: JSON.stringify(batchForm) });
    batchForm.batch_no = '';
    showBatchModal.value = false;
    notice.value = 'Batch & tanggal kedaluwarsa baru diterima.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

onMounted(loadAll);
</script>

<template>
  <section class="stack">
    <div class="kpi-grid">
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="mint"><Package :size="20" /></span>
        <div><small>MASTER OBAT & ALKES</small><strong>{{ items.length }}</strong><span class="meta">Standar golongan Indonesia</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="yellow"><AlertTriangle :size="20" /></span>
        <div><small>BATCH NEAR-ED / EXPIRED</small><strong>{{ nearOrExpiredCount }}</strong><span class="meta">Perlu pengawasan FIFO/FEFO</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="pink"><AlertTriangle :size="20" /></span>
        <div><small>STOK MENIPIS</small><strong>{{ lowStockCount }}</strong><span class="meta">Di bawah minimum stok</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="blue"><Settings2 :size="20" /></span>
        <div><small>STRATEGI STOK</small><strong>{{ policyForm.stock_allocation_strategy.toUpperCase() }}</strong><span class="meta">Konfigurasi dinamis RS</span></div>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <div class="row-actions" v-if="hasPermission('inventory.manage')">
        <button type="button" class="btn-secondary" @click="showPolicyModal = true"><Settings2 :size="14" /> Kebijakan Dinamis</button>
        <button type="button" class="btn-secondary" @click="showBatchModal = true"><Plus :size="14" /> Terima Batch</button>
        <button type="button" class="btn-primary" @click="showItemModal = true"><Plus :size="14" /> Tambah Obat/Alkes</button>
      </div>
      <div class="row-actions">
        <div class="search-wrap"><Search :size="15" color="#7A94A6" /><input v-model.trim="searchQuery" placeholder="Cari SKU, obat, golongan..." /></div>
        <button type="button" class="btn-secondary" @click="loadAll"><RefreshCw :size="14" /> Refresh</button>
      </div>
    </div>

    <AppDataTable
      title="Stok Obat, Golongan & Batch Kedaluwarsa"
      :badge="`${filteredItems.length} Item`"
      :is-empty="filteredItems.length === 0"
      empty-text="Belum ada stok barang yang cocok."
      :shown-count="filteredItems.length"
      :total-count="items.length"
      item-label="barang"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
      </template>
      <template #head>
        <tr><th>SKU &amp; Nama</th><th>Golongan &amp; Sediaan</th><th>Total Stok</th><th>Batch &amp; ED</th><th>Harga Jual</th></tr>
      </template>
      <template #body>
        <tr v-for="i in filteredItems" :key="i.id">
          <td><code>{{ i.sku }}</code> · <strong>{{ i.name }}</strong><div class="sub" v-if="i.kfa_code">KFA: {{ i.kfa_code }}</div></td>
          <td><span class="pill-badge" data-tone="lavender">{{ i.drug_class }}</span><div class="sub">{{ i.dosage_form || '-' }} {{ i.strength || '' }}</div></td>
          <td class="mono-num"><strong>{{ i.stock_qty }}</strong> {{ i.unit_label }}</td>
          <td>
            <div v-for="b in i.batches" :key="b.id" class="cred-row">
              <span class="mono-num">{{ b.batch_no }}: {{ b.qty_remaining }} (ED {{ b.expired_at?.slice(0, 10) }})</span>
              <span class="cred-pill" :data-state="b.expiry_status === 'expired' ? 'expired' : (b.expiry_status === 'near_expired' ? 'expiring_soon' : 'valid')">{{ b.expiry_status }}</span>
            </div>
            <span v-if="!i.batches?.length" class="sub">Tanpa batch</span>
          </td>
          <td class="mono-num">{{ formatIdr(i.sell_price_idr) }}</td>
        </tr>
      </template>
    </AppDataTable>

    <AppModal :open="showPolicyModal" title="Kebijakan Dinamis Farmasi & Kasir RS" @close="showPolicyModal = false">
      <form id="inv-policy-form" class="form-stack" @submit.prevent="savePolicy">
        <AppSelect
          v-model="policyForm.stock_allocation_strategy"
          label="Strategi Pengeluaran Batch Obat"
          :options="[
            { value: 'fefo', label: 'FEFO (First Expired First Out)', subtitle: 'Standar operasional RS Indonesia' },
            { value: 'fifo', label: 'FIFO (First In First Out)', subtitle: 'Sesuai urutan barang masuk' },
          ]"
        />
        <AppTextField v-model.number="policyForm.default_embalase_fee_idr" type="number" min="0" label="Biaya Embalase Default (IDR)" />
        <AppTextField v-model.number="policyForm.default_racikan_fee_idr" type="number" min="0" label="Jasa Racikan Default (IDR)" />
        <AppCheckbox v-model="policyForm.require_pharmacy_verification" label="Wajib Telaah Resep (7 Benar) sebelum serah obat" />
        <AppCheckbox v-model="policyForm.allow_partial_payment" label="Izinkan Pembayaran Parsial / Cicilan di Kasir" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showPolicyModal = false">Batal</button>
        <button type="submit" form="inv-policy-form" class="btn-primary">Simpan Kebijakan</button>
      </template>
    </AppModal>

    <AppModal :open="showItemModal" title="Tambah Master Obat / Alkes" @close="showItemModal = false; itemGroupPopup = null">
      <div class="form-stack">
        <AppGroupField
          title="1. Identitas & Golongan Obat"
          :has-data="Boolean(form.sku || form.name)"
          badge="Wajib"
          :items="[
            { label: 'SKU & Nama', value: [form.sku, form.name].filter(Boolean).join(' — ') || '-' },
            { label: 'Kategori & Golongan', value: `${form.category} · ${form.drug_class}` },
            { label: 'Kode KFA', value: form.kfa_code || '-' },
          ]"
          @open="itemGroupPopup = 'identity'"
        />
        <AppGroupField
          title="2. Sediaan, Harga Jual & Stok Awal"
          :has-data="Boolean(form.dosage_form || form.strength || form.sell_price_idr)"
          :items="[
            { label: 'Sediaan & Dosis', value: [form.dosage_form, form.strength].filter(Boolean).join(' ') || '-' },
            { label: 'Harga & Stok Awal', value: `${formatIdr(form.sell_price_idr)} · ${form.stock_qty} ${form.unit_label}` },
          ]"
          @open="itemGroupPopup = 'spec'"
        />
        <AppGroupField
          title="3. Batch & Kedaluwarsa Awal (Opsional)"
          :has-data="Boolean(form.initial_batch_no || form.initial_expired_at)"
          :items="[
            { label: 'No. Batch', value: form.initial_batch_no || '-' },
            { label: 'Expired Date', value: form.initial_expired_at || '-' },
          ]"
          @open="itemGroupPopup = 'batch'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showItemModal = false; itemGroupPopup = null">Batal</button>
        <button type="button" class="btn-primary" @click="createItem">Simpan Barang</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(itemGroupPopup)"
      nested
      show-back
      :title="
        itemGroupPopup === 'identity'
          ? 'Identitas & Golongan Obat'
          : itemGroupPopup === 'spec'
            ? 'Sediaan, Harga & Stok'
            : 'Batch & Expired Awal'
      "
      @back="itemGroupPopup = null"
      @close="itemGroupPopup = null"
    >
      <div v-if="itemGroupPopup === 'identity'" class="form-stack">
        <AppTextField v-model.trim="form.sku" label="SKU" placeholder="OBT-001" required />
        <AppTextField v-model.trim="form.name" label="Nama Barang / Generik" placeholder="Paracetamol 500mg" required />
        <AppSelect
          v-model="form.category"
          label="Kategori"
          :options="[
            { value: 'medicine', label: 'Obat' },
            { value: 'consumable', label: 'BHP / Alkes' },
            { value: 'equipment', label: 'Peralatan' },
          ]"
        />
        <AppSelect
          v-model="form.drug_class"
          label="Golongan Obat"
          :options="[
            { value: 'bebas', label: 'Obat Bebas (Hijau)' },
            { value: 'bebas_terbatas', label: 'Bebas Terbatas (Biru)' },
            { value: 'keras', label: 'Obat Keras (Merah K)' },
            { value: 'psikotropika', label: 'Psikotropika' },
            { value: 'narkotika', label: 'Narkotika' },
            { value: 'alkes', label: 'Alkes / BHP' },
          ]"
        />
        <AppTextField v-model.trim="form.kfa_code" label="Kode KFA (Opsional)" placeholder="KFA-..." />
      </div>
      <div v-else-if="itemGroupPopup === 'spec'" class="form-stack">
        <AppTextField v-model.trim="form.dosage_form" label="Bentuk Sediaan" placeholder="Tablet / Sirup" />
        <AppTextField v-model.trim="form.strength" label="Kekuatan / Dosis" placeholder="500 mg" />
        <AppTextField v-model.trim="form.unit_label" label="Satuan" placeholder="tablet / botol" required />
        <AppTextField v-model.number="form.sell_price_idr" type="number" min="0" label="Harga Jual (IDR)" required />
        <AppTextField v-model.number="form.stock_qty" type="number" min="0" label="Stok Awal" required />
      </div>
      <div v-else-if="itemGroupPopup === 'batch'" class="form-stack">
        <AppTextField v-model.trim="form.initial_batch_no" label="No. Batch Awal" placeholder="B-2026-01" />
        <AppTextField v-model="form.initial_expired_at" type="date" label="Tanggal Kedaluwarsa" />
      </div>
      <template #footer>
        <button type="button" class="btn-primary" @click="itemGroupPopup = null">Simpan Bagian</button>
      </template>
    </AppModal>

    <AppModal :open="showBatchModal" title="Penerimaan Batch & Expired Date" @close="showBatchModal = false">
      <form id="inv-batch-form" class="form-stack" @submit.prevent="receiveBatch">
        <AppSelect
          v-model="batchForm.item_id"
          label="Pilih Item Obat / Alkes"
          searchable
          :options="items.map((i) => ({ value: i.id, label: `${i.sku} — ${i.name}`, subtitle: `Stok saat ini: ${i.stock_qty} ${i.unit_label}` }))"
        />
        <AppTextField v-model.trim="batchForm.batch_no" label="Nomor Batch" placeholder="B-2026-..." required />
        <AppTextField v-model="batchForm.expired_at" type="date" label="Tanggal Expired" required />
        <AppTextField v-model.number="batchForm.qty" type="number" min="1" label="Jumlah Diterima" required />
        <AppTextField v-model.number="batchForm.buy_price_idr" type="number" min="0" label="Harga Beli (IDR)" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showBatchModal = false">Batal</button>
        <button type="submit" form="inv-batch-form" class="btn-primary">Terima Batch</button>
      </template>
    </AppModal>
  </section>
</template>
