<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Building2, CalendarClock, Clock, RefreshCw, Trash2, UserPlus, Users } from 'lucide-vue-next';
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
import { apiFetch, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const activeTab = ref<'staff' | 'schedules' | 'facility' | 'attendance'>('staff');
const searchQuery = useHeaderSearch('Cari nama guru/tendik, NIP/NUPTK, jadwal, atau unit...');

const staff = ref<any[]>([]);
const units = ref<any[]>([]);
const rooms = ref<any[]>([]);
const schedules = ref<any[]>([]);
const attendances = ref<any[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');

const showStaffModal = ref(false);
const showScheduleModal = ref(false);
const showUnitModal = ref(false);

const staffForm = reactive({ unit_id: '' as string | number, employee_code: '', nuptk: '', name: '', profession: 'guru', specialization: '', employment_type: 'tetap', email: '' });
const scheduleForm = reactive({ staff_profile_id: '' as string | number, unit_id: '' as string | number, room_id: '' as string | number, day_of_week: 1, start_time: '07:30', end_time: '09:00', subject_name: '' });
const unitForm = reactive({ code: '', name: '', unit_type: 'jurusan', queue_prefix: 'A', floor_label: 'Lantai 1' });

const dayNames = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

const tabs = computed<AppTabItem[]>(() => [
  { value: 'staff', label: 'Guru & Tendik', icon: Users, count: filteredStaff.value.length },
  { value: 'schedules', label: 'Jadwal Mengajar', icon: CalendarClock, count: schedules.value.length },
  { value: 'facility', label: 'Unit & Ruangan', icon: Building2, count: units.value.length },
  { value: 'attendance', label: 'Presensi Pegawai', icon: Clock, count: attendances.value.length },
]);

useHeaderWidgets(() => [
  { id: 'hr-st', label: 'GURU & TENDIK', value: staff.value.length, meta: 'Terdaftar', tone: 'lavender', icon: Users },
  { id: 'hr-sch', label: 'JADWAL MENGAJAR', value: schedules.value.length, meta: 'Slot mingguan', tone: 'blue', icon: CalendarClock },
  { id: 'hr-rm', label: 'UNIT & RUANGAN', value: rooms.value.length, meta: `${units.value.length} unit/jurusan`, tone: 'mint', icon: Building2 },
  { id: 'hr-att', label: 'PRESENSI HARI INI', value: attendances.value.length, meta: 'Check-in pegawai', tone: 'peach', icon: Clock },
]);

useHeaderCreateActions(() =>
  hasPermission('hris.manage')
    ? [
        { id: 'add-staff', label: 'Tambah Guru / Tendik', subtitle: 'Biodata, NIP, NUPTK & sertifikasi', icon: UserPlus, onClick: () => (showStaffModal.value = true) },
        { id: 'add-schedule', label: 'Tambah Jadwal Mengajar', subtitle: 'Slot KBM per kelas & ruangan', icon: CalendarClock, onClick: () => (showScheduleModal.value = true) },
        { id: 'add-unit', label: 'Tambah Unit / Jurusan', subtitle: 'Jurusan, TU, atau jenjang', icon: Building2, onClick: () => (showUnitModal.value = true) },
      ]
    : [],
);

const filteredStaff = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return staff.value;
  return staff.value.filter((s) => [s.employee_code, s.nuptk, s.name, s.profession, s.specialization, s.unit?.name].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)));
});

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const res = await apiFetch('/api/hris');
    staff.value = res.staff || [];
    units.value = res.units || [];
    rooms.value = res.rooms || [];
    schedules.value = res.schedules || [];
    attendances.value = res.attendances || [];
    if (!staffForm.unit_id && units.value.length) staffForm.unit_id = units.value[0].id;
    if (!scheduleForm.staff_profile_id && staff.value.length) scheduleForm.staff_profile_id = staff.value[0].id;
    if (!scheduleForm.unit_id && units.value.length) scheduleForm.unit_id = units.value[0].id;
    if (!scheduleForm.room_id && rooms.value.length) scheduleForm.room_id = rooms.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitStaff() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/hris/staff', { method: 'POST', body: JSON.stringify({ ...staffForm, unit_id: staffForm.unit_id ? Number(staffForm.unit_id) : null }) });
    staffForm.employee_code = '';
    staffForm.name = '';
    showStaffModal.value = false;
    notice.value = 'Guru/Tendik ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitSchedule() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/hris/schedules', {
      method: 'POST',
      body: JSON.stringify({
        ...scheduleForm,
        staff_profile_id: Number(scheduleForm.staff_profile_id),
        unit_id: Number(scheduleForm.unit_id),
        room_id: scheduleForm.room_id ? Number(scheduleForm.room_id) : null,
      }),
    });
    scheduleForm.subject_name = '';
    showScheduleModal.value = false;
    notice.value = 'Jadwal mengajar ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitUnit() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/hris/units', { method: 'POST', body: JSON.stringify(unitForm) });
    unitForm.code = '';
    unitForm.name = '';
    showUnitModal.value = false;
    notice.value = 'Unit/Jurusan ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function checkInStaff(s: any) {
  error.value = '';
  try {
    await apiFetch('/api/hris/attendances/check-in', { method: 'POST', body: JSON.stringify({ staff_profile_id: s.id }) });
    notice.value = `Presensi masuk ${s.name} dicatat.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function deleteSchedule(sch: any) {
  error.value = '';
  try {
    await apiFetch(`/api/hris/schedules/${sch.id}`, { method: 'DELETE' });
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
      <button type="button" class="btn-icon-only" title="Segarkan" :disabled="loading" @click="loadAll"><RefreshCw :size="15" /></button>
    </div>

    <AppDataTable v-if="activeTab === 'staff'" title="Direktori Guru & Tenaga Kependidikan" :is-empty="filteredStaff.length === 0" empty-text="Belum ada data pegawai.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Nama &amp; NIP</th><th>Profesi &amp; Mapel</th><th>Unit / Jurusan</th><th>Sertifikasi</th><th>Aksi</th></tr></template>
      <template #body>
        <tr v-for="s in filteredStaff" :key="s.id">
          <td><strong>{{ s.name }}</strong><div class="sub mono">{{ s.employee_code }} · NUPTK {{ s.nuptk || '—' }}</div></td>
          <td>{{ s.profession }}<div class="sub">{{ s.specialization || 'Umum' }} ({{ s.employment_type }})</div></td>
          <td>{{ s.unit?.name || '—' }}</td>
          <td><span class="pill-badge" :data-tone="s.sertifikasi_status === 'valid' ? 'mint' : 'yellow'">{{ s.sertifikasi_status }}</span></td>
          <td><AppButton v-if="hasPermission('hris.manage')" size="sm" variant="secondary" @click="checkInStaff(s)">Check-in</AppButton></td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else-if="activeTab === 'schedules'" title="Jadwal Mengajar Guru" :is-empty="schedules.length === 0" empty-text="Belum ada jadwal mengajar.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Hari &amp; Jam</th><th>Mata Pelajaran</th><th>Guru</th><th>Ruangan</th><th>Aksi</th></tr></template>
      <template #body>
        <tr v-for="sch in schedules" :key="sch.id">
          <td class="mono"><strong>{{ dayNames[sch.day_of_week] }}</strong><div class="sub">{{ sch.start_time }} - {{ sch.end_time }}</div></td>
          <td><strong>{{ sch.subject_name }}</strong><div class="sub">{{ sch.unit?.name }}</div></td>
          <td>{{ sch.staff?.name }}</td>
          <td>{{ sch.room?.name || '—' }}</td>
          <td><AppButton v-if="hasPermission('hris.manage')" size="sm" variant="ghost" @click="deleteSchedule(sch)"><Trash2 :size="13" /></AppButton></td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else-if="activeTab === 'facility'" title="Unit / Jurusan & Ruangan Sekolah" :is-empty="rooms.length === 0" empty-text="Belum ada ruangan.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Kode</th><th>Nama Ruangan</th><th>Tipe</th><th>Lantai &amp; Kapasitas</th></tr></template>
      <template #body>
        <tr v-for="r in rooms" :key="r.id">
          <td class="mono">{{ r.code }}</td>
          <td><strong>{{ r.name }}</strong><div class="sub">{{ r.unit?.name || 'Umum' }}</div></td>
          <td><span class="pill-badge" data-tone="blue">{{ r.room_type }}</span></td>
          <td class="mono">{{ r.floor_label }} · {{ r.capacity }} kursi</td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else title="Presensi Harian Guru & Tendik" :is-empty="attendances.length === 0" empty-text="Belum ada presensi hari ini.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Nama</th><th>Tanggal</th><th>Jam Masuk</th><th>Status</th></tr></template>
      <template #body>
        <tr v-for="a in attendances" :key="a.id">
          <td><strong>{{ a.staff?.name }}</strong></td>
          <td class="mono">{{ a.attendance_date }}</td>
          <td class="mono">{{ a.check_in_at ? new Date(a.check_in_at).toLocaleTimeString('id-ID') : '—' }}</td>
          <td><span class="pill-badge" data-tone="mint">{{ a.status }}</span></td>
        </tr>
      </template>
    </AppDataTable>

    <AppFormModal :open="showStaffModal" title="Tambah Guru / Tendik" submit-label="Simpan Pegawai" :loading="saving" @close="showStaffModal = false" @submit="submitStaff">
      <AppFormSection title="Data Kepegawaian">
        <AppSelect v-model="staffForm.unit_id" label="Unit / Jurusan" :options="units.map((u) => ({ value: u.id, label: u.name }))" />
        <AppTextField v-model.trim="staffForm.employee_code" label="NIP / Kode Pegawai *" required />
        <AppTextField v-model.trim="staffForm.nuptk" label="NUPTK" />
        <AppTextField v-model.trim="staffForm.name" label="Nama Lengkap &amp; Gelar *" required />
        <AppSelect v-model="staffForm.profession" label="Profesi" :options="[{ value: 'guru', label: 'Guru Mapel' }, { value: 'wali_kelas', label: 'Wali Kelas' }, { value: 'bk', label: 'Guru BK' }, { value: 'tu', label: 'Tata Usaha' }, { value: 'pustakawan', label: 'Pustakawan' }, { value: 'bendahara', label: 'Bendahara' }]" />
        <AppTextField v-model.trim="staffForm.specialization" label="Bidang / Mata Pelajaran" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showScheduleModal" title="Tambah Jadwal Mengajar" submit-label="Simpan Jadwal" :loading="saving" @close="showScheduleModal = false" @submit="submitSchedule">
      <AppFormSection title="Slot Mengajar">
        <AppSelect v-model="scheduleForm.staff_profile_id" label="Guru" :options="staff.map((s) => ({ value: s.id, label: s.name }))" />
        <AppSelect v-model="scheduleForm.unit_id" label="Unit / Jurusan" :options="units.map((u) => ({ value: u.id, label: u.name }))" />
        <AppSelect v-model="scheduleForm.room_id" label="Ruangan" :options="rooms.map((r) => ({ value: r.id, label: r.name }))" />
        <AppSelect v-model="scheduleForm.day_of_week" label="Hari" :options="[1, 2, 3, 4, 5, 6].map((d) => ({ value: d, label: dayNames[d] }))" />
        <AppTextField v-model.trim="scheduleForm.subject_name" label="Mata Pelajaran &amp; Kelas *" placeholder="Fisika X-A" required />
        <AppTextField v-model.trim="scheduleForm.start_time" label="Jam Mulai *" required />
        <AppTextField v-model.trim="scheduleForm.end_time" label="Jam Selesai *" required />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showUnitModal" title="Tambah Unit / Jurusan" submit-label="Simpan Unit" :loading="saving" @close="showUnitModal = false" @submit="submitUnit">
      <AppFormSection title="Identitas Unit">
        <AppTextField v-model.trim="unitForm.code" label="Kode *" required />
        <AppTextField v-model.trim="unitForm.name" label="Nama Unit / Jurusan *" required />
        <AppTextField v-model.trim="unitForm.queue_prefix" label="Prefix Antrean *" required />
      </AppFormSection>
    </AppFormModal>
  </section>
</template>
