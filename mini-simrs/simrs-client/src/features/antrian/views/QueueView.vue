<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { CalendarCheck, CalendarClock, Plus, Printer, RefreshCw, Search, Ticket, Users } from 'lucide-vue-next';
import { AppDataTable, AppModal, AppSelect, AppTabs, AppTextField } from '@/components/ui';
import { apiFetch, executePrint } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';

const activeTab = ref<'queues' | 'reservations'>('queues');
const searchQuery = useHeaderSearch('Cari antrean, pasien, atau reservasi...');

const queues = ref<any[]>([]);
const channels = ref<any[]>([]);
const patients = ref<any[]>([]);
const schedulesToday = ref<any[]>([]);
const reservations = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const showQueueModal = ref(false);
const showReservationModal = ref(false);

useHeaderCreateActions(() => [
  {
    id: 'queue',
    label: 'Ambil Nomor Antrean',
    subtitle: 'Daftarkan tiket antrean kunjungan hari ini',
    icon: Ticket,
    onClick: () => {
      showQueueModal.value = true;
    },
  },
  {
    id: 'reservation',
    label: 'Buat Reservasi',
    subtitle: 'Jadwalkan reservasi kunjungan dokter',
    icon: CalendarCheck,
    onClick: () => {
      showReservationModal.value = true;
    },
  },
]);

const queueForm = reactive({
  queue_channel_id: '' as string | number,
  patient_id: '' as string | number,
  doctor_schedule_id: '' as string | number,
});

const resForm = reactive({
  patient_id: '' as string | number,
  doctor_schedule_id: '' as string | number,
  reservation_date: new Date().toISOString().slice(0, 10),
  slot_time: '08:30',
  notes: '',
});

const selectedChannel = computed(() => channels.value.find((c) => c.id === Number(queueForm.queue_channel_id)) || null);
const waitingCount = computed(() => queues.value.filter((q) => q.status === 'waiting').length);
const activeResCount = computed(() => reservations.value.filter((r) => r.status === 'booked').length);
const filteredQueues = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return queues.value;
  return queues.value.filter((row) =>
    `${row.queue_number} ${row.patient?.name || ''} ${row.doctor?.name || ''} ${row.channel?.name || ''}`.toLowerCase().includes(q),
  );
});

async function loadAll() {
  error.value = '';
  try {
    const [qRes, resList, patRes, pracRes] = await Promise.all([
      apiFetch<{ queues: any[]; channels: any[] }>('/api/queues'),
      apiFetch<{ reservations: any[] }>('/api/reservations'),
      apiFetch<{ patients: any[] }>('/api/patients'),
      apiFetch<{ practicing_doctors: any[] }>('/api/hris/practicing-doctors'),
    ]);
    queues.value = qRes.queues;
    channels.value = qRes.channels || [];
    reservations.value = resList.reservations || [];
    patients.value = patRes.patients || [];
    schedulesToday.value = pracRes.practicing_doctors || [];

    if (!queueForm.queue_channel_id && channels.value.length) queueForm.queue_channel_id = channels.value[0].id;
    if (!queueForm.patient_id && patients.value.length) queueForm.patient_id = patients.value[0].id;
    if (!queueForm.doctor_schedule_id && schedulesToday.value.length) queueForm.doctor_schedule_id = schedulesToday.value[0].id;
    if (!resForm.patient_id && patients.value.length) resForm.patient_id = patients.value[0].id;
    if (!resForm.doctor_schedule_id && schedulesToday.value.length) resForm.doctor_schedule_id = schedulesToday.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function takeQueue() {
  error.value = '';
  try {
    const res = await apiFetch<{ queue: any }>('/api/queues', {
      method: 'POST',
      body: JSON.stringify({
        queue_channel_id: Number(queueForm.queue_channel_id),
        patient_id: selectedChannel.value?.requires_identity && queueForm.patient_id ? Number(queueForm.patient_id) : null,
        doctor_schedule_id: selectedChannel.value?.requires_doctor_schedule && queueForm.doctor_schedule_id ? Number(queueForm.doctor_schedule_id) : null,
      }),
    });
    showQueueModal.value = false;
    notice.value = `Nomor antrean ${res.queue.queue_number} dibuat.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createReservation() {
  error.value = '';
  try {
    const res = await apiFetch<{ reservation: any }>('/api/reservations', {
      method: 'POST',
      body: JSON.stringify({
        ...resForm,
        patient_id: Number(resForm.patient_id),
        doctor_schedule_id: Number(resForm.doctor_schedule_id),
      }),
    });
    resForm.notes = '';
    showReservationModal.value = false;
    notice.value = `Reservasi ${res.reservation.reservation_code} dibuat.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function checkInRes(r: any) {
  error.value = '';
  try {
    const res = await apiFetch<{ reservation: any }>(`/api/reservations/${r.id}/check-in`, { method: 'POST' });
    notice.value = `Check-in ${r.reservation_code} berhasil → ${res.reservation.queue?.queue_number}`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function setStatus(q: any, status: string) {
  error.value = '';
  try {
    await apiFetch(`/api/queues/${q.id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function printTicket(q: any) {
  error.value = '';
  try {
    await executePrint('queue_ticket', q.id);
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
        <span class="icon-squircle" data-tone="yellow"><Ticket :size="20" /></span>
        <div><small>MENUNGGU DIPANGGIL</small><strong>{{ waitingCount }}</strong><span class="meta">Dari {{ queues.length }} antrean hari ini</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="blue"><CalendarClock :size="20" /></span>
        <div><small>RESERVASI AKTIF</small><strong>{{ activeResCount }}</strong><span class="meta">Menunggu check-in pasien</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="mint"><Users :size="20" /></span>
        <div><small>SALURAN LAYANAN</small><strong>{{ channels.length }}</strong><span class="meta">Umum, Konsultasi, Penunjang</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="lavender"><CalendarCheck :size="20" /></span>
        <div><small>JADWAL DOKTER HARI INI</small><strong>{{ schedulesToday.length }}</strong><span class="meta">Terhubung kuota Kiosk</span></div>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <AppTabs
        v-model="activeTab"
        :items="[
          { value: 'queues', label: 'Antrean Hari Ini', count: filteredQueues.length },
          { value: 'reservations', label: 'Reservasi & Tenggang', count: reservations.length },
        ]"
        aria-label="Tab Antrean & Reservasi"
      />
      <div class="row-actions">
        <div class="search-wrap"><Search :size="15" color="#7A94A6" /><input v-model.trim="searchQuery" placeholder="Cari nomor, pasien, dokter..." /></div>
        <button type="button" class="btn-secondary" @click="loadAll"><RefreshCw :size="14" /> Refresh</button>
      </div>
    </div>

    <AppDataTable
      v-if="activeTab === 'queues'"
      title="Antrean Aktif"
      :badge="`${filteredQueues.length} Antrean`"
      :is-empty="filteredQueues.length === 0"
      empty-text="Belum ada antrean aktif hari ini."
      :shown-count="filteredQueues.length"
      :total-count="queues.length"
      item-label="antrean"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
      </template>
      <template #head>
        <tr><th>Nomor &amp; Sumber</th><th>Saluran</th><th>Dokter &amp; Ruang</th><th>Pasien</th><th>Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="q in filteredQueues" :key="q.id">
          <td><strong class="mono-num">{{ q.queue_number }}</strong><div class="sub">{{ q.source }}</div></td>
          <td>{{ q.channel?.name || q.unit?.name }}</td>
          <td>{{ q.doctor?.name || '-' }}<div class="sub">{{ q.room?.name || '' }}</div></td>
          <td>{{ q.patient?.name || 'Umum' }}</td>
          <td><span class="pill-badge" :data-tone="q.status === 'waiting' ? 'yellow' : (q.status === 'done' ? 'mint' : 'blue')">{{ q.status }}</span></td>
          <td class="row-actions">
            <button type="button" class="btn-small" @click="setStatus(q, 'called')">Panggil</button>
            <button type="button" class="btn-small" @click="setStatus(q, 'serving')">Layani</button>
            <button type="button" class="btn-small" @click="setStatus(q, 'done')">Selesai</button>
            <button type="button" class="btn-small" @click="printTicket(q)"><Printer :size="12" /> Tiket</button>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable
      v-else
      title="Daftar Reservasi Hari Ini"
      :badge="`${reservations.length} Reservasi`"
      :is-empty="reservations.length === 0"
      empty-text="Belum ada reservasi kunjungan hari ini."
      :shown-count="reservations.length"
      :total-count="reservations.length"
      item-label="reservasi"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
      </template>
      <template #head>
        <tr><th>Kode &amp; Pasien</th><th>Dokter &amp; Ruang</th><th>Slot &amp; Tenggang</th><th>Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="r in reservations" :key="r.id">
          <td><code>{{ r.reservation_code }}</code><div class="sub">{{ r.patient?.mrn }} · {{ r.patient?.name }}</div></td>
          <td>{{ r.doctor?.name }}<div class="sub">{{ r.room?.name || r.unit?.name }}</div></td>
          <td class="mono-num">{{ r.slot_time }}<div class="sub">Deadline: {{ new Date(r.checkin_deadline_at).toLocaleTimeString('id-ID') }}</div></td>
          <td><span class="pill-badge" :data-tone="r.status === 'checked_in' ? 'mint' : (r.status === 'expired' ? 'pink' : 'yellow')">{{ r.status }}</span></td>
          <td><button v-if="r.status === 'booked'" type="button" class="btn-small" @click="checkInRes(r)">Check-in</button></td>
        </tr>
      </template>
    </AppDataTable>

    <AppModal :open="showQueueModal" title="Ambil Nomor Antrean" @close="showQueueModal = false">
      <form id="q-take-form" class="form-stack" @submit.prevent="takeQueue">
        <AppSelect
          v-model="queueForm.queue_channel_id"
          label="Saluran Layanan"
          searchable
          :options="channels.map((c) => ({ value: c.id, label: `[${c.prefix}] ${c.name}`, subtitle: c.category }))"
        />
        <AppSelect
          v-if="selectedChannel?.requires_identity"
          v-model="queueForm.patient_id"
          label="Pasien (RM / NIK / BPJS)"
          searchable
          :options="patients.map((p) => ({ value: p.id, label: `${p.mrn} — ${p.name}`, subtitle: p.nik || p.bpjs_no || 'Pasien terdaftar' }))"
        />
        <AppSelect
          v-if="selectedChannel?.requires_doctor_schedule"
          v-model="queueForm.doctor_schedule_id"
          label="Dokter & Jadwal Praktik Hari Ini"
          searchable
          :options="schedulesToday.map((s) => ({ value: s.id, label: `${s.staff?.name} (${s.start_time}-${s.end_time})`, subtitle: `Sisa kuota antrean: ${s.available_walkin_slots}` }))"
        />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showQueueModal = false">Batal</button>
        <button type="submit" form="q-take-form" class="btn-primary">Buat Nomor Antrean</button>
      </template>
    </AppModal>

    <AppModal :open="showReservationModal" title="Buat Reservasi Kunjungan Dokter" @close="showReservationModal = false">
      <form id="q-res-form" class="form-stack" @submit.prevent="createReservation">
        <AppSelect
          v-model="resForm.patient_id"
          label="Pasien"
          searchable
          :options="patients.map((p) => ({ value: p.id, label: `${p.mrn} — ${p.name}`, subtitle: p.nik || p.bpjs_no }))"
        />
        <AppSelect
          v-model="resForm.doctor_schedule_id"
          label="Jadwal Dokter"
          searchable
          :options="schedulesToday.map((s) => ({ value: s.id, label: s.staff?.name || '-', subtitle: `Sisa kuota reservasi: ${s.available_reservation_slots}` }))"
        />
        <AppTextField v-model="resForm.reservation_date" type="date" label="Tanggal Kunjungan" required />
        <AppTextField v-model="resForm.slot_time" type="time" label="Jam Slot" required />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showReservationModal = false">Batal</button>
        <button type="submit" form="q-res-form" class="btn-primary">Simpan Reservasi</button>
      </template>
    </AppModal>
  </section>
</template>
