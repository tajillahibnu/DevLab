<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { apiFetch, hasPermission } from '../lib/api';

type TabKey = 'facility' | 'staff' | 'schedules' | 'attendance';
const activeTab = ref<TabKey>('staff');

const units = ref<any[]>([]);
const rooms = ref<any[]>([]);
const queueChannels = ref<any[]>([]);
const staff = ref<any[]>([]);
const shifts = ref<any[]>([]);
const schedules = ref<any[]>([]);
const attendances = ref<any[]>([]);
const users = ref<any[]>([]);
const roles = ref<Record<string, any>>({});
const practicingToday = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const dayNames: Record<number, string> = {
  1: 'Senin',
  2: 'Selasa',
  3: 'Rabu',
  4: 'Kamis',
  5: 'Jumat',
  6: 'Sabtu',
  7: 'Minggu',
};

const facilityForm = reactive({
  facility_name: '',
  facility_address: '',
  facility_phone: '',
  facility_timezone: 'WIB',
  receipt_footer: '',
  require_initial_assessment_before_soap: false,
});

const unitForm = reactive({ code: '', name: '', unit_type: 'poli', queue_prefix: 'C', floor_label: 'Lantai 1' });
const roomForm = reactive({ code: '', name: '', floor_label: 'Lantai 1', room_type: 'consultation' });
const channelForm = reactive({
  code: '',
  name: '',
  category: 'general',
  prefix: 'G',
  unit_id: '' as string | number,
  requires_identity: false,
  requires_doctor_schedule: false,
});

const staffForm = reactive({
  employee_code: '',
  nik: '',
  name: '',
  profession: 'dokter',
  specialization: '',
  unit_id: '' as string | number,
  str_number: '',
  str_expires_at: '',
  sip_number: '',
  sip_expires_at: '',
  phone: '',
  email: '',
  employment_type: 'tetap',
  create_login: false,
  login_password: '',
  login_role: 'dokter',
});

const shiftForm = reactive({ code: '', name: '', start_time: '08:00', end_time: '15:00' });
const scheduleForm = reactive({
  staff_id: '' as string | number,
  unit_id: '' as string | number,
  room_id: '' as string | number,
  shift_id: '' as string | number,
  day_of_week: 1,
  start_time: '08:00',
  end_time: '12:00',
  reservation_quota: 10,
  walkin_quota: 20,
  reservation_grace_minutes: 30,
});

const attendanceForm = reactive({
  staff_id: '' as string | number,
  shift_id: '' as string | number,
  status: 'present',
  note: '',
});

const doctors = computed(() => staff.value.filter((s) => s.profession === 'dokter' && s.is_active));
const poliUnits = computed(() => units.value.filter((u) => (u.unit_type === 'poli' || u.unit_type === 'igd') && u.is_active));

async function loadAll() {
  error.value = '';
  try {
    const [hrisRes, pracRes] = await Promise.all([
      apiFetch('/api/hris'),
      apiFetch<{ practicing_doctors: any[] }>('/api/hris/practicing-doctors'),
    ]);
    units.value = hrisRes.units;
    rooms.value = hrisRes.rooms || [];
    queueChannels.value = hrisRes.queue_channels || [];
    staff.value = hrisRes.staff;
    shifts.value = hrisRes.shifts;
    schedules.value = hrisRes.schedules;
    attendances.value = hrisRes.attendances;
    users.value = hrisRes.users;
    roles.value = hrisRes.roles;
    practicingToday.value = pracRes.practicing_doctors;

    if (hrisRes.facility) {
      facilityForm.facility_name = hrisRes.facility.facility_name || '';
      facilityForm.facility_address = hrisRes.facility.facility_address || '';
      facilityForm.facility_phone = hrisRes.facility.facility_phone || '';
      facilityForm.facility_timezone = hrisRes.facility.facility_timezone || 'WIB';
      facilityForm.receipt_footer = hrisRes.facility.receipt_footer || '';
      facilityForm.require_initial_assessment_before_soap = Boolean(hrisRes.facility.require_initial_assessment_before_soap);
    }

    if (!staffForm.unit_id && units.value.length) staffForm.unit_id = units.value[0].id;
    if (!channelForm.unit_id && units.value.length) channelForm.unit_id = units.value[0].id;
    if (!scheduleForm.staff_id && doctors.value.length) scheduleForm.staff_id = doctors.value[0].id;
    if (!scheduleForm.unit_id && poliUnits.value.length) scheduleForm.unit_id = poliUnits.value[0].id;
    if (!scheduleForm.room_id && rooms.value.length) scheduleForm.room_id = rooms.value[0].id;
    if (!scheduleForm.shift_id && shifts.value.length) scheduleForm.shift_id = shifts.value[0].id;
    if (!attendanceForm.staff_id && staff.value.length) attendanceForm.staff_id = staff.value[0].id;
    if (!attendanceForm.shift_id && shifts.value.length) attendanceForm.shift_id = shifts.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function saveFacility() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/hris/facility', { method: 'PATCH', body: JSON.stringify(facilityForm) });
    notice.value = 'Identitas & kebijakan faskes berhasil disimpan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addUnit() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/hris/units', { method: 'POST', body: JSON.stringify(unitForm) });
    unitForm.code = '';
    unitForm.name = '';
    notice.value = 'Unit layanan ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addRoom() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/hris/rooms', { method: 'POST', body: JSON.stringify(roomForm) });
    roomForm.code = '';
    roomForm.name = '';
    notice.value = 'Ruangan praktik ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addChannel() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/hris/queue-channels', {
      method: 'POST',
      body: JSON.stringify({
        ...channelForm,
        unit_id: channelForm.unit_id ? Number(channelForm.unit_id) : null,
      }),
    });
    channelForm.code = '';
    channelForm.name = '';
    notice.value = 'Saluran antrean baru ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function toggleUnitActive(unit: any) {
  error.value = '';
  try {
    await apiFetch(`/api/hris/units/${unit.id}`, { method: 'PATCH', body: JSON.stringify({ is_active: !unit.is_active }) });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addStaff() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/hris/staff', {
      method: 'POST',
      body: JSON.stringify({
        ...staffForm,
        unit_id: staffForm.unit_id ? Number(staffForm.unit_id) : null,
        str_expires_at: staffForm.str_expires_at || null,
        sip_expires_at: staffForm.sip_expires_at || null,
      }),
    });
    staffForm.employee_code = '';
    staffForm.nik = '';
    staffForm.name = '';
    staffForm.str_number = '';
    staffForm.str_expires_at = '';
    staffForm.sip_number = '';
    staffForm.sip_expires_at = '';
    staffForm.phone = '';
    staffForm.email = '';
    staffForm.login_password = '';
    staffForm.create_login = false;
    notice.value = 'Data pegawai & kredensial nakes berhasil disimpan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addShift() {
  error.value = '';
  try {
    await apiFetch('/api/hris/shifts', { method: 'POST', body: JSON.stringify(shiftForm) });
    shiftForm.code = '';
    shiftForm.name = '';
    notice.value = 'Master shift ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addSchedule() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/hris/schedules', {
      method: 'POST',
      body: JSON.stringify({
        ...scheduleForm,
        staff_id: Number(scheduleForm.staff_id),
        unit_id: Number(scheduleForm.unit_id),
        room_id: scheduleForm.room_id ? Number(scheduleForm.room_id) : null,
        shift_id: scheduleForm.shift_id ? Number(scheduleForm.shift_id) : null,
        day_of_week: Number(scheduleForm.day_of_week),
        reservation_quota: Number(scheduleForm.reservation_quota),
        walkin_quota: Number(scheduleForm.walkin_quota),
        reservation_grace_minutes: Number(scheduleForm.reservation_grace_minutes),
      }),
    });
    notice.value = 'Jadwal praktik dokter & kuota ruangan berhasil ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function removeSchedule(sched: any) {
  error.value = '';
  try {
    await apiFetch(`/api/hris/schedules/${sched.id}`, { method: 'DELETE' });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function checkInStaff() {
  error.value = '';
  try {
    await apiFetch('/api/hris/attendances/check-in', {
      method: 'POST',
      body: JSON.stringify({
        staff_id: Number(attendanceForm.staff_id),
        shift_id: attendanceForm.shift_id ? Number(attendanceForm.shift_id) : null,
        status: attendanceForm.status,
        note: attendanceForm.note || null,
      }),
    });
    attendanceForm.note = '';
    notice.value = 'Presensi pegawai dicatat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function checkOutStaff(att: any) {
  error.value = '';
  try {
    await apiFetch(`/api/hris/attendances/${att.id}/check-out`, { method: 'POST' });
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

    <div class="tab-bar">
      <button type="button" :class="{ active: activeTab === 'staff' }" @click="activeTab = 'staff'">Pegawai, Nakes & Akun</button>
      <button type="button" :class="{ active: activeTab === 'schedules' }" @click="activeTab = 'schedules'">Ruangan, Shift & Jadwal Dokter</button>
      <button type="button" :class="{ active: activeTab === 'facility' }" @click="activeTab = 'facility'">Faskes, Unit & Saluran Antrian</button>
      <button type="button" :class="{ active: activeTab === 'attendance' }" @click="activeTab = 'attendance'">Absensi Harian</button>
    </div>

    <!-- TAB 1: PEGAWAI & NAKES -->
    <template v-if="activeTab === 'staff'">
      <form v-if="hasPermission('hris.manage')" class="card form-stack" @submit.prevent="addStaff">
        <h3>Registrasi Pegawai, Dokter & Kredensial (STR / SIP)</h3>
        <div class="form-grid">
          <label>Kode / NIP<input v-model.trim="staffForm.employee_code" required placeholder="DR-003" /></label>
          <label>NIK<input v-model.trim="staffForm.nik" placeholder="16 digit NIK" /></label>
          <label>Nama Lengkap<input v-model.trim="staffForm.name" required /></label>
          <label>Profesi
            <select v-model="staffForm.profession">
              <option value="dokter">Dokter</option>
              <option value="perawat">Perawat</option>
              <option value="apoteker">Apoteker</option>
              <option value="kasir">Kasir</option>
              <option value="gudang">Gudang</option>
              <option value="admin">Admin</option>
            </select>
          </label>
          <label>Spesialisasi<input v-model.trim="staffForm.specialization" placeholder="Umum / Anak / Gigi" /></label>
          <label>Unit Penempatan
            <select v-model="staffForm.unit_id">
              <option v-for="u in units" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </label>
          <label>No. STR<input v-model.trim="staffForm.str_number" placeholder="STR-..." /></label>
          <label>Berlaku STR s/d<input v-model="staffForm.str_expires_at" type="date" /></label>
          <label>No. SIP<input v-model.trim="staffForm.sip_number" placeholder="SIP-..." /></label>
          <label>Berlaku SIP s/d<input v-model="staffForm.sip_expires_at" type="date" /></label>
          <label>Status Kepegawaian
            <select v-model="staffForm.employment_type">
              <option value="tetap">Tetap</option>
              <option value="kontrak">Kontrak</option>
              <option value="mitra">Dokter Mitra</option>
              <option value="paruh_waktu">Paruh Waktu</option>
            </select>
          </label>
          <label>Email<input v-model.trim="staffForm.email" type="email" placeholder="staf@rs.id" /></label>
        </div>

        <label class="inline-check">
          <input v-model="staffForm.create_login" type="checkbox" /> Buat & ikat akun login SIMRS sekaligus
        </label>

        <div v-if="staffForm.create_login" class="form-grid">
          <label>Password Akun (min 8)<input v-model="staffForm.login_password" type="password" minlength="8" required /></label>
          <label>Peran RBAC
            <select v-model="staffForm.login_role">
              <option v-for="(info, key) in roles" :key="key" :value="key">{{ info.label }}</option>
            </select>
          </label>
        </div>

        <button class="btn-primary" type="submit">Simpan Pegawai</button>
      </form>

      <div class="card">
        <h3>Daftar Pegawai & Kredensial Klinis ({{ staff.length }})</h3>
        <table class="tbl">
          <thead><tr><th>NIP & Nama</th><th>Profesi & Unit</th><th>STR / SIP</th><th>Akun Login</th><th>Kepegawaian</th></tr></thead>
          <tbody>
            <tr v-for="s in staff" :key="s.id">
              <td><code>{{ s.employee_code }}</code> · <strong>{{ s.name }}</strong><div class="sub">{{ s.email || s.phone || '-' }}</div></td>
              <td>{{ s.profession }} {{ s.specialization ? `(${s.specialization})` : '' }}<div class="sub">{{ s.unit?.name || '-' }}</div></td>
              <td>
                <div class="cred-row"><span>STR: {{ s.str_number || '-' }}</span><span v-if="s.str_status !== 'none'" class="cred-pill" :data-state="s.str_status">{{ s.str_status }}</span></div>
                <div class="cred-row"><span>SIP: {{ s.sip_number || '-' }}</span><span v-if="s.sip_status !== 'none'" class="cred-pill" :data-state="s.sip_status">{{ s.sip_status }}</span></div>
              </td>
              <td>{{ s.user ? `${s.user.email} (${s.user.role})` : 'Belum terikat' }}</td>
              <td>{{ s.employment_type }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- TAB 2: RUANGAN, SHIFT & JADWAL PRAKTIK DOKTER -->
    <template v-else-if="activeTab === 'schedules'">
      <div class="two-col" v-if="hasPermission('hris.manage')">
        <form class="card form-stack" @submit.prevent="addRoom">
          <h3>Tambah Ruangan Praktik (Multi-Dokter Bergantian)</h3>
          <div class="form-grid">
            <label>Kode Ruang<input v-model.trim="roomForm.code" required placeholder="R-POLI-03" /></label>
            <label>Nama Ruangan<input v-model.trim="roomForm.name" required placeholder="Ruang Praktik 03" /></label>
            <label>Lantai / Lokasi<input v-model.trim="roomForm.floor_label" required /></label>
            <label>Tipe Ruangan
              <select v-model="roomForm.room_type">
                <option value="consultation">Ruang Konsultasi</option>
                <option value="triage">Ruang Triase / Asesmen</option>
                <option value="action">Ruang Tindakan</option>
                <option value="supporting">Ruang Penunjang</option>
              </select>
            </label>
          </div>
          <button class="btn-primary" type="submit">Simpan Ruangan</button>
        </form>

        <form class="card form-stack" @submit.prevent="addShift">
          <h3>Tambah Master Shift</h3>
          <div class="form-grid">
            <label>Kode Shift<input v-model.trim="shiftForm.code" required placeholder="SORE" /></label>
            <label>Nama Shift<input v-model.trim="shiftForm.name" required placeholder="Shift Sore" /></label>
            <label>Jam Mulai<input v-model="shiftForm.start_time" type="time" required /></label>
            <label>Jam Selesai<input v-model="shiftForm.end_time" type="time" required /></label>
          </div>
          <button class="btn-primary" type="submit">Simpan Shift</button>
        </form>
      </div>

      <form v-if="hasPermission('hris.manage')" class="card form-stack" @submit.prevent="addSchedule">
        <h3>Atur Jadwal Praktik Dokter, Ruangan & Kuota Reservasi / Kiosk</h3>
        <div class="form-grid">
          <label>Dokter
            <select v-model="scheduleForm.staff_id" required>
              <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }} ({{ d.specialization || 'Umum' }})</option>
            </select>
          </label>
          <label>Poli / Unit
            <select v-model="scheduleForm.unit_id" required>
              <option v-for="u in poliUnits" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </label>
          <label>Ruangan Praktik (Anti-Bentrok Jam)
            <select v-model="scheduleForm.room_id" required>
              <option v-for="r in rooms" :key="r.id" :value="r.id">{{ r.name }} ({{ r.floor_label }})</option>
            </select>
          </label>
          <label>Hari
            <select v-model="scheduleForm.day_of_week">
              <option v-for="(label, num) in dayNames" :key="num" :value="Number(num)">{{ label }}</option>
            </select>
          </label>
          <label>Jam Mulai<input v-model="scheduleForm.start_time" type="time" required /></label>
          <label>Jam Selesai<input v-model="scheduleForm.end_time" type="time" required /></label>
          <label>Kuota Reservasi<input v-model.number="scheduleForm.reservation_quota" type="number" min="0" required /></label>
          <label>Kuota Antrian Kiosk<input v-model.number="scheduleForm.walkin_quota" type="number" min="0" required /></label>
          <label>Masa Tenggang Reservasi (Menit)<input v-model.number="scheduleForm.reservation_grace_minutes" type="number" min="5" required /></label>
        </div>
        <button class="btn-primary" type="submit">Tambah Jadwal Praktik</button>
      </form>

      <div class="card">
        <h3>Dokter Praktik Hari Ini & Kuota Live ({{ practicingToday.length }})</h3>
        <table class="tbl">
          <thead><tr><th>Dokter & Poli</th><th>Ruangan & Jam</th><th>Kuota Reservasi</th><th>Kuota Kiosk (Tersisa)</th><th>Dialihkan dari Expired</th></tr></thead>
          <tbody>
            <tr v-for="p in practicingToday" :key="p.id">
              <td><strong>{{ p.staff?.name }}</strong><div class="sub">{{ p.unit?.name }} · SIP: {{ p.staff?.sip_status }}</div></td>
              <td>{{ p.room?.name || '-' }}<div class="sub">{{ p.start_time }} - {{ p.end_time }}</div></td>
              <td>{{ p.available_reservation_slots }} / {{ p.reservation_quota }}</td>
              <td><strong>{{ p.available_walkin_slots }}</strong> / {{ p.walkin_quota }}</td>
              <td>{{ p.expired_released_slots }} slot</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="card">
        <h3>Semua Jadwal Praktik & Pembagian Ruangan ({{ schedules.length }})</h3>
        <table class="tbl">
          <thead><tr><th>Hari & Jam</th><th>Ruangan</th><th>Dokter</th><th>Poli</th><th>Kuota (Res / Kiosk)</th><th>Tenggang</th><th>Aksi</th></tr></thead>
          <tbody>
            <tr v-for="sc in schedules" :key="sc.id">
              <td>{{ dayNames[sc.day_of_week] }} · {{ sc.start_time }}-{{ sc.end_time }}</td>
              <td>{{ sc.room?.name || '-' }}</td>
              <td>{{ sc.staff?.name }}</td>
              <td>{{ sc.unit?.name }}</td>
              <td>{{ sc.reservation_quota }} / {{ sc.walkin_quota }}</td>
              <td>{{ sc.reservation_grace_minutes }} mnt</td>
              <td><button v-if="hasPermission('hris.manage')" type="button" class="btn-small" @click="removeSchedule(sc)">Hapus</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- TAB 3: FASKES, UNIT & SALURAN ANTREAN -->
    <template v-else-if="activeTab === 'facility'">
      <div class="two-col" v-if="hasPermission('hris.manage')">
        <form class="card form-stack" @submit.prevent="saveFacility">
          <h3>Identitas Faskes & Kebijakan Klinis</h3>
          <label>Nama Resmi Faskes<input v-model.trim="facilityForm.facility_name" required /></label>
          <label>Alamat<textarea v-model.trim="facilityForm.facility_address" rows="2"></textarea></label>
          <div class="form-grid">
            <label>Telepon<input v-model.trim="facilityForm.facility_phone" /></label>
            <label>Zona Waktu
              <select v-model="facilityForm.facility_timezone">
                <option value="WIB">WIB</option><option value="WITA">WITA</option><option value="WIT">WIT</option>
              </select>
            </label>
          </div>
          <label>Catatan Footer Struk/Kwitansi<input v-model.trim="facilityForm.receipt_footer" /></label>
          <label class="inline-check">
            <input v-model="facilityForm.require_initial_assessment_before_soap" type="checkbox" />
            Wajibkan Asesmen Awal (Perawat) sebelum Dokter finalisasi SOAP
          </label>
          <button class="btn-primary" type="submit">Simpan Pengaturan Faskes</button>
        </form>

        <form class="card form-stack" @submit.prevent="addChannel">
          <h3>Tambah Saluran Antrean (Umum / Konsultasi / Penunjang)</h3>
          <div class="form-grid">
            <label>Kode<input v-model.trim="channelForm.code" required placeholder="CS-UMUM" /></label>
            <label>Nama Layanan Antrean<input v-model.trim="channelForm.name" required placeholder="Customer Service / Kasir" /></label>
            <label>Kategori
              <select v-model="channelForm.category">
                <option value="general">Umum (Seperti Bank, tanpa RM)</option>
                <option value="consultation">Konsultasi Dokter (Wajib RM & Jadwal)</option>
                <option value="supporting">Penunjang (Farmasi / Lab / Radiologi)</option>
              </select>
            </label>
            <label>Prefix Nomor<input v-model.trim="channelForm.prefix" required /></label>
            <label>Unit Layanan
              <select v-model="channelForm.unit_id">
                <option v-for="u in units" :key="u.id" :value="u.id">{{ u.name }}</option>
              </select>
            </label>
          </div>
          <label class="inline-check"><input v-model="channelForm.requires_identity" type="checkbox" /> Wajib verifikasi NIK / No. RM / BPJS di Kiosk</label>
          <button class="btn-primary" type="submit">Simpan Saluran Antrean</button>
        </form>
      </div>

      <div class="two-col">
        <div class="card">
          <h3>Saluran Antrean Aktif ({{ queueChannels.length }})</h3>
          <table class="tbl">
            <thead><tr><th>Prefix & Nama</th><th>Kategori</th><th>Wajib RM/NIK</th><th>Wajib Jadwal</th></tr></thead>
            <tbody>
              <tr v-for="c in queueChannels" :key="c.id">
                <td><code>{{ c.prefix }}</code> · {{ c.name }}</td>
                <td>{{ c.category }}</td>
                <td>{{ c.requires_identity ? 'Ya' : 'Tidak' }}</td>
                <td>{{ c.requires_doctor_schedule ? 'Ya' : 'Tidak' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <form v-if="hasPermission('hris.manage')" class="card form-stack" @submit.prevent="addUnit">
          <h3>Tambah Unit Layanan</h3>
          <div class="form-grid">
            <label>Kode<input v-model.trim="unitForm.code" required placeholder="POLI-ANAK" /></label>
            <label>Nama Unit<input v-model.trim="unitForm.name" required /></label>
            <label>Tipe<select v-model="unitForm.unit_type"><option value="poli">Poli</option><option value="igd">IGD</option><option value="farmasi">Farmasi</option><option value="kasir">Kasir</option><option value="gudang">Gudang</option></select></label>
            <label>Prefix<input v-model.trim="unitForm.queue_prefix" required /></label>
            <label>Lokasi<input v-model.trim="unitForm.floor_label" required /></label>
          </div>
          <button class="btn-primary" type="submit">Simpan Unit</button>
        </form>
      </div>

      <div class="card">
        <h3>Daftar Unit & Status ({{ units.length }})</h3>
        <table class="tbl">
          <thead><tr><th>Kode</th><th>Nama</th><th>Prefix</th><th>Lokasi</th><th>Status</th><th>Aksi</th></tr></thead>
          <tbody>
            <tr v-for="u in units" :key="u.id">
              <td><code>{{ u.code }}</code></td><td>{{ u.name }}</td><td>{{ u.queue_prefix }}</td><td>{{ u.floor_label }}</td>
              <td>{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</td>
              <td><button v-if="hasPermission('hris.manage')" type="button" class="btn-small" @click="toggleUnitActive(u)">{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- TAB 4: ABSENSI HARIAN -->
    <template v-else>
      <form v-if="hasPermission('hris.manage')" class="card form-stack" @submit.prevent="checkInStaff">
        <h3>Catat Presensi Pegawai Hari Ini</h3>
        <div class="form-grid">
          <label>Pegawai<select v-model="attendanceForm.staff_id" required><option v-for="s in staff" :key="s.id" :value="s.id">{{ s.employee_code }} — {{ s.name }}</option></select></label>
          <label>Shift<select v-model="attendanceForm.shift_id"><option v-for="sh in shifts" :key="sh.id" :value="sh.id">{{ sh.name }}</option></select></label>
          <label>Status<select v-model="attendanceForm.status"><option value="present">Hadir</option><option value="late">Terlambat</option><option value="leave">Izin / Cuti</option><option value="sick">Sakit</option></select></label>
          <label>Catatan<input v-model.trim="attendanceForm.note" /></label>
        </div>
        <button class="btn-primary" type="submit">Catat Presensi</button>
      </form>

      <div class="card">
        <h3>Log Presensi Hari Ini ({{ attendances.length }})</h3>
        <table class="tbl">
          <thead><tr><th>Pegawai</th><th>Shift</th><th>Check-In</th><th>Check-Out</th><th>Status</th><th>Aksi</th></tr></thead>
          <tbody>
            <tr v-for="a in attendances" :key="a.id">
              <td>{{ a.staff?.name }}</td><td>{{ a.shift?.name || '-' }}</td>
              <td>{{ a.check_in_at ? new Date(a.check_in_at).toLocaleTimeString('id-ID') : '-' }}</td>
              <td>{{ a.check_out_at ? new Date(a.check_out_at).toLocaleTimeString('id-ID') : '-' }}</td>
              <td><code>{{ a.status }}</code></td>
              <td><button v-if="!a.check_out_at && a.check_in_at && hasPermission('hris.manage')" type="button" class="btn-small" @click="checkOutStaff(a)">Check-Out</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </section>
</template>
