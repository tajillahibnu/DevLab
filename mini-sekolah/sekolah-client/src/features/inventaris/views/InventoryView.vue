<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { ArrowLeftRight, BookOpen, Package, Plus, RefreshCw } from 'lucide-vue-next';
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
import { apiFetch, formatIdr, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const activeTab = ref<'items' | 'movements'>('items');
const searchQuery = useHeaderSearch('Cari SKU, nama barang/buku, lokasi rak, atau peminjam...');

const items = ref<any[]>([]);
const movements = ref<any[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');

const showItemModal = ref(false);
const showBatchModal = ref(false);
const showAdjustModal = ref(false);

const itemForm = reactive({ sku: '', name: '', category: 'buku_perpus' as 'sarpras' | 'buku_perpus' | 'alat_lab' | 'seragam', unit_label: 'eks', location_label: '', min_stock: 5, unit_cost_idr: 0 });
const batchForm = reactive({ item_id: '' as string | number, batch_number: '', condition_status: 'baik', qty: 10, notes: '' });
const adjustForm = reactive({ item_id: '' as string | number, movement_type: 'out_pinjam' as 'out_pinjam' | 'return_kembali' | 'adjustment', qty: 1, borrower_name: '', note: '' });

const tabs = computed<AppTabItem[]>(() => [
  { value: 'items', label: 'Aset & Koleksi Buku', icon: BookOpen, count: filteredItems.value.length },
  { value: 'movements', label: 'Sirkulasi & Mutasi', icon: ArrowLeftRight, count: filteredMovements.value.length },
]);

useHeaderWidgets(() => [
  { id: 'inv-total', label: 'JENIS SARPRAS/BUKU', value: items.value.length, meta: 'Item terdaftar', tone: 'mint', icon: Package },
  { id: 'inv-low', label: 'STOK MENIPIS', value: items.value.filter((i) => i.stock_qty <= i.min_stock).length, meta: 'Di bawah minimum', tone: 'yellow', icon: BookOpen },
  { id: 'inv-mov', label: 'LOG SIRKULASI', value: movements.value.length, meta: 'Pinjam & pengadaan', tone: 'blue', icon: ArrowLeftRight },
]);

useHeaderCreateActions(() =>
  hasPermission('inventory.manage')
    ? [
        { id: 'add-item', label: 'Tambah Barang / Buku', subtitle: 'Master sarpras atau koleksi perpus', icon: Plus, onClick: () => (showItemModal.value = true) },
        { id: 'add-batch', label: 'Terima Batch Pengadaan', subtitle: 'Catat stok masuk dari BOS / pengadaan', icon: Package, onClick: () => (showBatchModal.value = true) },
        { id: 'add-adj', label: 'Catat Pinjam / Kembali', subtitle: 'Sirkulasi buku atau peminjaman alat', icon: ArrowLeftRight, onClick: () => (showAdjustModal.value = true) },
      ]
    : [],
);

const filteredItems = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return items.value;
  return items.value.filter((i) => [i.sku, i.name, i.category, i.location_label].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)));
});

const filteredMovements = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return movements.value;
  return movements.value.filter((m) => [m.item?.name, m.borrower_name, m.movement_type, m.note].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)));
});

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const res = await apiFetch('/api/inventory');
    items.value = res.items || [];
    movements.value = res.movements || [];
    if (!batchForm.item_id && items.value.length) batchForm.item_id = items.value[0].id;
    if (!adjustForm.item_id && items.value.length) adjustForm.item_id = items.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitItem() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/inventory/items', { method: 'POST', body: JSON.stringify(itemForm) });
    itemForm.sku = '';
    itemForm.name = '';
    showItemModal.value = false;
    notice.value = 'Item sarpras/perpustakaan ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitBatch() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch(`/api/inventory/items/${batchForm.item_id}/batches`, {
      method: 'POST',
      body: JSON.stringify({ batch_number: batchForm.batch_number, condition_status: batchForm.condition_status, qty: batchForm.qty, notes: batchForm.notes }),
    });
    batchForm.batch_number = '';
    showBatchModal.value = false;
    notice.value = 'Pengadaan batch berhasil dicatat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitAdjust() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch(`/api/inventory/items/${adjustForm.item_id}/adjust`, {
      method: 'POST',
      body: JSON.stringify({ movement_type: adjustForm.movement_type, qty: adjustForm.qty, borrower_name: adjustForm.borrower_name, note: adjustForm.note }),
    });
    adjustForm.borrower_name = '';
    adjustForm.note = '';
    showAdjustModal.value = false;
    notice.value = 'Sirkulasi sarpras/buku diperbarui.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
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

    <AppDataTable v-if="activeTab === 'items'" title="Daftar Sarpras & Koleksi Perpustakaan" :is-empty="filteredItems.length === 0" empty-text="Belum ada data sarpras atau buku.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>SKU &amp; Nama</th><th>Kategori</th><th>Lokasi</th><th>Stok</th><th>Harga Satuan</th></tr></template>
      <template #body>
        <tr v-for="i in filteredItems" :key="i.id">
          <td><strong>{{ i.name }}</strong><div class="sub mono">{{ i.sku }}</div></td>
          <td><span class="pill-badge" data-tone="mint">{{ i.category }}</span></td>
          <td>{{ i.location_label || '—' }}</td>
          <td class="mono"><strong>{{ i.stock_qty }}</strong> {{ i.unit_label }} <span v-if="i.stock_qty <= i.min_stock" class="pill-badge" data-tone="yellow">Menipis</span></td>
          <td class="mono">{{ formatIdr(i.unit_cost_idr) }}</td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else title="Log Sirkulasi & Mutasi Stok" :is-empty="filteredMovements.length === 0" empty-text="Belum ada sirkulasi barang/buku.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Item</th><th>Jenis</th><th>Perubahan</th><th>Peminjam / Catatan</th></tr></template>
      <template #body>
        <tr v-for="m in filteredMovements" :key="m.id">
          <td><strong>{{ m.item?.name }}</strong></td>
          <td><span class="pill-badge" :data-tone="m.movement_type === 'out_pinjam' ? 'yellow' : 'mint'">{{ m.movement_type }}</span></td>
          <td class="mono">{{ m.qty_delta > 0 ? `+${m.qty_delta}` : m.qty_delta }} (sisa {{ m.balance_after }})</td>
          <td>{{ m.borrower_name || '—' }}<div class="sub">{{ m.note || '—' }}</div></td>
        </tr>
      </template>
    </AppDataTable>

    <AppFormModal :open="showItemModal" title="Tambah Sarpras / Buku" submit-label="Simpan Item" :loading="saving" @close="showItemModal = false" @submit="submitItem">
      <AppFormSection title="Identitas Item">
        <AppTextField v-model.trim="itemForm.sku" label="SKU / Kode *" required />
        <AppTextField v-model.trim="itemForm.name" label="Nama Barang / Judul Buku *" required />
        <AppSelect v-model="itemForm.category" label="Kategori" :options="[{ value: 'buku_perpus', label: 'Buku Perpustakaan' }, { value: 'sarpras', label: 'Sarana & Prasarana' }, { value: 'alat_lab', label: 'Alat Laboratorium' }, { value: 'seragam', label: 'Seragam / Atribut' }]" />
        <AppTextField v-model.trim="itemForm.unit_label" label="Satuan" placeholder="eks / unit" />
        <AppTextField v-model.trim="itemForm.location_label" label="Lokasi / Rak" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showBatchModal" title="Terima Pengadaan Batch" submit-label="Catat Stok Masuk" :loading="saving" @close="showBatchModal = false" @submit="submitBatch">
      <AppFormSection title="Detail Pengadaan">
        <AppSelect v-model="batchForm.item_id" label="Item" searchable :options="items.map((i) => ({ value: i.id, label: `${i.name} (${i.sku})` }))" />
        <AppTextField v-model.trim="batchForm.batch_number" label="Nomor Batch / Pengadaan *" required />
        <AppTextField v-model.number="batchForm.qty" type="number" min="1" label="Jumlah Masuk *" required />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showAdjustModal" title="Sirkulasi Pinjam / Kembali" submit-label="Simpan Sirkulasi" :loading="saving" @close="showAdjustModal = false" @submit="submitAdjust">
      <AppFormSection title="Detail Mutasi">
        <AppSelect v-model="adjustForm.item_id" label="Item" searchable :options="items.map((i) => ({ value: i.id, label: `${i.name} (stok ${i.stock_qty})` }))" />
        <AppSelect v-model="adjustForm.movement_type" label="Jenis" :options="[{ value: 'out_pinjam', label: 'Peminjaman (Keluar)' }, { value: 'return_kembali', label: 'Pengembalian (Masuk)' }, { value: 'adjustment', label: 'Penyesuaian Opname' }]" />
        <AppTextField v-model.number="adjustForm.qty" type="number" min="1" label="Jumlah *" required />
        <AppTextField v-model.trim="adjustForm.borrower_name" label="Nama Peminjam (Siswa / Guru)" />
        <AppTextField v-model.trim="adjustForm.note" label="Catatan" />
      </AppFormSection>
    </AppFormModal>
  </section>
</template>
