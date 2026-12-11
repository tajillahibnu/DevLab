<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Activity, CheckCircle2, ClipboardList, FlaskConical, Plus, RefreshCw, Search } from 'lucide-vue-next';
import { AppDataTable, AppModal, AppGroupField, AppSelect, AppTabs, AppTextArea, AppTextField } from '@/components/ui';
import { apiFetch, formatIdr, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';

const activeTab = ref<'orders' | 'catalog'>('orders');
const searchQuery = useHeaderSearch('Cari layanan, tindakan, atau order penunjang...');

const services = ref<any[]>([]);
const orders = ref<any[]>([]);
const units = ref<any[]>([]);
const channels = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const showServiceModal = ref(false);

useHeaderCreateActions(() =>
  hasPermission('services.manage')
    ? [
        {
          id: 'service',
          label: 'Tambah Layanan / Tindakan',
          subtitle: 'Tambahkan tarif layanan klinis atau penunjang',
          icon: FlaskConical,
          onClick: () => {
            showServiceModal.value = true;
          },
        },
      ]
    : [],
);
const serviceGroupPopup = ref<'info' | 'tarif' | null>(null);
const completingOrder = ref<any>(null);
const resultNoteDraft = ref('Hasil dalam batas normal');

const form = reactive({
  code: '',
  name: '',
  category: 'procedure',
  unit_id: '' as string | number,
  queue_channel_id: '' as string | number,
  facility_fee_idr: 50000,
  doctor_fee_idr: 50000,
});

const pendingOrders = computed(() => orders.value.filter((o) => o.status !== 'completed').length);
const filteredServices = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return services.value;
  return services.value.filter((s) => `${s.code} ${s.name} ${s.category}`.toLowerCase().includes(q));
});

async function loadAll() {
  error.value = '';
  try {
    const [svcRes, hrisRes, qRes] = await Promise.all([
      apiFetch<{ services: any[]; orders: any[] }>('/api/services'),
      apiFetch<{ units: any[] }>('/api/hris'),
      apiFetch<{ channels: any[] }>('/api/queues'),
    ]);
    services.value = svcRes.services;
    orders.value = svcRes.orders;
    units.value = hrisRes.units;
    channels.value = qRes.channels || [];
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createService() {
  error.value = '';
  try {
    await apiFetch('/api/services', {
      method: 'POST',
      body: JSON.stringify({
        ...form,
        unit_id: form.unit_id ? Number(form.unit_id) : null,
        queue_channel_id: form.queue_channel_id ? Number(form.queue_channel_id) : null,
        facility_fee_idr: Number(form.facility_fee_idr),
        doctor_fee_idr: Number(form.doctor_fee_idr),
      }),
    });
    form.code = '';
    form.name = '';
    showServiceModal.value = false;
    notice.value = 'Layanan baru ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function openComplete(ord: any) {
  completingOrder.value = ord;
  resultNoteDraft.value = ord.result_notes || 'Hasil dalam batas normal';
}

async function submitComplete() {
  if (!completingOrder.value) return;
  error.value = '';
  try {
    await apiFetch(`/api/encounter-services/${completingOrder.value.id}/complete`, {
      method: 'POST',
      body: JSON.stringify({ result_notes: resultNoteDraft.value }),
    });
    completingOrder.value = null;
    notice.value = 'Order tindakan/penunjang diselesaikan.';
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
        <span class="icon-squircle" data-tone="peach"><Activity :size="20" /></span>
        <div><small>KATALOG LAYANAN</small><strong>{{ services.length }}</strong><span class="meta">Tindakan, Konsul, Lab & Rad</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="yellow"><FlaskConical :size="20" /></span>
        <div><small>MENUNGGU HASIL</small><strong>{{ pendingOrders }}</strong><span class="meta">Order penunjang aktif</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="mint"><CheckCircle2 :size="20" /></span>
        <div><small>TOTAL ORDER</small><strong>{{ orders.length }}</strong><span class="meta">Terintegrasi ke Billing</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="blue"><ClipboardList :size="20" /></span>
        <div><small>SALURAN PENUNJANG</small><strong>{{ channels.filter((c) => c.category === 'supporting').length }}</strong><span class="meta">Antrean otomatis</span></div>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <AppTabs
        v-model="activeTab"
        :items="[
          { value: 'orders', label: 'Worklist Penunjang & Tindakan', count: orders.length },
          { value: 'catalog', label: 'Master Tarif Layanan', count: services.length },
        ]"
        aria-label="Tab Master Layanan"
      />
      <div class="row-actions">
        <div class="search-wrap"><Search :size="15" color="#7A94A6" /><input v-model.trim="searchQuery" placeholder="Cari layanan..." /></div>
        <button type="button" class="btn-secondary" @click="loadAll"><RefreshCw :size="14" /> Refresh</button>
        <button v-if="hasPermission('hris.manage')" type="button" class="btn-primary" @click="showServiceModal = true"><Plus :size="14" /> Tambah Layanan</button>
      </div>
    </div>

    <AppDataTable
      v-if="activeTab === 'orders'"
      title="Worklist Order Penunjang"
      :badge="`${orders.length} Order`"
      :is-empty="orders.length === 0"
      empty-text="Belum ada order layanan penunjang."
      :shown-count="orders.length"
      :total-count="orders.length"
      item-label="order"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
      </template>
      <template #head>
        <tr><th>Pasien &amp; Kunjungan</th><th>Layanan</th><th>Antrean</th><th>Status &amp; Hasil</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="o in orders" :key="o.id">
          <td><strong>{{ o.encounter?.patient?.name }}</strong><div class="sub mono-num">{{ o.encounter?.patient?.mrn }} · {{ o.encounter?.encounter_no }}</div></td>
          <td>{{ o.service?.name }} (×{{ o.qty }})<div class="sub mono-num">{{ formatIdr(o.line_total_idr) }}</div></td>
          <td><span v-if="o.supporting_queue" class="pill-badge" data-tone="blue">{{ o.supporting_queue.queue_number }}</span><span v-else>-</span></td>
          <td><span class="pill-badge" :data-tone="o.status === 'completed' ? 'mint' : 'yellow'">{{ o.status }}</span><div class="sub">{{ o.result_notes || '-' }}</div></td>
          <td>
            <button v-if="o.status !== 'completed' && hasPermission('rajal.soap')" type="button" class="btn-small" @click="openComplete(o)">
              Input Hasil
            </button>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable
      v-else
      title="Master Tarif Layanan"
      :badge="`${filteredServices.length} Layanan`"
      :is-empty="filteredServices.length === 0"
      empty-text="Belum ada master tarif layanan yang cocok."
      :shown-count="filteredServices.length"
      :total-count="services.length"
      item-label="layanan"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
      </template>
      <template #head>
        <tr><th>Kode &amp; Nama</th><th>Kategori</th><th>Unit</th><th>Jasa Sarana</th><th>Jasa Medis</th><th>Tarif Total</th></tr>
      </template>
      <template #body>
        <tr v-for="s in filteredServices" :key="s.id">
          <td><code>{{ s.code }}</code> · <strong>{{ s.name }}</strong></td>
          <td><span class="pill-badge" data-tone="peach">{{ s.category }}</span></td>
          <td>{{ s.unit?.name || '-' }}</td>
          <td class="mono-num">{{ formatIdr(s.facility_fee_idr) }}</td>
          <td class="mono-num">{{ formatIdr(s.doctor_fee_idr) }}</td>
          <td class="mono-num"><strong>{{ formatIdr(s.total_price_idr) }}</strong></td>
        </tr>
      </template>
    </AppDataTable>

    <AppModal :open="showServiceModal" title="Tambah Master Layanan" @close="showServiceModal = false; serviceGroupPopup = null">
      <div class="form-stack">
        <AppGroupField
          title="1. Identitas & Kategori Layanan"
          :has-data="Boolean(form.code || form.name)"
          badge="Wajib"
          :items="[
            { label: 'Kode & Nama', value: [form.code, form.name].filter(Boolean).join(' — ') || '-' },
            { label: 'Kategori', value: form.category },
          ]"
          @open="serviceGroupPopup = 'info'"
        />
        <AppGroupField
          title="2. Unit Pelaksana, Antrean & Tarif"
          :has-data="Boolean(form.facility_fee_idr || form.doctor_fee_idr || form.unit_id)"
          :items="[
            { label: 'Unit & Antrean', value: [units.find((u) => u.id === form.unit_id)?.name || 'Semua Unit', channels.find((c) => c.id === form.queue_channel_id)?.name || 'Tanpa Antrean'].join(' · ') },
            { label: 'Komponen Tarif', value: `Sarana: ${formatIdr(form.facility_fee_idr)} · Medis: ${formatIdr(form.doctor_fee_idr)}` },
          ]"
          @open="serviceGroupPopup = 'tarif'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showServiceModal = false; serviceGroupPopup = null">Batal</button>
        <button type="button" class="btn-primary" @click="createService">Simpan Layanan</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(serviceGroupPopup)"
      nested
      show-back
      :title="serviceGroupPopup === 'info' ? 'Identitas & Kategori Layanan' : 'Unit, Antrean & Tarif'"
      @back="serviceGroupPopup = null"
      @close="serviceGroupPopup = null"
    >
      <div v-if="serviceGroupPopup === 'info'" class="form-stack">
        <AppTextField v-model.trim="form.code" label="Kode Layanan" placeholder="TND-001" required />
        <AppTextField v-model.trim="form.name" label="Nama Layanan" placeholder="Nama tindakan / pemeriksaan" required />
        <AppSelect
          v-model="form.category"
          label="Kategori Layanan"
          :options="[
            { value: 'consultation', label: 'Konsultasi' },
            { value: 'procedure', label: 'Tindakan Medis' },
            { value: 'laboratory', label: 'Laboratorium' },
            { value: 'radiology', label: 'Radiologi' },
            { value: 'nursing', label: 'Keperawatan' },
          ]"
        />
      </div>
      <div v-else-if="serviceGroupPopup === 'tarif'" class="form-stack">
        <AppSelect
          v-model="form.unit_id"
          label="Unit Pelaksana"
          placeholder="Semua Unit"
          clearable
          :options="units.map((u) => ({ value: u.id, label: u.name }))"
        />
        <AppSelect
          v-model="form.queue_channel_id"
          label="Saluran Antrean"
          placeholder="Tanpa Antrean"
          clearable
          :options="channels.map((c) => ({ value: c.id, label: `[${c.prefix}] ${c.name}` }))"
        />
        <AppTextField v-model.number="form.facility_fee_idr" type="number" min="0" label="Jasa Sarana (IDR)" required />
        <AppTextField v-model.number="form.doctor_fee_idr" type="number" min="0" label="Jasa Medis (IDR)" required />
      </div>
      <template #footer>
        <button type="button" class="btn-primary" @click="serviceGroupPopup = null">Simpan Bagian</button>
      </template>
    </AppModal>

    <AppModal :open="Boolean(completingOrder)" title="Input Hasil Pemeriksaan Penunjang" @close="completingOrder = null">
      <form id="svc-complete-form" class="form-stack" @submit.prevent="submitComplete">
        <p class="sub" v-if="completingOrder">Layanan: <strong>{{ completingOrder.service?.name }}</strong> — {{ completingOrder.encounter?.patient?.name }}</p>
        <AppTextArea v-model="resultNoteDraft" label="Hasil Pemeriksaan / Catatan" placeholder="Masukkan hasil lab/radiologi..." :rows="3" required />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="completingOrder = null">Batal</button>
        <button type="submit" form="svc-complete-form" class="btn-primary">Simpan &amp; Selesaikan</button>
      </template>
    </AppModal>
  </section>
</template>
