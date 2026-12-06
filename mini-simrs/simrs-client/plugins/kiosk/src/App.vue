<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

const channels = ref<any[]>([]);
const schedules = ref<any[]>([]);
const selectedChannel = ref<any>(null);

const identifier = ref('');
const lookupResult = ref<any>(null);
const birthDate = ref('');
const verifiedData = ref<any>(null);
const selectedScheduleId = ref<number | string>('');

const ticketResult = ref<any>(null);
const error = ref('');

const generalChannels = computed(() => channels.value.filter((c) => c.category === 'general'));
const verifiedChannels = computed(() => channels.value.filter((c) => c.category !== 'general'));

async function loadBoard() {
  try {
    const res = await fetch('/api/public/board', { headers: { Accept: 'application/json' } });
    if (res.ok) {
      const data = await res.json();
      channels.value = data.channels || [];
      schedules.value = data.schedules_today || [];
    }
  } catch {
    error.value = 'Server SIMRS lokal tidak terjangkau.';
  }
}

onMounted(loadBoard);

function resetFlow() {
  selectedChannel.value = null;
  identifier.value = '';
  lookupResult.value = null;
  birthDate.value = '';
  verifiedData.value = null;
  selectedScheduleId.value = '';
  ticketResult.value = null;
  error.value = '';
}

async function takeGeneralQueue(channel: any) {
  error.value = '';
  try {
    const res = await fetch('/api/public/kiosk-take', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ queue_channel_id: channel.id }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message || 'Gagal mengambil antrean.');
    ticketResult.value = data;
    await loadBoard();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function lookupPatient() {
  error.value = '';
  try {
    const res = await fetch('/api/public/kiosk-lookup', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ identifier: identifier.value }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message || 'Pasien tidak ditemukan.');
    lookupResult.value = data;
    if (!data.requires_dob_verification) {
      await verifyDob();
    }
  } catch (err: any) {
    error.value = err.message;
  }
}

async function verifyDob() {
  error.value = '';
  try {
    const res = await fetch('/api/public/kiosk-verify', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ patient_id: lookupResult.value.patient_id, birth_date: birthDate.value || null }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message || 'Verifikasi gagal.');
    verifiedData.value = data;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function confirmTicket(payload: Record<string, any>) {
  error.value = '';
  try {
    const res = await fetch('/api/public/kiosk-take', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Gagal mengambil nomor antrean.');
    ticketResult.value = data;
    await loadBoard();
  } catch (err: any) {
    error.value = err.message;
  }
}
</script>

<template>
  <main style="margin:6vh auto;max-width:780px">
    <span>SIMRS · SELF SERVICE KIOSK</span>
    <h1>Ambil Antrean</h1>

    <div v-if="ticketResult" style="padding:20px;background:#fff;border-radius:10px;margin:20px 0">
      <div style="font-size:12px;color:#427078">NOMOR ANTREAN ANDA</div>
      <div style="font-size:52px;font-weight:800;margin:8px 0">{{ ticketResult.queue.queue_number }}</div>
      <div v-if="ticketResult.queue.doctor">{{ ticketResult.queue.doctor.name }} · {{ ticketResult.queue.room?.name || ticketResult.queue.unit?.name }}</div>
      <small v-if="!ticketResult.ticket_printable" style="color:#8f2136;margin-top:8px">
        Cetak struk terkunci: {{ ticketResult.print_lock_reason }}
      </small>
      <small v-else style="margin-top:8px">Tiket siap dicetak.</small>
      <button type="button" @click="resetFlow">Selesai / Kembali</button>
    </div>

    <template v-else>
      <p>Pilih Antrean Umum (pasien baru) atau masukkan NIK / No. RM / No. BPJS untuk Konsultasi, Reservasi, dan Penunjang.</p>

      <div v-if="!selectedChannel && !lookupResult" style="display:grid;gap:12px;margin-top:20px">
        <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
          <button v-for="c in generalChannels" :key="c.id" type="button" style="margin:0;cursor:pointer" @click="takeGeneralQueue(c)">
            [{{ c.prefix }}] {{ c.name }}
          </button>
        </div>
        <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
          <button v-for="c in verifiedChannels" :key="c.id" type="button" style="margin:0;background:#1f5e66;cursor:pointer" @click="selectedChannel = c">
            [{{ c.prefix }}] {{ c.name }}
          </button>
        </div>
      </div>

      <div v-else-if="selectedChannel && !lookupResult" style="margin-top:20px;background:#fff;padding:20px;border-radius:10px">
        <strong>{{ selectedChannel.name }}</strong>
        <p style="font-size:13px">Masukkan Nomor KTP (NIK), No. Rekam Medis (RM), atau No. BPJS:</p>
        <input v-model.trim="identifier" placeholder="Contoh: RM-000001 / NIK / BPJS" style="padding:10px;width:100%;max-width:340px" />
        <div style="display:flex;gap:8px;justify-content:center;margin-top:12px">
          <button type="button" style="margin:0" @click="lookupPatient">Cari Pasien</button>
          <button type="button" style="margin:0;background:#6b8085" @click="resetFlow">Batal</button>
        </div>
      </div>

      <div v-else-if="lookupResult && !verifiedData" style="margin-top:20px;background:#fff;padding:20px;border-radius:10px">
        <strong>Pasien ditemukan: {{ lookupResult.masked_name }} ({{ lookupResult.mrn }})</strong>
        <p style="font-size:13px">Konfirmasi Tanggal Lahir untuk melanjutkan:</p>
        <input v-model="birthDate" type="date" style="padding:10px" />
        <div style="display:flex;gap:8px;justify-content:center;margin-top:12px">
          <button type="button" style="margin:0" @click="verifyDob">Verifikasi</button>
          <button type="button" style="margin:0;background:#6b8085" @click="resetFlow">Batal</button>
        </div>
      </div>

      <div v-else-if="verifiedData" style="margin-top:20px;background:#fff;padding:20px;border-radius:10px;text-align:left">
        <strong>Selamat datang, {{ verifiedData.patient.name }} ({{ verifiedData.patient.mrn }})</strong>

        <div v-if="verifiedData.today_reservations?.length" style="margin:12px 0;padding:12px;background:#eef8f4;border-radius:8px">
          <strong>Reservasi Aktif Hari Ini (Check-in):</strong>
          <div v-for="r in verifiedData.today_reservations" :key="r.id" style="margin-top:8px">
            {{ r.reservation_code }} — {{ r.doctor?.name }} ({{ r.slot_time }})
            <button type="button" style="margin:6px 0 0;padding:8px 14px" @click="confirmTicket({ reservation_id: r.id, patient_id: verifiedData.patient.id })">
              Check-in Reservasi
            </button>
          </div>
        </div>

        <template v-if="selectedChannel.requires_doctor_schedule">
          <p style="font-size:13px">Pilih Dokter & Jam Praktik (Sisa Kuota Kiosk):</p>
          <select v-model="selectedScheduleId" style="padding:10px;width:100%">
            <option v-for="s in schedules" :key="s.id" :value="s.id" :disabled="s.available_walkin_slots <= 0 || s.doctor_unavailable">
              {{ s.staff?.name }} · {{ s.room?.name || s.unit?.name }} ({{ s.start_time }}-{{ s.end_time }}) — Sisa: {{ s.available_walkin_slots }}
            </option>
          </select>
          <button type="button" :disabled="!selectedScheduleId" @click="confirmTicket({ queue_channel_id: selectedChannel.id, patient_id: verifiedData.patient.id, doctor_schedule_id: Number(selectedScheduleId) })">
            Ambil Antrean Konsultasi
          </button>
        </template>

        <template v-else>
          <button type="button" @click="confirmTicket({ queue_channel_id: selectedChannel.id, patient_id: verifiedData.patient.id })">
            Ambil Antrean {{ selectedChannel.name }}
          </button>
        </template>

        <button type="button" style="background:#6b8085;margin-top:8px" @click="resetFlow">Batal</button>
      </div>
    </template>

    <small v-if="error" style="color:#8f2136;margin-top:12px">{{ error }}</small>
  </main>
</template>
