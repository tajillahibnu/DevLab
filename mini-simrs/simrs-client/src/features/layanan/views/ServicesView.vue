<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Activity, CheckCircle2, ClipboardList, FlaskConical, RefreshCw } from 'lucide-vue-next';
import { AppDataTable, AppFormModal, AppFormSection, AppModal, AppSelect, AppTableWidgetMenu, AppTabs, AppTextArea, AppTextField } from '@/components/ui';
import { apiFetch, formatIdr, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const activeTab = ref<'orders' | 'catalog'>('orders');
const searchQuery = useHeaderSearch({
  placeholder: () =>
    activeTab.value === 'orders'
      ? 'Cari pasien, no. RM, kunjungan, atau order layanan...'
      : 'Cari kode, nama layanan, atau kategori tarif...',
  scopeKey: () => activeTab.value,
});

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

useHeaderWidgets(() => [
  {
    id: 'catalog',
    label: 'KATALOG LAYANAN',
    value: services.value.length,
    meta: 'Tindakan, Konsul, Lab & Rad',
    tone: 'peach',
    icon: Activity,
  },
  {
    id: 'pending-orders',
    label: 'MENUNGGU HASIL',
    value: pendingOrders.value,
    meta: 'Order penunjang aktif',
    tone: 'yellow',
    icon: FlaskConical,
  },
  {
    id: 'total-orders',
    label: 'TOTAL ORDER',
    value: orders.value.length,
    meta: 'Terintegrasi ke Billing',
    tone: 'mint',
    icon: CheckCircle2,
  },
  {
    id: 'supporting-channels',
    label: 'SALURAN PENUNJANG',
    value: channels.value.filter((c) => c.category === 'supporting').length,
    meta: 'Antrean otomatis',
    tone: 'blue',
    icon: ClipboardList,
  },
]);
const filteredOrders = computed(() => {
  const q = activeTab.value === 'orders' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return orders.value;
  return orders.value.filter((o) =>
    `${o.encounter?.patient?.name || ''} ${o.encounter?.patient?.mrn || ''} ${o.encounter?.encounter_no || ''} ${o.service?.name || ''} ${o.supporting_queue?.queue_number || ''} ${o.status}`
      .toLowerCase()
      .includes(q),
  );
});
const filteredServices = computed(() => {
  const q = activeTab.value === 'catalog' ? searchQuery.value.trim().toLowerCase() : '';
  if (!q) return services.value;
  return services.value.filter((s) => `${s.code} ${s.name} ${s.category} ${s.unit?.name || ''}`.toLowerCase().includes(q));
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
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <AppTabs
        v-model="activeTab"
        :items="[
          { value: 'orders', label: 'Worklist Penunjang & Tindakan', count: filteredOrders.length },
          { value: 'catalog', label: 'Master Tarif Layanan', count: filteredServices.length },
        ]"
        aria-label="Tab Master Layanan"
      />
    </div>

    <AppDataTable
      v-if="activeTab === 'orders'"
      title="Worklist Order Penunjang"
      :badge="`${filteredOrders.length} Order`"
      :is-empty="filteredOrders.length === 0"
      empty-text="Belum ada order layanan penunjang yang cocok."
      :shown-count="filteredOrders.length"
      :total-count="orders.length"
      item-label="order"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
        <AppTableWidgetMenu />
      </template>
      <template #head>
        <tr><th>Pasien &amp; Kunjungan</th><th>Layanan</th><th>Antrean</th><th>Status &amp; Hasil</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="o in filteredOrders" :key="o.id">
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
        <AppTableWidgetMenu />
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

    <AppFormModal
      :open="showServiceModal"
      title="Tambah Master Layanan"
      submit-label="Simpan Layanan"
      @close="showServiceModal = false"
      @submit="createService"
    >
      <AppFormSection title="1. Identitas & Kategori Layanan">
        <AppTextField v-model.trim="form.code" label="Kode Layanan *" placeholder="TND-001" required />
        <AppTextField v-model.trim="form.name" label="Nama Layanan *" placeholder="Nama tindakan / pemeriksaan" required />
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
      </AppFormSection>

      <AppFormSection title="2. Unit Pelaksana, Antrean & Tarif">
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
      </AppFormSection>
    </AppFormModal>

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
