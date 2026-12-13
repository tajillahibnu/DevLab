<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

const schoolName = ref('Sekolah');
const channels = ref<any[]>([]);
const selectedChannel = ref<any>(null);

const identifier = ref('');
const lookupResult = ref<any>(null);
const birthDate = ref('');
const verifiedData = ref<any>(null);
const ticketResult = ref<any>(null);
const error = ref('');

const generalChannels = computed(() => channels.value.filter((c) => !c.requires_student_verification));
const verifiedChannels = computed(() => channels.value.filter((c) => c.requires_student_verification));

async function loadBoard() {
  try {
    const res = await fetch('/api/public/board', { headers: { Accept: 'application/json' } });
    if (res.ok) {
      const data = await res.json();
      schoolName.value = data.school?.name || 'Sekolah';
      channels.value = data.channels || [];
    }
  } catch {
    error.value = 'Server Sekolah lokal tidak terjangkau.';
  }
}

onMounted(loadBoard);

function resetFlow() {
  selectedChannel.value = null;
  identifier.value = '';
  lookupResult.value = null;
  birthDate.value = '';
  verifiedData.value = null;
  ticketResult.value = null;
  error.value = '';
}

async function takeGeneralQueue(channel: any) {
  error.value = '';
  try {
    const res = await fetch('/api/public/kiosk-take', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ queue_channel_id: channel.id, service_purpose: channel.name }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message || 'Gagal mengambil antrean.');
    ticketResult.value = data.queue;
    await loadBoard();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function lookupStudent() {
  error.value = '';
  try {
    const res = await fetch('/api/public/kiosk-lookup', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ identifier: identifier.value }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message || 'Siswa tidak ditemukan.');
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
      body: JSON.stringify({ student_id: lookupResult.value.student_id, birth_date: birthDate.value || null }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message || 'Verifikasi gagal.');
    verifiedData.value = data;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function takeVerifiedQueue() {
  error.value = '';
  try {
    const res = await fetch('/api/public/kiosk-take', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        queue_channel_id: selectedChannel.value.id,
        student_id: verifiedData.value.student.id,
        visitor_name: verifiedData.value.student.name,
        service_purpose: selectedChannel.value.name,
      }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.message || 'Gagal menerbitkan tiket.');
    ticketResult.value = data.queue;
    await loadBoard();
  } catch (err: any) {
    error.value = err.message;
  }
}
</script>

<template>
  <main>
    <span class="kicker">{{ schoolName }} · ANJUNGAN MANDIRI</span>
    <h1>Layanan Mandiri TU &amp; PPDB</h1>

    <div v-if="ticketResult" class="kiosk-card">
      <div style="font:12px 'IBM Plex Mono',monospace;color:#4e6b80">NOMOR ANTREAN ANDA</div>
      <h2 style="font-size:48px;margin:8px 0">{{ ticketResult.queue_number }}</h2>
      <p>{{ ticketResult.visitor_name }} · {{ ticketResult.service_purpose }}</p>
      <button type="button" @click="resetFlow">Ambil Nomor Lain</button>
    </div>

    <template v-else-if="!selectedChannel">
      <section class="kiosk-grid">
        <button v-for="ch in generalChannels" :key="ch.id" type="button" class="kiosk-tile" @click="takeGeneralQueue(ch)">
          <strong>{{ ch.prefix }} · {{ ch.name }}</strong>
          <small>Langsung ambil nomor tanpa verifikasi NISN</small>
        </button>
        <button v-for="ch in verifiedChannels" :key="ch.id" type="button" class="kiosk-tile" @click="selectedChannel = ch">
          <strong>{{ ch.prefix }} · {{ ch.name }}</strong>
          <small>Verifikasi NISN / NIS Siswa</small>
        </button>
      </section>
    </template>

    <div v-else class="kiosk-card">
      <h3>{{ selectedChannel.name }}</h3>
      <div v-if="!lookupResult" style="display:grid;gap:10px">
        <input v-model.trim="identifier" placeholder="Masukkan NISN atau NIS siswa..." />
        <button type="button" @click="lookupStudent">Cari Data Siswa</button>
      </div>
      <div v-else-if="!verifiedData" style="display:grid;gap:10px">
        <p>Siswa ditemukan: <strong>{{ lookupResult.name }}</strong></p>
        <input v-model="birthDate" type="date" />
        <button type="button" @click="verifyDob">Verifikasi Tanggal Lahir</button>
      </div>
      <div v-else style="display:grid;gap:10px">
        <p>Terverifikasi: <strong>{{ verifiedData.student.name }}</strong> ({{ verifiedData.student.classroom || `Tingkat ${verifiedData.student.grade_level}` }})</p>
        <button type="button" @click="takeVerifiedQueue">Cetak Nomor Antrean</button>
      </div>
      <button type="button" style="margin-top:10px" @click="resetFlow">Kembali</button>
    </div>

    <p v-if="error" style="color:#be2b55">{{ error }}</p>
  </main>
</template>
