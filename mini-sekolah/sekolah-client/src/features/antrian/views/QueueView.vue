<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { CalendarClock, CheckCircle2, Printer, RefreshCw, Ticket } from 'lucide-vue-next';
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
import { apiFetch, executePrint } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';
import { useInfiniteSlice } from '@/lib/useInfiniteSlice';

const activeTab = ref<'queues' | 'reservations'>('queues');
const searchQuery = useHeaderSearch('Cari nomor antrean, tamu, wali murid, atau layanan...');

const queues = ref<any[]>([]);
const reservations = ref<any[]>([]);
const channels = ref<any[]>([]);
const error = ref('');
const notice = ref('');
const loading = ref(false);

const showQueueModal = ref(false);
const showReservationModal = ref(false);
const saving = ref(false);

const queueForm = reactive({
  queue_channel_id: '' as string | number,
  visitor_name: '',
  visitor_phone: '',
  service_purpose: '',
});

const rsvForm = reactive({
  queue_channel_id: '' as string | number,
  visitor_name: '',
  visitor_phone: '',
  nisn: '',
  reserved_date: new Date().toISOString().slice(0, 10),
  slot_time: '09:00',
  notes: '',
});

const tabs = computed<AppTabItem[]>(() => [
  { value: 'queues', label: 'Antrean Hari Ini', icon: Ticket, count: filteredQueues.value.length },
  { value: 'reservations', label: 'Janji Temu & PPDB', icon: CalendarClock, count: filteredReservations.value.length },
]);

useHeaderWidgets(() => [
  { id: 'q-total', label: 'TOTAL ANTREAN', value: queues.value.length, meta: 'Hari ini', tone: 'blue', icon: Ticket },
  { id: 'q-wait', label: 'MENUNGGU', value: queues.value.filter((q) => q.status === 'waiting').length, meta: 'Belum dipanggil', tone: 'yellow', icon: CalendarClock },
  { id: 'q-done', label: 'SELESAI', value: queues.value.filter((q) => q.status === 'done').length, meta: 'Terlayani', tone: 'mint', icon: CheckCircle2 },
  { id: 'rsv-total', label: 'JANJI TEMU', value: reservations.value.length, meta: 'Terdaftar', tone: 'lavender', icon: CalendarClock },
]);

useHeaderCreateActions(() => [
  { id: 'take-queue', label: 'Ambil Antrean TU', subtitle: 'Terbitkan nomor antrean baru', icon: Ticket, onClick: () => (showQueueModal.value = true) },
  { id: 'new-rsv', label: 'Buat Janji Temu', subtitle: 'Reservasi wali murid / PPDB', icon: CalendarClock, onClick: () => (showReservationModal.value = true) },
]);

const filteredQueues = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return queues.value;
  return queues.value.filter((row) =>
    [row.queue_number, row.visitor_name, row.service_purpose, row.channel?.name, row.status]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredReservations = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return reservations.value;
  return reservations.value.filter((row) =>
    [row.reservation_code, row.visitor_name, row.nisn, row.status]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const queueSlice = useInfiniteSlice(filteredQueues);
const rsvSlice = useInfiniteSlice(filteredReservations);

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const [qRes, rRes] = await Promise.all([apiFetch('/api/queues'), apiFetch('/api/reservations')]);
    queues.value = qRes.queues || [];
    channels.value = qRes.channels || [];
    reservations.value = rRes.reservations || [];
    if (!queueForm.queue_channel_id && channels.value.length) queueForm.queue_channel_id = channels.value[0].id;
    if (!rsvForm.queue_channel_id && channels.value.length) rsvForm.queue_channel_id = channels.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitQueue() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/queues', {
      method: 'POST',
      body: JSON.stringify({ ...queueForm, queue_channel_id: queueForm.queue_channel_id ? Number(queueForm.queue_channel_id) : null }),
    });
    queueForm.visitor_name = '';
    queueForm.visitor_phone = '';
    queueForm.service_purpose = '';
    showQueueModal.value = false;
    notice.value = 'Nomor antrean berhasil diterbitkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function setQueueStatus(q: any, status: string) {
  error.value = '';
  try {
    await apiFetch(`/api/queues/${q.id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function printQueue(q: any) {
  error.value = '';
  try {
    await executePrint('queue_ticket', q.id);
  } catch (err: any) {
    error.value = err.message;
  }
}

async function submitReservation() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/reservations', {
      method: 'POST',
      body: JSON.stringify({ ...rsvForm, queue_channel_id: rsvForm.queue_channel_id ? Number(rsvForm.queue_channel_id) : null }),
    });
    rsvForm.visitor_name = '';
    rsvForm.visitor_phone = '';
    rsvForm.nisn = '';
    rsvForm.notes = '';
    showReservationModal.value = false;
    notice.value = 'Janji temu berhasil dibuat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function checkInReservation(r: any) {
  error.value = '';
  try {
    await apiFetch(`/api/reservations/${r.id}/check-in`, { method: 'POST' });
    notice.value = `Check-in ${r.reservation_code} masuk ke antrean.`;
    await loadAll();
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
      <div class="row-actions">
        <button type="button" class="btn-icon-only" title="Segarkan" :disabled="loading" @click="loadAll">
          <RefreshCw :size="15" />
        </button>
      </div>
    </div>

    <AppDataTable
      v-if="activeTab === 'queues'"
      title="Antrean Tata Usaha & PPDB"
      :is-empty="filteredQueues.length === 0"
      empty-text="Belum ada antrean TU/PPDB hari ini."
      :shown-count="queueSlice.visibleItems.value.length"
      :total-count="filteredQueues.length"
      :has-more="queueSlice.hasMore.value"
      :set-sentinel="queueSlice.setSentinel"
      item-label="antrean"
    >
      <template #filters>
        <AppFilterBar :loading="loading" @reload="loadAll" />
      </template>
      <template #head>
        <tr><th>Nomor</th><th>Pemohon</th><th>Loket &amp; Tujuan</th><th>Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="item in queueSlice.visibleItems.value" :key="item.id">
          <td><strong class="mono">{{ item.queue_number }}</strong><div class="sub">{{ item.source }}</div></td>
          <td><strong>{{ item.visitor_name || 'Tamu' }}</strong><div class="sub">{{ item.visitor_phone || '—' }}</div></td>
          <td>{{ item.channel?.name || 'Tata Usaha' }}<div class="sub">{{ item.service_purpose || '—' }}</div></td>
          <td><span class="pill-badge" :data-tone="item.status === 'done' ? 'mint' : item.status === 'called' ? 'blue' : 'yellow'">{{ item.status }}</span></td>
          <td>
            <div class="row-actions">
              <AppButton v-if="item.status === 'waiting'" size="sm" variant="secondary" @click="setQueueStatus(item, 'called')">Panggil</AppButton>
              <AppButton v-if="item.status !== 'done'" size="sm" variant="primary" @click="setQueueStatus(item, 'done')">Selesai</AppButton>
              <AppButton size="sm" variant="ghost" title="Cetak Tiket Antrean" @click="printQueue(item)"><Printer :size="13" /></AppButton>
            </div>
          </td>
        </tr>
      </template>
      <template #mobile>
        <div v-for="item in queueSlice.visibleItems.value" :key="item.id" class="m-card">
          <div class="m-card-head">
            <strong class="mono">{{ item.queue_number }}</strong>
            <span class="pill-badge" :data-tone="item.status === 'done' ? 'mint' : 'yellow'">{{ item.status }}</span>
          </div>
          <div>{{ item.visitor_name || 'Tamu' }} · {{ item.channel?.name || 'Tata Usaha' }}</div>
        </div>
      </template>
    </AppDataTable>

    <AppDataTable
      v-else
      title="Janji Temu & PPDB"
      :is-empty="filteredReservations.length === 0"
      empty-text="Belum ada janji temu terdaftar."
      :shown-count="rsvSlice.visibleItems.value.length"
      :total-count="filteredReservations.length"
      :has-more="rsvSlice.hasMore.value"
      :set-sentinel="rsvSlice.setSentinel"
      item-label="janji temu"
    >
      <template #filters>
        <AppFilterBar :loading="loading" @reload="loadAll" />
      </template>
      <template #head>
        <tr><th>Kode</th><th>Nama Tamu / Wali</th><th>Tanggal &amp; Jam</th><th>Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="item in rsvSlice.visibleItems.value" :key="item.id">
          <td><code class="mono">{{ item.reservation_code }}</code></td>
          <td><strong>{{ item.visitor_name }}</strong><div class="sub">NISN: {{ item.nisn || '—' }}</div></td>
          <td class="mono">{{ item.reserved_date }} · {{ item.slot_time }}</td>
          <td><span class="pill-badge" :data-tone="item.status === 'checked_in' ? 'mint' : 'lavender'">{{ item.status }}</span></td>
          <td>
            <AppButton v-if="item.status === 'booked'" size="sm" variant="primary" @click="checkInReservation(item)">Check-in</AppButton>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <AppFormModal :open="showQueueModal" title="Ambil Nomor Antrean TU / PPDB" submit-label="Terbitkan Nomor" :loading="saving" @close="showQueueModal = false" @submit="submitQueue">
      <AppFormSection title="Detail Antrean">
        <AppSelect v-model="queueForm.queue_channel_id" label="Loket Layanan" :options="channels.map((c) => ({ value: c.id, label: `${c.prefix} · ${c.name}` }))" />
        <AppTextField v-model.trim="queueForm.visitor_name" label="Nama Tamu / Wali Murid *" required />
        <AppTextField v-model.trim="queueForm.visitor_phone" label="No. Telepon" />
        <AppTextField v-model.trim="queueForm.service_purpose" label="Keperluan Layanan" placeholder="Legalisir ijazah / Daftar PPDB" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showReservationModal" title="Buat Janji Temu / PPDB" submit-label="Simpan Janji Temu" :loading="saving" @close="showReservationModal = false" @submit="submitReservation">
      <AppFormSection title="Data Pengunjung">
        <AppSelect v-model="rsvForm.queue_channel_id" label="Loket Tujuan" :options="channels.map((c) => ({ value: c.id, label: `${c.prefix} · ${c.name}` }))" />
        <AppTextField v-model.trim="rsvForm.visitor_name" label="Nama Lengkap *" required />
        <AppTextField v-model.trim="rsvForm.nisn" label="NISN Siswa (Opsional)" />
        <AppTextField v-model.trim="rsvForm.reserved_date" type="date" label="Tanggal Kunjungan *" required />
        <AppTextField v-model.trim="rsvForm.slot_time" label="Jam Slot *" required />
      </AppFormSection>
    </AppFormModal>
  </section>
</template>
