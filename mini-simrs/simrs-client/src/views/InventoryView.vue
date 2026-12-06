<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { apiFetch, formatIdr, hasPermission } from '../lib/api';

const items = ref<any[]>([]);
const movements = ref<any[]>([]);
const error = ref('');
const notice = ref('');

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
    notice.value = 'Kebijakan dinamis farmasi & kasir berhasil diperbarui.';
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
    notice.value = 'Item obat/alkes standar Indonesia ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function receiveBatch() {
  error.value = '';
  try {
    await apiFetch(`/api/inventory/items/${batchForm.item_id}/batches`, {
      method: 'POST',
      body: JSON.stringify(batchForm),
    });
    batchForm.batch_no = '';
    notice.value = 'Batch & tanggal kedaluwarsa baru diterima ke gudang.';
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

    <!-- KEBIJAKAN DINAMIS RS -->
    <form v-if="hasPermission('inventory.manage')" class="card form-stack" @submit.prevent="savePolicy">
      <h3>Kebijakan Dinamis Farmasi & Billing RS</h3>
      <div class="form-grid">
        <label>Strategi Pengeluaran Batch Obat
          <select v-model="policyForm.stock_allocation_strategy">
            <option value="fefo">FEFO (First Expired First Out — Standar RS Indonesia)</option>
            <option value="fifo">FIFO (First In First Out)</option>
          </select>
        </label>
        <label>Biaya Embalase Default (IDR)<input v-model.number="policyForm.default_embalase_fee_idr" type="number" min="0" /></label>
        <label>Jasa Racikan Default (IDR)<input v-model.number="policyForm.default_racikan_fee_idr" type="number" min="0" /></label>
      </div>
      <div class="row-actions">
        <label class="inline-check"><input v-model="policyForm.require_pharmacy_verification" type="checkbox" /> Wajib Telaah Resep (7 Benar) sebelum serah obat</label>
        <label class="inline-check"><input v-model="policyForm.allow_partial_payment" type="checkbox" /> Izinkan Pembayaran Parsial / Cicilan di Kasir</label>
      </div>
      <button type="submit" class="btn-primary">Simpan Kebijakan Dinamis</button>
    </form>

    <div class="two-col" v-if="hasPermission('inventory.manage')">
      <form class="card form-stack" @submit.prevent="createItem">
        <h3>Tambah Master Obat / Alkes (Standar Indonesia)</h3>
        <div class="form-grid">
          <label>SKU<input v-model.trim="form.sku" required placeholder="OBT-001" /></label>
          <label>Nama Barang / Generik<input v-model.trim="form.name" required /></label>
          <label>Kategori<select v-model="form.category"><option value="medicine">Obat</option><option value="consumable">BHP / Alkes Habis Pakai</option><option value="equipment">Peralatan</option></select></label>
          <label>Golongan Obat
            <select v-model="form.drug_class">
              <option value="bebas">Obat Bebas (Hijau)</option>
              <option value="bebas_terbatas">Obat Bebas Terbatas (Biru)</option>
              <option value="keras">Obat Keras (Merah K)</option>
              <option value="psikotropika">Psikotropika</option>
              <option value="narkotika">Narkotika</option>
              <option value="alkes">Alkes / BHP</option>
            </select>
          </label>
          <label>Bentuk Sediaan<input v-model.trim="form.dosage_form" placeholder="tablet / sirup / injeksi" /></label>
          <label>Kekuatan / Dosis<input v-model.trim="form.strength" placeholder="500 mg" /></label>
          <label>Kode KFA (Siap SATUSEHAT)<input v-model.trim="form.kfa_code" placeholder="Opsional" /></label>
          <label>Satuan<input v-model.trim="form.unit_label" required /></label>
          <label>Harga Jual (IDR)<input v-model.number="form.sell_price_idr" type="number" min="0" required /></label>
          <label>Stok Awal<input v-model.number="form.stock_qty" type="number" min="0" required /></label>
          <label>No. Batch Awal<input v-model.trim="form.initial_batch_no" placeholder="B26-01" /></label>
          <label>Tanggal Kedaluwarsa<input v-model="form.initial_expired_at" type="date" /></label>
        </div>
        <button class="btn-primary" type="submit">Simpan Barang</button>
      </form>

      <form class="card form-stack" @submit.prevent="receiveBatch">
        <h3>Penerimaan Batch & Expired Date</h3>
        <div class="form-grid">
          <label>Pilih Item
            <select v-model="batchForm.item_id" required>
              <option v-for="i in items" :key="i.id" :value="i.id">{{ i.sku }} — {{ i.name }}</option>
            </select>
          </label>
          <label>Nomor Batch<input v-model.trim="batchForm.batch_no" required placeholder="BATCH-26B" /></label>
          <label>Tanggal Expired<input v-model="batchForm.expired_at" type="date" required /></label>
          <label>Jumlah Diterima<input v-model.number="batchForm.qty" type="number" min="1" required /></label>
          <label>Harga Beli (IDR)<input v-model.number="batchForm.buy_price_idr" type="number" min="0" /></label>
        </div>
        <button class="btn-primary" type="submit">Terima Batch ke Gudang</button>
      </form>
    </div>

    <div class="card">
      <h3>Stok Obat, Golongan & Batch Kedaluwarsa ({{ items.length }})</h3>
      <table class="tbl">
        <thead><tr><th>SKU & Nama</th><th>Golongan & Sediaan</th><th>Total Stok</th><th>Batch & ED Aktif</th><th>Harga Jual</th></tr></thead>
        <tbody>
          <tr v-for="i in items" :key="i.id">
            <td><code>{{ i.sku }}</code> · <strong>{{ i.name }}</strong><div class="sub" v-if="i.kfa_code">KFA: {{ i.kfa_code }}</div></td>
            <td><span class="cred-pill">{{ i.drug_class }}</span><div class="sub">{{ i.dosage_form || '-' }} {{ i.strength || '' }}</div></td>
            <td><strong>{{ i.stock_qty }}</strong> {{ i.unit_label }}</td>
            <td>
              <div v-for="b in i.batches" :key="b.id" class="cred-row">
                <span>{{ b.batch_no }}: {{ b.qty_remaining }} (ED {{ b.expired_at?.slice(0, 10) }})</span>
                <span class="cred-pill" :data-state="b.expiry_status === 'expired' ? 'expired' : (b.expiry_status === 'near_expired' ? 'expiring_soon' : 'valid')">{{ b.expiry_status }}</span>
              </div>
              <span v-if="!i.batches?.length" class="sub">Tanpa batch</span>
            </td>
            <td>{{ formatIdr(i.sell_price_idr) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
