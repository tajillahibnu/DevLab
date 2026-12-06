<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { apiFetch, executePrint } from '../lib/api';

const queues = ref<any[]>([]);
const channels = ref<any[]>([]);
const patients = ref<any[]>([]);
const schedulesToday = ref<any[]>([]);
const reservations = ref<any[]>([]);
const error = ref('');
const notice = ref('');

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
  notice.value = '';
  try {
    const res = await apiFetch<{ queue: any }>('/api/queues', {
      method: 'POST',
      body: JSON.stringify({
        queue_channel_id: Number(queueForm.queue_channel_id),
        patient_id: selectedChannel.value?.requires_identity && queueForm.patient_id ? Number(queueForm.patient_id) : null,
        doctor_schedule_id: selectedChannel.value?.requires_doctor_schedule && queueForm.doctor_schedule_id ? Number(queueForm.doctor_schedule_id) : null,
      }),
    });
    notice.value = `Nomor antrean ${res.queue.queue_number} dibuat.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createReservation() {
  error.value = '';
  notice.value = '';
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
    notice.value = `Reservasi ${res.reservation.reservation_code} dibuat (batas check-in: ${new Date(res.reservation.checkin_deadline_at).toLocaleTimeString('id-ID')}).`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function checkInRes(r: any) {
  error.value = '';
  try {
    const res = await apiFetch<{ reservation: any }>(`/api/reservations/${r.id}/check-in`, { method: 'POST' });
    notice.value = `Check-in reservasi ${r.reservation_code} berhasil → Antrean ${res.reservation.queue?.queue_number}`;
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
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="two-col">
      <form class="card form-stack" @submit.prevent="takeQueue">
        <h3>Ambil Nomor Antrean (Loket / Multi-Saluran)</h3>
        <label>Saluran Layanan
          <select v-model="queueForm.queue_channel_id" required>
            <option v-for="c in channels" :key="c.id" :value="c.id">[{{ c.prefix }}] {{ c.name }} ({{ c.category }})</option>
          </select>
        </label>
        <label v-if="selectedChannel?.requires_identity">Pasien (RM / NIK / BPJS)
          <select v-model="queueForm.patient_id" required>
            <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.mrn }} — {{ p.name }}</option>
          </select>
        </label>
        <label v-if="selectedChannel?.requires_doctor_schedule">Dokter & Jadwal Praktik Hari Ini
          <select v-model="queueForm.doctor_schedule_id" required>
            <option v-for="s in schedulesToday" :key="s.id" :value="s.id">
              {{ s.staff?.name }} · {{ s.unit?.name }} ({{ s.start_time }}-{{ s.end_time }}) · Sisa Kiosk: {{ s.available_walkin_slots }}
            </option>
          </select>
        </label>
        <button type="submit" class="btn-primary">Ambil Nomor Antrean</button>
      </form>

      <form class="card form-stack" @submit.prevent="createReservation">
        <h3>Buat Reservasi Kunjungan Dokter</h3>
        <div class="form-grid">
          <label>Pasien
            <select v-model="resForm.patient_id" required>
              <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.mrn }} — {{ p.name }}</option>
            </select>
          </label>
          <label>Jadwal Dokter
            <select v-model="resForm.doctor_schedule_id" required>
              <option v-for="s in schedulesToday" :key="s.id" :value="s.id">
                {{ s.staff?.name }} ({{ s.start_time }}-{{ s.end_time }}) · Sisa Res: {{ s.available_reservation_slots }}
              </option>
            </select>
          </label>
          <label>Tanggal<input v-model="resForm.reservation_date" type="date" required /></label>
          <label>Jam Slot Estimasi<input v-model="resForm.slot_time" type="time" required /></label>
        </div>
        <button type="submit" class="btn-primary">Simpan Reservasi</button>
      </form>
    </div>

    <div class="card">
      <h3>Daftar Reservasi Hari Ini & Masa Tenggang ({{ reservations.length }})</h3>
      <table class="tbl">
        <thead><tr><th>Kode & Pasien</th><th>Dokter & Ruang</th><th>Slot & Batas Check-in</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="r in reservations" :key="r.id">
            <td><code>{{ r.reservation_code }}</code><div class="sub">{{ r.patient?.mrn }} · {{ r.patient?.name }}</div></td>
            <td>{{ r.doctor?.name }}<div class="sub">{{ r.room?.name || r.unit?.name }}</div></td>
            <td>{{ r.slot_time }}<div class="sub">Deadline: {{ new Date(r.checkin_deadline_at).toLocaleTimeString('id-ID') }}</div></td>
            <td><code>{{ r.status }}</code><div class="sub" v-if="r.queue">Antrean: {{ r.queue.queue_number }}</div></td>
            <td><button v-if="r.status === 'booked'" type="button" class="btn-small" @click="checkInRes(r)">Check-in</button></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h3>Daftar Antrean Hari Ini ({{ queues.length }})</h3>
      <table class="tbl">
        <thead><tr><th>Nomor & Sumber</th><th>Saluran / Unit</th><th>Dokter & Ruang</th><th>Pasien</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="q in queues" :key="q.id">
            <td><strong>{{ q.queue_number }}</strong><div class="sub">{{ q.source }}</div></td>
            <td>{{ q.channel?.name || q.unit?.name }}</td>
            <td>{{ q.doctor?.name || '-' }}<div class="sub">{{ q.room?.name || '' }}</div></td>
            <td>{{ q.patient?.name || 'Umum' }}</td>
            <td><code>{{ q.status }}</code></td>
            <td class="row-actions">
              <button type="button" class="btn-small" @click="setStatus(q, 'called')">Panggil</button>
              <button type="button" class="btn-small" @click="setStatus(q, 'serving')">Layani</button>
              <button type="button" class="btn-small" @click="setStatus(q, 'done')">Selesai</button>
              <button type="button" class="btn-small" @click="printTicket(q)">Cetak Tiket</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
