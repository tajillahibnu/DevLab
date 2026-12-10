<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import {
  Building2,
  CalendarClock,
  CheckCircle2,
  Clock,
  DoorOpen,
  Plus,
  RefreshCw,
  Search,
  ShieldCheck,
  UserPlus,
  Users,
} from 'lucide-vue-next';
import { AppModal, HisCheckbox, HisGroupField, HisSelect, HisTextField } from '@/components/ui';
import { apiFetch, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';

type TabKey = 'staff' | 'schedules' | 'facility' | 'attendance';
const activeTab = ref<TabKey>('staff');
const searchQuery = useHeaderSearch('Cari staf, jadwal dokter, unit, atau absensi...');

const units = ref<any[]>([]);
const rooms = ref<any[]>([]);
const queueChannels = ref<any[]>([]);
const staff = ref<any[]>([]);
const shifts = ref<any[]>([]);
const schedules = ref<any[]>([]);
const attendances = ref<any[]>([]);
const roles = ref<Record<string, any>>({});
const practicingToday = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const showStaffModal = ref(false);
const showRoomModal = ref(false);
const showShiftModal = ref(false);
const showScheduleModal = ref(false);
const showChannelModal = ref(false);
const showUnitModal = ref(false);
const showAttendanceModal = ref(false);

useHeaderCreateActions(() => {
  if (!hasPermission('hris.manage')) return [];
  return [
    {
      id: 'staff',
      label: 'Tambah Staf / Nakes',
      subtitle: 'Daftarkan dokter, perawat, atau staf baru',
      icon: UserPlus,
      onClick: () => {
        showStaffModal.value = true;
      },
    },
    {
      id: 'schedule',
      label: 'Tambah Jadwal Praktik',
      subtitle: 'Atur jadwal dokter dan poliklinik',
      icon: CalendarClock,
      onClick: () => {
        showScheduleModal.value = true;
      },
    },
    {
      id: 'unit',
      label: 'Tambah Unit / Poli',
      subtitle: 'Daftarkan unit pelayanan atau ruangan baru',
      icon: Building2,
      onClick: () => {
        showUnitModal.value = true;
      },
    },
  ];
});
const staffGroupPopup = ref<'identity' | 'credential' | 'login' | null>(null);
const scheduleGroupPopup = ref<'doctor' | 'timing' | null>(null);

const dayNames: Record<number, string> = {
  1: 'Senin', 2: 'Selasa', 3: 'Rabu', 4: 'Kamis', 5: 'Jumat', 6: 'Sabtu', 7: 'Minggu',
};
const tones = ['blue', 'mint', 'lavender', 'peach', 'yellow', 'pink'];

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
const filteredStaff = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return staff.value;
  return staff.value.filter((s) =>
    `${s.name} ${s.employee_code} ${s.profession} ${s.specialization || ''}`.toLowerCase().includes(q),
  );
});
const filteredSchedules = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return schedules.value;
  return schedules.value.filter((sc) =>
    `${sc.staff?.name || ''} ${sc.unit?.name || ''} ${sc.room?.name || ''}`.toLowerCase().includes(q),
  );
});

function initialsOf(name: string): string {
  return (name || 'S').split(/\s+/).slice(0, 2).map((p) => p[0]?.toUpperCase() || '').join('');
}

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
  try {
    await apiFetch('/api/hris/units', { method: 'POST', body: JSON.stringify(unitForm) });
    unitForm.code = '';
    unitForm.name = '';
    showUnitModal.value = false;
    notice.value = 'Unit layanan ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addRoom() {
  error.value = '';
  try {
    await apiFetch('/api/hris/rooms', { method: 'POST', body: JSON.stringify(roomForm) });
    roomForm.code = '';
    roomForm.name = '';
    showRoomModal.value = false;
    notice.value = 'Ruangan praktik ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addChannel() {
  error.value = '';
  try {
    await apiFetch('/api/hris/queue-channels', {
      method: 'POST',
      body: JSON.stringify({ ...channelForm, unit_id: channelForm.unit_id ? Number(channelForm.unit_id) : null }),
    });
    channelForm.code = '';
    channelForm.name = '';
    showChannelModal.value = false;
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
    staffForm.email = '';
    staffForm.login_password = '';
    staffForm.create_login = false;
    showStaffModal.value = false;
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
    showShiftModal.value = false;
    notice.value = 'Master shift ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addSchedule() {
  error.value = '';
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
    showScheduleModal.value = false;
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
    showAttendanceModal.value = false;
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
    <!-- Hero Context Banner (worklist SchedulingDashboardView style + Medica Pastel) -->
    <div class="hero-banner">
      <div>
        <span class="hero-eyebrow">MANAJEMEN SDM, RUANGAN & JADWAL PRAKTIK</span>
        <h2>Fondasi Operasional Faskes & Tenaga Kesehatan</h2>
        <p>
          Kelola data pegawai, validitas STR/SIP, pembagian ruangan bergantian, kuota reservasi vs Kiosk, serta saluran antrean dalam satu ruang kerja terpusat.
        </p>
      </div>
      <div class="hero-actions" v-if="hasPermission('hris.manage')">
        <button type="button" class="btn-pastel" @click="showStaffModal = true">
          <UserPlus :size="15" /> Tambah Pegawai
        </button>
        <button type="button" class="btn-secondary" @click="showScheduleModal = true">
          <CalendarClock :size="15" /> Atur Jadwal Dokter
        </button>
      </div>
    </div>

    <!-- 4 Pastel KPI Cards -->
    <div class="kpi-grid">
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="lavender"><Users :size="20" /></span>
        <div>
          <small>TOTAL SDM & NAKES</small>
          <strong>{{ staff.length }}</strong>
          <span class="meta">{{ doctors.length }} dokter aktif berpraktik</span>
        </div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="blue"><CalendarClock :size="20" /></span>
        <div>
          <small>SESI PRAKTIK HARI INI</small>
          <strong>{{ practicingToday.length }}</strong>
          <span class="meta">{{ schedules.length }} jadwal mingguan terdaftar</span>
        </div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="mint"><DoorOpen :size="20" /></span>
        <div>
          <small>RUANGAN & UNIT</small>
          <strong>{{ rooms.length }} / {{ units.length }}</strong>
          <span class="meta">{{ queueChannels.length }} saluran antrean aktif</span>
        </div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="peach"><CheckCircle2 :size="20" /></span>
        <div>
          <small>PRESENSI HARI INI</small>
          <strong>{{ attendances.length }}</strong>
          <span class="meta">{{ shifts.length }} master shift tersedia</span>
        </div>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <!-- Segmented Tabs + Search Toolbar (worklist SchedulingView style) -->
    <div class="toolbar-row">
      <div class="tab-bar">
        <button type="button" :class="{ active: activeTab === 'staff' }" @click="activeTab = 'staff'">
          <Users :size="14" /> Pegawai & STR/SIP
        </button>
        <button type="button" :class="{ active: activeTab === 'schedules' }" @click="activeTab = 'schedules'">
          <CalendarClock :size="14" /> Ruangan & Jadwal
        </button>
        <button type="button" :class="{ active: activeTab === 'facility' }" @click="activeTab = 'facility'">
          <Building2 :size="14" /> Faskes & Saluran
        </button>
        <button type="button" :class="{ active: activeTab === 'attendance' }" @click="activeTab = 'attendance'">
          <Clock :size="14" /> Presensi Harian
        </button>
      </div>

      <div class="row-actions">
        <div class="search-wrap">
          <Search :size="15" color="#7A94A6" />
          <input v-model.trim="searchQuery" placeholder="Cari pegawai, poli, ruangan..." />
        </div>
        <button type="button" class="btn-secondary" @click="loadAll"><RefreshCw :size="14" /> Muat Ulang</button>
      </div>
    </div>

    <!-- TAB 1: PEGAWAI & NAKES -->
    <div v-if="activeTab === 'staff'" class="card">
      <div class="card-head">
        <h3>Daftar Pegawai & Kredensial Klinis ({{ filteredStaff.length }})</h3>
        <button v-if="hasPermission('hris.manage')" type="button" class="btn-primary" @click="showStaffModal = true">
          <Plus :size="15" /> Tambah Pegawai
        </button>
      </div>
      <table class="tbl">
        <thead>
          <tr><th>Pegawai</th><th>Profesi & Unit</th><th>STR / SIP</th><th>Akun SIMRS</th><th>Status</th></tr>
        </thead>
        <tbody>
          <tr v-for="(s, idx) in filteredStaff" :key="s.id">
            <td>
              <div class="cell-person">
                <span class="avatar-circle" :data-tone="tones[idx % tones.length]">{{ initialsOf(s.name) }}</span>
                <div>
                  <strong>{{ s.name }}</strong>
                  <div class="sub mono-num">{{ s.employee_code }} · {{ s.email || s.phone || '-' }}</div>
                </div>
              </div>
            </td>
            <td>
              <span class="pill-badge" data-tone="lavender">{{ s.profession }}</span>
              <div class="sub">{{ s.specialization || 'Umum' }} · {{ s.unit?.name || '-' }}</div>
            </td>
            <td>
              <div class="cred-row">
                <span>STR: {{ s.str_number || '-' }}</span>
                <span v-if="s.str_status !== 'none'" class="cred-pill" :data-state="s.str_status">{{ s.str_status }}</span>
              </div>
              <div class="cred-row">
                <span>SIP: {{ s.sip_number || '-' }}</span>
                <span v-if="s.sip_status !== 'none'" class="cred-pill" :data-state="s.sip_status">{{ s.sip_status }}</span>
              </div>
            </td>
            <td>{{ s.user ? `${s.user.email}` : 'Belum terikat' }}<div class="sub" v-if="s.user">{{ s.user.role }}</div></td>
            <td><span class="pill-badge" data-tone="blue">{{ s.employment_type }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- TAB 2: RUANGAN, SHIFT & JADWAL DOKTER -->
    <template v-else-if="activeTab === 'schedules'">
      <div class="card">
        <div class="card-head">
          <h3>Dokter Praktik Hari Ini & Kuota Live ({{ practicingToday.length }})</h3>
          <div class="row-actions" v-if="hasPermission('hris.manage')">
            <button type="button" class="btn-secondary" @click="showRoomModal = true"><Plus :size="14" /> Ruangan</button>
            <button type="button" class="btn-secondary" @click="showShiftModal = true"><Plus :size="14" /> Shift</button>
            <button type="button" class="btn-primary" @click="showScheduleModal = true"><Plus :size="14" /> Jadwal Praktik</button>
          </div>
        </div>
        <table class="tbl">
          <thead><tr><th>Dokter & Poli</th><th>Ruangan & Jam</th><th>Kuota Reservasi</th><th>Kuota Kiosk</th><th>Expired Dialihkan</th></tr></thead>
          <tbody>
            <tr v-for="p in practicingToday" :key="p.id">
              <td><strong>{{ p.staff?.name }}</strong><div class="sub">{{ p.unit?.name }} · SIP: {{ p.staff?.sip_status }}</div></td>
              <td>{{ p.room?.name || '-' }}<div class="sub mono-num">{{ p.start_time }} - {{ p.end_time }}</div></td>
              <td class="mono-num">{{ p.available_reservation_slots }} / {{ p.reservation_quota }}</td>
              <td><span class="pill-badge" :data-tone="p.available_walkin_slots > 0 ? 'mint' : 'pink'">{{ p.available_walkin_slots }} / {{ p.walkin_quota }}</span></td>
              <td>{{ p.expired_released_slots }} slot</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="card">
        <div class="card-head"><h3>Semua Jadwal Praktik & Ruangan ({{ filteredSchedules.length }})</h3></div>
        <table class="tbl">
          <thead><tr><th>Hari & Jam</th><th>Ruangan</th><th>Dokter</th><th>Poli</th><th>Kuota (Res / Kiosk)</th><th>Tenggang</th><th>Aksi</th></tr></thead>
          <tbody>
            <tr v-for="sc in filteredSchedules" :key="sc.id">
              <td><strong>{{ dayNames[sc.day_of_week] }}</strong><div class="sub mono-num">{{ sc.start_time }} - {{ sc.end_time }}</div></td>
              <td><span class="pill-badge" data-tone="mint">{{ sc.room?.name || '-' }}</span></td>
              <td>{{ sc.staff?.name }}</td>
              <td>{{ sc.unit?.name }}</td>
              <td class="mono-num">{{ sc.reservation_quota }} / {{ sc.walkin_quota }}</td>
              <td>{{ sc.reservation_grace_minutes }} mnt</td>
              <td><button v-if="hasPermission('hris.manage')" type="button" class="btn-small" @click="removeSchedule(sc)">Hapus</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- TAB 3: FASKES, UNIT & SALURAN ANTREAN -->
    <template v-else-if="activeTab === 'facility'">
      <div class="two-col">
        <form v-if="hasPermission('hris.manage')" class="card form-stack" @submit.prevent="saveFacility">
          <div class="card-head"><h3>Identitas Faskes & Kebijakan Klinis</h3><span class="pill-badge" data-tone="blue"><ShieldCheck :size="12" /> Header Cetak</span></div>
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

        <div class="card">
          <div class="card-head">
            <h3>Saluran Antrean ({{ queueChannels.length }})</h3>
            <button v-if="hasPermission('hris.manage')" type="button" class="btn-primary" @click="showChannelModal = true"><Plus :size="14" /> Saluran</button>
          </div>
          <table class="tbl">
            <thead><tr><th>Prefix & Nama</th><th>Kategori</th><th>Aturan</th></tr></thead>
            <tbody>
              <tr v-for="c in queueChannels" :key="c.id">
                <td><code>{{ c.prefix }}</code> · <strong>{{ c.name }}</strong></td>
                <td><span class="pill-badge" :data-tone="c.category === 'general' ? 'yellow' : (c.category === 'consultation' ? 'blue' : 'mint')">{{ c.category }}</span></td>
                <td class="sub">{{ c.requires_identity ? 'Wajib RM/NIK' : 'Bebas' }} · {{ c.requires_doctor_schedule ? 'Wajib Jadwal' : 'Non-Jadwal' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div class="card-head">
          <h3>Daftar Unit Layanan ({{ units.length }})</h3>
          <button v-if="hasPermission('hris.manage')" type="button" class="btn-primary" @click="showUnitModal = true"><Plus :size="14" /> Unit</button>
        </div>
        <table class="tbl">
          <thead><tr><th>Kode</th><th>Nama</th><th>Prefix</th><th>Lokasi</th><th>Status</th><th>Aksi</th></tr></thead>
          <tbody>
            <tr v-for="u in units" :key="u.id">
              <td><code>{{ u.code }}</code></td>
              <td><strong>{{ u.name }}</strong></td>
              <td class="mono-num">{{ u.queue_prefix }}</td>
              <td>{{ u.floor_label }}</td>
              <td><span class="pill-badge" :data-tone="u.is_active ? 'mint' : 'pink'">{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
              <td><button v-if="hasPermission('hris.manage')" type="button" class="btn-small" @click="toggleUnitActive(u)">{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- TAB 4: PRESENSI HARIAN -->
    <div v-else class="card">
      <div class="card-head">
        <h3>Log Presensi Pegawai Hari Ini ({{ attendances.length }})</h3>
        <button v-if="hasPermission('hris.manage')" type="button" class="btn-primary" @click="showAttendanceModal = true">
          <Plus :size="14" /> Catat Presensi
        </button>
      </div>
      <table class="tbl">
        <thead><tr><th>Pegawai</th><th>Shift</th><th>Check-In</th><th>Check-Out</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="a in attendances" :key="a.id">
            <td><strong>{{ a.staff?.name }}</strong><div class="sub">{{ a.staff?.unit?.name || '-' }}</div></td>
            <td>{{ a.shift?.name || '-' }}</td>
            <td class="mono-num">{{ a.check_in_at ? new Date(a.check_in_at).toLocaleTimeString('id-ID') : '-' }}</td>
            <td class="mono-num">{{ a.check_out_at ? new Date(a.check_out_at).toLocaleTimeString('id-ID') : '-' }}</td>
            <td><span class="pill-badge" :data-tone="a.status === 'present' ? 'mint' : 'yellow'">{{ a.status }}</span></td>
            <td><button v-if="!a.check_out_at && a.check_in_at && hasPermission('hris.manage')" type="button" class="btn-small" @click="checkOutStaff(a)">Check-Out</button></td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- MODALS (worklist single-column 480px dialog + clickable Group Popup pattern) -->
    <AppModal :open="showStaffModal" title="Registrasi Pegawai & Nakes" @close="showStaffModal = false; staffGroupPopup = null">
      <div class="form-stack">
        <HisGroupField
          title="1. Identitas & Kontak Pegawai"
          :has-data="Boolean(staffForm.employee_code || staffForm.name)"
          badge="Wajib"
          :items="[
            { label: 'Kode / NIP', value: staffForm.employee_code },
            { label: 'Nama Lengkap', value: staffForm.name },
            { label: 'NIK & Email', value: [staffForm.nik, staffForm.email].filter(Boolean).join(' · ') || '-' },
          ]"
          @open="staffGroupPopup = 'identity'"
        />
        <HisGroupField
          title="2. Profesi, Unit & Kredensial (STR/SIP)"
          :has-data="Boolean(staffForm.profession || staffForm.str_number || staffForm.sip_number)"
          :items="[
            { label: 'Profesi & Status', value: `${staffForm.profession} (${staffForm.employment_type})` },
            { label: 'Unit Penempatan', value: units.find((u) => u.id === staffForm.unit_id)?.name || '-' },
            { label: 'STR / SIP', value: [staffForm.str_number, staffForm.sip_number].filter(Boolean).join(' · ') || '-' },
          ]"
          @open="staffGroupPopup = 'credential'"
        />
        <HisGroupField
          title="3. Akun Login RBAC SIMRS (Opsional)"
          :has-data="Boolean(staffForm.create_login)"
          :items="[
            { label: 'Aktivasi Akun', value: staffForm.create_login ? 'Aktif & Terikat Pegawai' : 'Belum diaktifkan' },
            { label: 'Peran RBAC', value: roles[staffForm.login_role]?.label || staffForm.login_role },
          ]"
          @open="staffGroupPopup = 'login'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showStaffModal = false; staffGroupPopup = null">Batal</button>
        <button type="button" class="btn-primary" @click="addStaff">Simpan Pegawai</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(staffGroupPopup)"
      nested
      show-back
      :title="
        staffGroupPopup === 'identity'
          ? 'Identitas & Kontak Pegawai'
          : staffGroupPopup === 'credential'
            ? 'Profesi, Unit & Kredensial Nakes'
            : 'Akun Login RBAC SIMRS'
      "
      @back="staffGroupPopup = null"
      @close="staffGroupPopup = null"
    >
      <div v-if="staffGroupPopup === 'identity'" class="form-stack">
        <HisTextField v-model.trim="staffForm.employee_code" label="Kode / NIP" placeholder="DR-003" required />
        <HisTextField v-model.trim="staffForm.name" label="Nama Lengkap" placeholder="dr. Nama Lengkap, Sp..." required />
        <HisTextField v-model.trim="staffForm.nik" label="NIK" placeholder="16 digit NIK" />
        <HisTextField v-model.trim="staffForm.email" type="email" label="Email" placeholder="nakes@rs.id" />
      </div>
      <div v-else-if="staffGroupPopup === 'credential'" class="form-stack">
        <HisSelect
          v-model="staffForm.profession"
          label="Profesi"
          :options="[
            { value: 'dokter', label: 'Dokter' },
            { value: 'perawat', label: 'Perawat' },
            { value: 'apoteker', label: 'Apoteker' },
            { value: 'kasir', label: 'Kasir' },
            { value: 'gudang', label: 'Gudang' },
            { value: 'admin', label: 'Admin' },
          ]"
        />
        <HisTextField v-model.trim="staffForm.specialization" label="Spesialisasi" placeholder="Poli Umum / Penyakit Dalam" />
        <HisSelect
          v-model="staffForm.unit_id"
          label="Unit Penempatan"
          searchable
          :options="units.map((u) => ({ value: u.id, label: u.name, subtitle: u.unit_type }))"
        />
        <HisSelect
          v-model="staffForm.employment_type"
          label="Status Kepegawaian"
          :options="[
            { value: 'tetap', label: 'Tetap' },
            { value: 'kontrak', label: 'Kontrak' },
            { value: 'mitra', label: 'Dokter Mitra' },
            { value: 'paruh_waktu', label: 'Paruh Waktu' },
          ]"
        />
        <HisTextField v-model.trim="staffForm.str_number" label="Nomor STR" placeholder="No. Registrasi Nakes" />
        <HisTextField v-model="staffForm.str_expires_at" type="date" label="Berlaku STR s/d" />
        <HisTextField v-model.trim="staffForm.sip_number" label="Nomor SIP" placeholder="No. Izin Praktik" />
        <HisTextField v-model="staffForm.sip_expires_at" type="date" label="Berlaku SIP s/d" />
      </div>
      <div v-else-if="staffGroupPopup === 'login'" class="form-stack">
        <HisCheckbox v-model="staffForm.create_login" label="Buat & ikat akun login SIMRS sekaligus" />
        <template v-if="staffForm.create_login">
          <HisTextField v-model="staffForm.login_password" type="password" show-password-toggle :clearable="false" minlength="8" label="Password Akun (min 8)" required />
          <HisSelect
            v-model="staffForm.login_role"
            label="Peran RBAC"
            :options="Object.entries(roles).map(([key, info]) => ({ value: key, label: info.label }))"
          />
        </template>
      </div>
      <template #footer>
        <button type="button" class="btn-primary" @click="staffGroupPopup = null">Simpan Bagian</button>
      </template>
    </AppModal>

    <AppModal :open="showScheduleModal" title="Atur Jadwal Praktik Dokter" @close="showScheduleModal = false; scheduleGroupPopup = null">
      <div class="form-stack">
        <HisGroupField
          title="1. Dokter, Poli & Ruangan Praktik"
          :has-data="Boolean(scheduleForm.staff_id && scheduleForm.unit_id)"
          badge="Wajib"
          :items="[
            { label: 'Dokter', value: doctors.find((d) => d.id === scheduleForm.staff_id)?.name || '-' },
            { label: 'Poli & Ruangan', value: [poliUnits.find((u) => u.id === scheduleForm.unit_id)?.name, rooms.find((r) => r.id === scheduleForm.room_id)?.name].filter(Boolean).join(' · ') || '-' },
          ]"
          @open="scheduleGroupPopup = 'doctor'"
        />
        <HisGroupField
          title="2. Hari, Jam Praktik & Kuota"
          :has-data="Boolean(scheduleForm.start_time && scheduleForm.end_time)"
          :items="[
            { label: 'Hari & Jam', value: `${dayNames[scheduleForm.day_of_week]} · ${scheduleForm.start_time} - ${scheduleForm.end_time}` },
            { label: 'Kuota & Tenggang', value: `Reservasi: ${scheduleForm.reservation_quota} · Kiosk: ${scheduleForm.walkin_quota} · Tenggang: ${scheduleForm.reservation_grace_minutes} mnt` },
          ]"
          @open="scheduleGroupPopup = 'timing'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showScheduleModal = false; scheduleGroupPopup = null">Batal</button>
        <button type="button" class="btn-primary" @click="addSchedule">Simpan Jadwal</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(scheduleGroupPopup)"
      nested
      show-back
      :title="scheduleGroupPopup === 'doctor' ? 'Dokter, Poli & Ruangan' : 'Jam Praktik & Kuota'"
      @back="scheduleGroupPopup = null"
      @close="scheduleGroupPopup = null"
    >
      <div v-if="scheduleGroupPopup === 'doctor'" class="form-stack">
        <HisSelect
          v-model="scheduleForm.staff_id"
          label="Dokter"
          searchable
          :options="doctors.map((d) => ({ value: d.id, label: d.name, subtitle: d.specialization || 'Dokter' }))"
        />
        <HisSelect
          v-model="scheduleForm.unit_id"
          label="Poli / Unit"
          :options="poliUnits.map((u) => ({ value: u.id, label: u.name }))"
        />
        <HisSelect
          v-model="scheduleForm.room_id"
          label="Ruangan Praktik"
          searchable
          :options="rooms.map((r) => ({ value: r.id, label: r.name, subtitle: r.floor_label }))"
        />
      </div>
      <div v-else-if="scheduleGroupPopup === 'timing'" class="form-stack">
        <HisSelect
          v-model="scheduleForm.day_of_week"
          label="Hari Praktik"
          :options="Object.entries(dayNames).map(([num, label]) => ({ value: Number(num), label }))"
        />
        <HisTextField v-model="scheduleForm.start_time" type="time" label="Jam Mulai" required />
        <HisTextField v-model="scheduleForm.end_time" type="time" label="Jam Selesai" required />
        <HisTextField v-model.number="scheduleForm.reservation_quota" type="number" min="0" label="Kuota Reservasi" required />
        <HisTextField v-model.number="scheduleForm.walkin_quota" type="number" min="0" label="Kuota Antrian Kiosk" required />
        <HisTextField v-model.number="scheduleForm.reservation_grace_minutes" type="number" min="5" label="Masa Tenggang Reservasi (Menit)" required />
      </div>
      <template #footer>
        <button type="button" class="btn-primary" @click="scheduleGroupPopup = null">Simpan Bagian</button>
      </template>
    </AppModal>

    <AppModal :open="showRoomModal" title="Tambah Ruangan Praktik" @close="showRoomModal = false">
      <form id="hris-room-form" class="form-stack" @submit.prevent="addRoom">
        <HisTextField v-model.trim="roomForm.code" label="Kode Ruang" placeholder="R-103" required />
        <HisTextField v-model.trim="roomForm.name" label="Nama Ruangan" placeholder="Ruang Konsultasi 3" required />
        <HisTextField v-model.trim="roomForm.floor_label" label="Lokasi Lantai" placeholder="Lantai 1" required />
        <HisSelect
          v-model="roomForm.room_type"
          label="Tipe Ruangan"
          :options="[
            { value: 'consultation', label: 'Konsultasi' },
            { value: 'triage', label: 'Triase' },
            { value: 'action', label: 'Tindakan' },
            { value: 'supporting', label: 'Penunjang' },
          ]"
        />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showRoomModal = false">Batal</button>
        <button type="submit" form="hris-room-form" class="btn-primary">Simpan Ruangan</button>
      </template>
    </AppModal>

    <AppModal :open="showShiftModal" title="Tambah Master Shift" @close="showShiftModal = false">
      <form id="hris-shift-form" class="form-stack" @submit.prevent="addShift">
        <HisTextField v-model.trim="shiftForm.code" label="Kode Shift" placeholder="SH-PG" required />
        <HisTextField v-model.trim="shiftForm.name" label="Nama Shift" placeholder="Shift Pagi" required />
        <HisTextField v-model="shiftForm.start_time" type="time" label="Jam Mulai" required />
        <HisTextField v-model="shiftForm.end_time" type="time" label="Jam Selesai" required />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showShiftModal = false">Batal</button>
        <button type="submit" form="hris-shift-form" class="btn-primary">Simpan Shift</button>
      </template>
    </AppModal>

    <AppModal :open="showChannelModal" title="Tambah Saluran Antrean" @close="showChannelModal = false">
      <form id="hris-channel-form" class="form-stack" @submit.prevent="addChannel">
        <HisTextField v-model.trim="channelForm.code" label="Kode Saluran" placeholder="LAB" required />
        <HisTextField v-model.trim="channelForm.name" label="Nama Layanan" placeholder="Laboratorium" required />
        <HisSelect
          v-model="channelForm.category"
          label="Kategori Saluran"
          :options="[
            { value: 'general', label: 'Umum (Seperti Bank)' },
            { value: 'consultation', label: 'Konsultasi Dokter' },
            { value: 'supporting', label: 'Penunjang' },
          ]"
        />
        <HisTextField v-model.trim="channelForm.prefix" label="Prefix Nomor" placeholder="L" required />
        <HisSelect
          v-model="channelForm.unit_id"
          label="Unit Layanan"
          :options="units.map((u) => ({ value: u.id, label: u.name }))"
        />
        <HisCheckbox v-model="channelForm.requires_identity" label="Wajib verifikasi NIK / No. RM / BPJS di Kiosk" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showChannelModal = false">Batal</button>
        <button type="submit" form="hris-channel-form" class="btn-primary">Simpan Saluran</button>
      </template>
    </AppModal>

    <AppModal :open="showUnitModal" title="Tambah Unit Layanan" @close="showUnitModal = false">
      <form id="hris-unit-form" class="form-stack" @submit.prevent="addUnit">
        <HisTextField v-model.trim="unitForm.code" label="Kode Unit" placeholder="POLI-GIGI" required />
        <HisTextField v-model.trim="unitForm.name" label="Nama Unit" placeholder="Poli Gigi" required />
        <HisSelect
          v-model="unitForm.unit_type"
          label="Tipe Unit"
          :options="[
            { value: 'poli', label: 'Poli' },
            { value: 'igd', label: 'IGD' },
            { value: 'farmasi', label: 'Farmasi' },
            { value: 'kasir', label: 'Kasir' },
            { value: 'gudang', label: 'Gudang' },
          ]"
        />
        <HisTextField v-model.trim="unitForm.queue_prefix" label="Prefix" placeholder="G" required />
        <HisTextField v-model.trim="unitForm.floor_label" label="Lokasi Lantai" placeholder="Lantai 1" required />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showUnitModal = false">Batal</button>
        <button type="submit" form="hris-unit-form" class="btn-primary">Simpan Unit</button>
      </template>
    </AppModal>

    <AppModal :open="showAttendanceModal" title="Catat Presensi Pegawai" @close="showAttendanceModal = false">
      <form id="hris-att-form" class="form-stack" @submit.prevent="checkInStaff">
        <HisSelect
          v-model="attendanceForm.staff_id"
          label="Pegawai"
          searchable
          :options="staff.map((s) => ({ value: s.id, label: `${s.employee_code} — ${s.name}`, subtitle: s.profession }))"
        />
        <HisSelect
          v-model="attendanceForm.shift_id"
          label="Shift"
          :options="shifts.map((sh) => ({ value: sh.id, label: sh.name, subtitle: `${sh.start_time}-${sh.end_time}` }))"
        />
        <HisSelect
          v-model="attendanceForm.status"
          label="Status Kehadiran"
          :options="[
            { value: 'present', label: 'Hadir' },
            { value: 'late', label: 'Terlambat' },
            { value: 'leave', label: 'Izin / Cuti' },
            { value: 'sick', label: 'Sakit' },
          ]"
        />
        <HisTextField v-model.trim="attendanceForm.note" label="Catatan (Opsional)" placeholder="Keterangan presensi..." />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showAttendanceModal = false">Batal</button>
        <button type="submit" form="hris-att-form" class="btn-primary">Catat Presensi</button>
      </template>
    </AppModal>
  </section>
</template>
