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
    if (!data.requires_dob_verification) await verifyDob();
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
  <main>
    <span class="kicker">SIMRS · SELF SERVICE KIOSK</span>
    <h1>Ambil Nomor Antrean</h1>

    <div v-if="ticketResult" class="kiosk-card">
      <div style="font:12px 'IBM Plex Mono',monospace;color:#4e6b80">NOMOR ANTREAN ANDA</div>
      <div style="font-size:60px;font-weight:800;margin:8px 0;color:#18384f">{{ ticketResult.queue.queue_number }}</div>
      <div v-if="ticketResult.queue.doctor" style="margin-bottom:10px">{{ ticketResult.queue.doctor.name }} · {{ ticketResult.queue.room?.name || ticketResult.queue.unit?.name }}</div>
      <small v-if="!ticketResult.ticket_printable" class="err" style="margin-bottom:12px">
        Cetak struk terkunci: {{ ticketResult.print_lock_reason }}
      </small>
      <small v-else style="display:block;margin-bottom:14px;color:#14533c;font-weight:600">Tiket siap dicetak.</small>
      <button type="button" class="primary-action" @click="resetFlow">Selesai / Kembali</button>
    </div>

    <template v-else>
      <p>Pilih Antrean Umum untuk pasien baru, atau verifikasi NIK / No. RM / No. BPJS untuk Konsultasi, Reservasi, dan Penunjang.</p>

      <div v-if="!selectedChannel && !lookupResult" class="kiosk-card">
        <div class="kiosk-grid">
          <button v-for="c in generalChannels" :key="c.id" type="button" class="kiosk-btn general" @click="takeGeneralQueue(c)">
            [{{ c.prefix }}] {{ c.name }}
          </button>
          <button
            v-for="c in verifiedChannels"
            :key="c.id"
            type="button"
            class="kiosk-btn"
            :class="c.category === 'consultation' ? 'consult' : 'supporting'"
            @click="selectedChannel = c"
          >
            [{{ c.prefix }}] {{ c.name }}
          </button>
        </div>
      </div>

      <div v-else-if="selectedChannel && !lookupResult" class="kiosk-card">
        <strong>{{ selectedChannel.name }}</strong>
        <p style="font-size:13px">Verifikasi identitas pasien menggunakan NIK, No. RM, atau No. BPJS:</p>
        <div class="his-kiosk-field" :class="{ floated: Boolean(identifier) }">
          <label>Nomor KTP (NIK) / No. RM / BPJS</label>
          <input v-model.trim="identifier" class="his-kiosk-input" placeholder="RM-000001 / NIK / BPJS" />
        </div>
        <div style="display:flex;gap:10px;justify-content:center;margin-top:18px">
          <button type="button" class="primary-action" @click="lookupPatient">Cari Pasien</button>
          <button type="button" class="ghost-action" @click="resetFlow">Batal</button>
        </div>
      </div>

      <div v-else-if="lookupResult && !verifiedData" class="kiosk-card">
        <strong>Pasien ditemukan: {{ lookupResult.masked_name }} ({{ lookupResult.mrn }})</strong>
        <p style="font-size:13px">Konfirmasi Tanggal Lahir untuk melanjutkan:</p>
        <div class="his-kiosk-field floated" style="max-width:260px">
          <label>Tanggal Lahir Pasien</label>
          <input v-model="birthDate" type="date" class="his-kiosk-input" />
        </div>
        <div style="display:flex;gap:10px;justify-content:center;margin-top:18px">
          <button type="button" class="primary-action" @click="verifyDob">Verifikasi</button>
          <button type="button" class="ghost-action" @click="resetFlow">Batal</button>
        </div>
      </div>

      <div v-else-if="verifiedData" class="kiosk-card" style="text-align:left">
        <strong>Selamat datang, {{ verifiedData.patient.name }} ({{ verifiedData.patient.mrn }})</strong>

        <div v-if="verifiedData.today_reservations?.length" style="margin:14px 0;padding:14px;background:#dcf8ee;border-radius:12px">
          <strong>Reservasi Aktif Hari Ini:</strong>
          <div v-for="r in verifiedData.today_reservations" :key="r.id" style="margin-top:8px;display:flex;justify-content:space-between;align-items:center;gap:10px">
            <span>{{ r.reservation_code }} — {{ r.doctor?.name }} ({{ r.slot_time }})</span>
            <button type="button" class="primary-action" @click="confirmTicket({ reservation_id: r.id, patient_id: verifiedData.patient.id })">
              Check-in
            </button>
          </div>
        </div>

        <template v-if="selectedChannel.requires_doctor_schedule">
          <div class="his-kiosk-field floated" style="width:100%;max-width:100%;margin-bottom:16px">
            <label>Pilih Dokter &amp; Jam Praktik (Sisa Kuota Kiosk)</label>
            <select v-model="selectedScheduleId" class="his-kiosk-input">
              <option value="" disabled>-- Pilih Dokter Praktik --</option>
              <option v-for="s in schedules" :key="s.id" :value="s.id" :disabled="s.available_walkin_slots <= 0 || s.doctor_unavailable">
                {{ s.staff?.name }} · {{ s.room?.name || s.unit?.name }} ({{ s.start_time }}-{{ s.end_time }}) — Sisa: {{ s.available_walkin_slots }}
              </option>
            </select>
          </div>
          <div style="display:flex;gap:10px">
            <button type="button" class="primary-action" :disabled="!selectedScheduleId" @click="confirmTicket({ queue_channel_id: selectedChannel.id, patient_id: verifiedData.patient.id, doctor_schedule_id: Number(selectedScheduleId) })">
              Ambil Antrean Konsultasi
            </button>
            <button type="button" class="ghost-action" @click="resetFlow">Batal</button>
          </div>
        </template>

        <div v-else style="display:flex;gap:10px;margin-top:14px">
          <button type="button" class="primary-action" @click="confirmTicket({ queue_channel_id: selectedChannel.id, patient_id: verifiedData.patient.id })">
            Ambil Antrean {{ selectedChannel.name }}
          </button>
          <button type="button" class="ghost-action" @click="resetFlow">Batal</button>
        </div>
      </div>
    </template>

    <small v-if="error" class="err">{{ error }}</small>
  </main>
</template>
