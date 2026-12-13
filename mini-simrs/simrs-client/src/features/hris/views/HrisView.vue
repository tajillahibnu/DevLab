<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import {
  Building2,
  CalendarClock,
  CheckCircle2,
  Clock,
  DoorOpen,
  Eye,
  Pencil,
  RefreshCw,
  ShieldCheck,
  Trash2,
  UserPlus,
  Users,
} from 'lucide-vue-next';
import {
  AppButton,
  AppCheckbox,
  AppDataTable,
  AppFilterBar,
  AppFormModal,
  AppFormSection,
  AppInput,
  AppDetailModal,
  AppModal,
  type DetailBadgeTone,
  type DetailProfile,
  type DetailSection,
  AppQuickPresets,
  type QuickPresetItem,
  AppRowMenu,
  AppSelect,
  AppTableWidgetMenu,
  AppTabs,
  AppTextField,
  type AppRowMenuItem,
  type AppTabItem,
} from '@/components/ui';
import { apiFetch, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';
import { useInfiniteSlice } from '@/lib/useInfiniteSlice';

type TabKey = 'staff' | 'schedules' | 'facility' | 'attendance';
const activeTab = ref<TabKey>('staff');
const scheduleViewMode = ref<'live' | 'weekly'>('live');
const facilityViewMode = ref<'units' | 'channels' | 'identity'>('units');
const searchQuery = useHeaderSearch({
  placeholder: () => {
    if (activeTab.value === 'staff') return 'Cari nama pegawai, NIP, profesi, atau unit...';
    if (activeTab.value === 'schedules') {
      return scheduleViewMode.value === 'live'
        ? 'Cari dokter praktik hari ini, poli, atau ruangan...'
        : 'Cari jadwal mingguan, dokter, poli, atau ruangan...';
    }
    if (activeTab.value === 'facility') {
      return facilityViewMode.value === 'channels'
        ? 'Cari saluran antrean, prefix, atau kategori...'
        : 'Cari unit layanan, kode, atau lokasi...';
    }
    return 'Cari nama pegawai, shift, atau status presensi...';
  },
  enabled: () => !(activeTab.value === 'facility' && facilityViewMode.value === 'identity'),
  scopeKey: () => {
    if (activeTab.value === 'schedules') return `schedules:${scheduleViewMode.value}`;
    if (activeTab.value === 'facility') return `facility:${facilityViewMode.value}`;
    return activeTab.value;
  },
});

const hrisTabs = computed<AppTabItem[]>(() => [
  { value: 'staff', label: 'Pegawai & STR/SIP', icon: Users, count: filteredStaff.value.length },
  { value: 'schedules', label: 'Ruangan & Jadwal', icon: CalendarClock, count: filteredSchedules.value.length },
  { value: 'facility', label: 'Faskes & Saluran', icon: Building2, count: filteredUnits.value.length },
  { value: 'attendance', label: 'Presensi Harian', icon: Clock, count: filteredAttendances.value.length },
]);

function staffRowActions(s: any): AppRowMenuItem[] {
  const actions: AppRowMenuItem[] = [
    { id: 'detail', label: 'Detail', icon: Eye, onClick: () => openStaffDetail(s) },
  ];
  if (hasPermission('hris.manage')) {
    actions.push(
      { id: 'edit', label: 'Edit', icon: Pencil, onClick: () => openEditStaff(s) },
      { id: 'delete', label: 'Hapus', icon: Trash2, danger: true, onClick: () => deleteStaff(s) },
    );
  }
  return actions;
}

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
const loading = ref(false);

useHeaderWidgets(() => [
  {
    id: 'hris-staff',
    label: 'TOTAL PEGAWAI & NAKES',
    value: staff.value.length,
    meta: 'Terdaftar di faskes',
    tone: 'blue',
    icon: Users,
  },
  {
    id: 'hris-live',
    label: 'PRAKTIK HARI INI',
    value: practicingToday.value.length,
    meta: `Dari ${schedules.value.length} jadwal mingguan`,
    tone: 'mint',
    icon: CalendarClock,
  },
  {
    id: 'hris-units',
    label: 'UNIT & SALURAN',
    value: units.value.length,
    meta: `${queueChannels.value.length} saluran antrean · ${rooms.value.length} ruangan`,
    tone: 'lavender',
    icon: Building2,
  },
  {
    id: 'hris-attendance',
    label: 'LOG PRESENSI',
    value: attendances.value.length,
    meta: 'Kehadiran hari ini',
    tone: 'peach',
    icon: Clock,
  },
]);

const showStaffModal = ref(false);
const editingStaffId = ref<number | null>(null);
const detailStaff = ref<any | null>(null);

function credentialBadgeTone(status?: string | null): DetailBadgeTone {
  const s = String(status || '').toLowerCase();
  if (s === 'valid' || s === 'active') return 'teal';
  if (s === 'expiring_soon') return 'amber';
  if (s === 'expired' || s === 'revoked') return 'rose';
  return 'neutral';
}

const detailStaffProfile = computed<DetailProfile | null>(() => {
  const s = detailStaff.value;
  if (!s) return null;
  const badgeText = s.employment_type || '';
  return {
    avatarText: initialsOf(s.name || 'PG'),
    name: s.name || 'Pegawai',
    code: s.employee_code || '',
    subtitle: [s.profession, s.unit?.name].filter(Boolean).join(' • '),
    badge: badgeText,
    badgeTone: String(badgeText).toLowerCase() === 'tetap' ? 'teal' : 'blue',
  };
});

const detailStaffSections = computed<DetailSection[]>(() => {
  const s = detailStaff.value;
  if (!s) return [];
  return [
    {
      key: 'identitas',
      title: '1. Identitas & Kontak',
      tabLabel: 'Identitas & Kontak',
      rows: [
        { label: 'Kode / NIP', value: s.employee_code, mono: true, copyable: true },
        { label: 'NIK', value: s.nik, mono: true, copyable: true },
        { label: 'Nama Lengkap', value: s.name },
        { label: 'Email', value: s.email, copyable: true },
        { label: 'Telepon', value: s.phone, copyable: true },
      ],
    },
    {
      key: 'kredensial',
      title: '2. Profesi & Kredensial',
      tabLabel: 'Profesi & Kredensial',
      rows: [
        { label: 'Profesi', value: s.profession },
        { label: 'Spesialisasi', value: s.specialization || 'Umum' },
        { label: 'Unit / Poli', value: s.unit?.name },
        { label: 'Status Kepegawaian', value: s.employment_type },
        {
          label: 'Nomor STR',
          value: s.str_number,
          mono: true,
          copyable: true,
          badge: s.str_status || 'none',
          badgeTone: credentialBadgeTone(s.str_status),
        },
        {
          label: 'Nomor SIP',
          value: s.sip_number,
          mono: true,
          copyable: true,
          badge: s.sip_status || 'none',
          badgeTone: credentialBadgeTone(s.sip_status),
        },
      ],
    },
    {
      key: 'akun',
      title: '3. Akun Login SIMRS',
      tabLabel: 'Akun Login SIMRS',
      rows: [
        {
          label: 'Status Akun',
          value: s.user ? 'Terhubung' : 'Belum terhubung',
          badge: s.user ? 'Aktif' : 'Belum terikat',
          badgeTone: s.user ? 'teal' : 'neutral',
        },
        { label: 'Email Akun', value: s.user?.email, copyable: true },
        { label: 'Role', value: s.user?.role },
      ],
    },
  ];
});

function openEditStaffFromDetail() {
  const target = detailStaff.value;
  detailStaff.value = null;
  if (target) openEditStaff(target);
}
const openMenuStaffId = ref<number | null>(null);
const selectedStaffIds = ref<number[]>([]);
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
        openCreateStaff();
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
      id: 'room',
      label: 'Tambah Ruangan',
      subtitle: 'Daftarkan ruangan praktik atau tindakan',
      icon: DoorOpen,
      onClick: () => {
        showRoomModal.value = true;
      },
    },
    {
      id: 'shift',
      label: 'Tambah Master Shift',
      subtitle: 'Atur jam kerja shift pagi, siang, atau malam',
      icon: Clock,
      onClick: () => {
        showShiftModal.value = true;
      },
    },
    {
      id: 'unit',
      label: 'Tambah Unit / Poli',
      subtitle: 'Daftarkan unit pelayanan baru',
      icon: Building2,
      onClick: () => {
        showUnitModal.value = true;
      },
    },
    {
      id: 'channel',
      label: 'Tambah Saluran Antrean',
      subtitle: 'Konfigurasi prefix dan aturan antrean',
      icon: Users,
      onClick: () => {
        showChannelModal.value = true;
      },
    },
    {
      id: 'attendance',
      label: 'Catat Presensi Pegawai',
      subtitle: 'Input kehadiran harian pegawai',
      icon: CheckCircle2,
      onClick: () => {
        showAttendanceModal.value = true;
      },
    },
  ];
});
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

const staffPresetId = ref('');
const staffQuickPresets: QuickPresetItem[] = [
  { id: 'dokter_tetap', label: 'Dokter Tetap' },
  { id: 'perawat_poli', label: 'Perawat Poli' },
  { id: 'apoteker_farmasi', label: 'Apoteker Farmasi' },
];

function applyStaffPreset(item: QuickPresetItem) {
  staffPresetId.value = item.id;
  if (item.id === 'dokter_tetap') {
    staffForm.profession = 'dokter';
    staffForm.employment_type = 'tetap';
    staffForm.login_role = 'dokter';
    const u = units.value.find((x) => x.unit_type === 'poli' || x.name?.toLowerCase().includes('umum'));
    if (u) staffForm.unit_id = u.id;
  } else if (item.id === 'perawat_poli') {
    staffForm.profession = 'perawat';
    staffForm.employment_type = 'tetap';
    staffForm.login_role = 'perawat';
    const u = units.value.find((x) => x.unit_type === 'poli');
    if (u) staffForm.unit_id = u.id;
  } else if (item.id === 'apoteker_farmasi') {
    staffForm.profession = 'apoteker';
    staffForm.employment_type = 'kontrak';
    staffForm.login_role = 'farmasi';
    const u = units.value.find((x) => x.name?.toLowerCase().includes('farmasi'));
    if (u) staffForm.unit_id = u.id;
  }
}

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

const staffFilter = reactive({
  profession: '',
  employment_type: '',
  cred_status: '',
});

const scheduleFilter = reactive({
  day_of_week: '',
  unit_id: '',
});

const channelCategoryFilter = ref('');
const unitStatusFilter = ref('');

const attendanceFilter = reactive({
  status: '',
  shift_id: '',
});

const doctors = computed(() => staff.value.filter((s) => s.profession === 'dokter' && s.is_active));
const poliUnits = computed(() => units.value.filter((u) => (u.unit_type === 'poli' || u.unit_type === 'igd') && u.is_active));
const filteredStaff = computed(() => {
  const q = activeTab.value === 'staff' ? searchQuery.value.trim().toLowerCase() : '';
  return staff.value.filter((s) => {
    if (staffFilter.profession && s.profession !== staffFilter.profession) return false;
    if (staffFilter.employment_type && s.employment_type !== staffFilter.employment_type) return false;
    if (staffFilter.cred_status && s.str_status !== staffFilter.cred_status && s.sip_status !== staffFilter.cred_status) {
      return false;
    }
    if (!q) return true;
    return `${s.name} ${s.employee_code} ${s.profession} ${s.specialization || ''} ${s.email || ''} ${s.unit?.name || ''} ${s.user?.email || ''}`
      .toLowerCase()
      .includes(q);
  });
});
const filteredPracticingToday = computed(() => {
  const q =
    activeTab.value === 'schedules' && scheduleViewMode.value === 'live'
      ? searchQuery.value.trim().toLowerCase()
      : '';
  if (!q) return practicingToday.value;
  return practicingToday.value.filter((p) =>
    `${p.staff?.name || ''} ${p.unit?.name || ''} ${p.room?.name || ''} ${p.start_time || ''} ${p.end_time || ''}`
      .toLowerCase()
      .includes(q),
  );
});
const filteredSchedules = computed(() => {
  const q =
    activeTab.value === 'schedules' && scheduleViewMode.value === 'weekly'
      ? searchQuery.value.trim().toLowerCase()
      : '';
  return schedules.value.filter((sc) => {
    if (scheduleFilter.day_of_week && String(sc.day_of_week) !== scheduleFilter.day_of_week) return false;
    if (scheduleFilter.unit_id && String(sc.unit_id) !== scheduleFilter.unit_id) return false;
    if (!q) return true;
    return `${sc.staff?.name || ''} ${sc.unit?.name || ''} ${sc.room?.name || ''}`.toLowerCase().includes(q);
  });
});
const filteredChannels = computed(() => {
  const q =
    activeTab.value === 'facility' && facilityViewMode.value === 'channels'
      ? searchQuery.value.trim().toLowerCase()
      : '';
  return queueChannels.value.filter((c) => {
    if (channelCategoryFilter.value && c.category !== channelCategoryFilter.value) return false;
    if (!q) return true;
    return `${c.name} ${c.prefix} ${c.category}`.toLowerCase().includes(q);
  });
});
const filteredUnits = computed(() => {
  const q =
    activeTab.value === 'facility' && facilityViewMode.value === 'units'
      ? searchQuery.value.trim().toLowerCase()
      : '';
  return units.value.filter((u) => {
    if (unitStatusFilter.value === 'active' && !u.is_active) return false;
    if (unitStatusFilter.value === 'inactive' && u.is_active) return false;
    if (!q) return true;
    return `${u.name} ${u.code} ${u.floor_label || ''}`.toLowerCase().includes(q);
  });
});
const filteredAttendances = computed(() => {
  const q = activeTab.value === 'attendance' ? searchQuery.value.trim().toLowerCase() : '';
  return attendances.value.filter((a) => {
    if (attendanceFilter.status && a.status !== attendanceFilter.status) return false;
    if (attendanceFilter.shift_id && String(a.shift_id) !== attendanceFilter.shift_id) return false;
    if (!q) return true;
    return `${a.staff?.name || ''} ${a.shift?.name || ''} ${a.status}`.toLowerCase().includes(q);
  });
});

const staffSlice = useInfiniteSlice(filteredStaff, 20);
const scheduleSlice = useInfiniteSlice(filteredSchedules, 20);
const channelSlice = useInfiniteSlice(filteredChannels, 20);
const unitSlice = useInfiniteSlice(filteredUnits, 20);
const attendanceSlice = useInfiniteSlice(filteredAttendances, 20);

const allVisibleStaffSelected = computed(() => {
  const visible = staffSlice.visibleItems.value;
  return visible.length > 0 && visible.every((s) => selectedStaffIds.value.includes(s.id));
});

function toggleSelectStaff(id: number) {
  const idx = selectedStaffIds.value.indexOf(id);
  if (idx >= 0) selectedStaffIds.value.splice(idx, 1);
  else selectedStaffIds.value.push(id);
}

function toggleSelectAllStaff() {
  const visibleIds = staffSlice.visibleItems.value.map((s) => s.id);
  if (allVisibleStaffSelected.value) {
    selectedStaffIds.value = selectedStaffIds.value.filter((id) => !visibleIds.includes(id));
  } else {
    selectedStaffIds.value = Array.from(new Set([...selectedStaffIds.value, ...visibleIds]));
  }
}

async function bulkDeleteStaff() {
  if (selectedStaffIds.value.length === 0) return;
  const count = selectedStaffIds.value.length;
  if (!window.confirm(`Hapus ${count} data pegawai yang dipilih?`)) return;
  error.value = '';
  try {
    await apiFetch('/api/hris/staff/bulk-delete', {
      method: 'POST',
      body: JSON.stringify({ ids: selectedStaffIds.value }),
    });
    selectedStaffIds.value = [];
    notice.value = `${count} data pegawai berhasil dihapus.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function initialsOf(name: string): string {
  return (name || 'S').split(/\s+/).slice(0, 2).map((p) => p[0]?.toUpperCase() || '').join('');
}

async function loadAll() {
  loading.value = true;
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
  } finally {
    loading.value = false;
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
  } finally {
    loading.value = false;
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
  } finally {
    loading.value = false;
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
  } finally {
    loading.value = false;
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
  } finally {
    loading.value = false;
  }
}

async function toggleUnitActive(unit: any) {
  error.value = '';
  try {
    await apiFetch(`/api/hris/units/${unit.id}`, { method: 'PATCH', body: JSON.stringify({ is_active: !unit.is_active }) });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

function resetStaffForm() {
  editingStaffId.value = null;
  staffForm.employee_code = '';
  staffForm.nik = '';
  staffForm.name = '';
  staffForm.profession = 'dokter';
  staffForm.specialization = '';
  staffForm.str_number = '';
  staffForm.str_expires_at = '';
  staffForm.sip_number = '';
  staffForm.sip_expires_at = '';
  staffForm.phone = '';
  staffForm.email = '';
  staffForm.employment_type = 'tetap';
  staffForm.login_password = '';
  staffForm.create_login = false;
  if (units.value.length) staffForm.unit_id = units.value[0].id;
}

function openCreateStaff() {
  resetStaffForm();
  showStaffModal.value = true;
}

function openEditStaff(s: any) {
  openMenuStaffId.value = null;
  editingStaffId.value = s.id;
  staffForm.employee_code = s.employee_code || '';
  staffForm.nik = s.nik || '';
  staffForm.name = s.name || '';
  staffForm.profession = s.profession || 'dokter';
  staffForm.specialization = s.specialization || '';
  staffForm.unit_id = s.unit_id || '';
  staffForm.str_number = s.str_number || '';
  staffForm.str_expires_at = s.str_expires_at ? String(s.str_expires_at).slice(0, 10) : '';
  staffForm.sip_number = s.sip_number || '';
  staffForm.sip_expires_at = s.sip_expires_at ? String(s.sip_expires_at).slice(0, 10) : '';
  staffForm.phone = s.phone || '';
  staffForm.email = s.email || '';
  staffForm.employment_type = s.employment_type || 'tetap';
  staffForm.create_login = false;
  staffForm.login_password = '';
  showStaffModal.value = true;
}

function openStaffDetail(s: any) {
  openMenuStaffId.value = null;
  detailStaff.value = s;
}

function toggleStaffMenu(id: number) {
  openMenuStaffId.value = openMenuStaffId.value === id ? null : id;
}

async function deleteStaff(s: any) {
  openMenuStaffId.value = null;
  error.value = '';
  try {
    await apiFetch(`/api/hris/staff/${s.id}`, { method: 'DELETE' });
    notice.value = `Data pegawai ${s.name} dihapus.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function addStaff() {
  error.value = '';
  const payload: Record<string, any> = {
    ...staffForm,
    unit_id: staffForm.unit_id ? Number(staffForm.unit_id) : null,
    str_expires_at: staffForm.str_expires_at || null,
    sip_expires_at: staffForm.sip_expires_at || null,
  };
  try {
    if (editingStaffId.value) {
      await apiFetch(`/api/hris/staff/${editingStaffId.value}`, {
        method: 'PATCH',
        body: JSON.stringify(payload),
      });
      notice.value = 'Data pegawai berhasil diperbarui.';
    } else {
      await apiFetch('/api/hris/staff', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      notice.value = 'Data pegawai & kredensial nakes berhasil disimpan.';
    }
    resetStaffForm();
    showStaffModal.value = false;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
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
  } finally {
    loading.value = false;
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
  } finally {
    loading.value = false;
  }
}

async function removeSchedule(sched: any) {
  error.value = '';
  try {
    await apiFetch(`/api/hris/schedules/${sched.id}`, { method: 'DELETE' });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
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
  } finally {
    loading.value = false;
  }
}

async function checkOutStaff(att: any) {
  error.value = '';
  try {
    await apiFetch(`/api/hris/attendances/${att.id}/check-out`, { method: 'POST' });
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

function closeRowMenus(e: MouseEvent) {
  const target = e.target as HTMLElement | null;
  if (!target?.closest('.row-menu-wrap')) {
    openMenuStaffId.value = null;
  }
}

onMounted(() => {
  loadAll();
  document.addEventListener('click', closeRowMenus);
});

onUnmounted(() => {
  document.removeEventListener('click', closeRowMenus);
});
</script>

<template>
  <section class="stack">
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <!-- Segmented Tabs (Search & Tambah di AppHeader, Reload di Header Tabel) -->
    <div class="toolbar-row">
      <AppTabs v-model="activeTab" :items="hrisTabs" aria-label="Tab HRIS & Penjadwalan" />
    </div>

    <!-- TAB 1: PEGAWAI & NAKES -->
    <AppDataTable
      v-if="activeTab === 'staff'"
      title="Daftar Pegawai & Kredensial Klinis"
      :badge="`${filteredStaff.length} Pegawai`"
      :is-empty="staffSlice.visibleItems.value.length === 0"
      empty-text="Tidak ada data pegawai yang cocok dengan filter."
      :shown-count="staffSlice.shownCount.value"
      :total-count="staffSlice.totalCount.value"
      :has-more="staffSlice.hasMore.value"
      item-label="pegawai"
      :set-sentinel="(el) => (staffSlice.sentinelRef.value = el)"
    >
      <template v-if="selectedStaffIds.length > 0 && hasPermission('hris.manage')" #head-actions>
        <AppButton variant="danger" size="sm" @click="bulkDeleteStaff">
          <Trash2 :size="13" />
          <span>Hapus Terpilih ({{ selectedStaffIds.length }})</span>
        </AppButton>
        <AppButton variant="secondary" size="sm" @click="selectedStaffIds = []">Batal</AppButton>
      </template>

      <template #filters>
        <AppFilterBar
          :has-active="Boolean(staffFilter.profession || staffFilter.employment_type || staffFilter.cred_status)"
          :loading="loading"
          @reset="staffFilter.profession = ''; staffFilter.employment_type = ''; staffFilter.cred_status = ''"
          @reload="loadAll"
        >
          <AppSelect
            v-model="staffFilter.profession"
            variant="filter"
            prefix-label="Profesi"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'dokter', label: 'Dokter' },
              { value: 'perawat', label: 'Perawat' },
              { value: 'apoteker', label: 'Apoteker' },
              { value: 'kasir', label: 'Kasir' },
              { value: 'gudang', label: 'Gudang' },
              { value: 'admin', label: 'Admin' },
            ]"
          />
          <AppSelect
            v-model="staffFilter.employment_type"
            variant="filter"
            prefix-label="Status"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'tetap', label: 'Tetap' },
              { value: 'kontrak', label: 'Kontrak' },
              { value: 'mitra', label: 'Mitra' },
              { value: 'paruh_waktu', label: 'Paruh Waktu' },
            ]"
          />
          <AppSelect
            v-model="staffFilter.cred_status"
            variant="filter"
            prefix-label="STR/SIP"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'valid', label: 'Valid' },
              { value: 'expiring_soon', label: 'Segera Habis' },
              { value: 'expired', label: 'Kedaluwarsa' },
            ]"
          />
        </AppFilterBar>
      </template>

      <template #head>
        <tr>
          <th v-if="hasPermission('hris.manage')" style="width:40px">
            <input
              type="checkbox"
              :checked="allVisibleStaffSelected"
              aria-label="Pilih semua pegawai"
              style="accent-color:var(--brand-navy);width:14px;height:14px;cursor:pointer"
              @change="toggleSelectAllStaff"
            />
          </th>
          <th>Pegawai</th><th>Profesi &amp; Unit</th><th>STR / SIP</th><th>Akun SIMRS</th><th>Status</th><th style="width:64px">Aksi</th>
        </tr>
      </template>

      <template #body>
        <tr v-for="(s, idx) in staffSlice.visibleItems.value" :key="s.id">
          <td v-if="hasPermission('hris.manage')">
            <input
              type="checkbox"
              :checked="selectedStaffIds.includes(s.id)"
              :aria-label="`Pilih ${s.name}`"
              style="accent-color:var(--brand-navy);width:14px;height:14px;cursor:pointer"
              @change="toggleSelectStaff(s.id)"
            />
          </td>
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
          <td>
            <AppRowMenu :items="staffRowActions(s)" title="Aksi Pegawai" aria-label="Aksi Pegawai" />
          </td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="(s, idx) in staffSlice.visibleItems.value" :key="`m-${s.id}`" class="m-card">
          <div class="m-card-head">
            <div class="m-card-person">
              <input
                v-if="hasPermission('hris.manage')"
                type="checkbox"
                :checked="selectedStaffIds.includes(s.id)"
                :aria-label="`Pilih ${s.name}`"
                style="accent-color:var(--brand-navy);width:15px;height:15px;flex:0 0 auto;cursor:pointer"
                @change="toggleSelectStaff(s.id)"
              />
              <span class="avatar-circle" :data-tone="tones[idx % tones.length]">{{ initialsOf(s.name) }}</span>
              <div>
                <strong>{{ s.name }}</strong>
                <span class="sub mono-num">{{ s.employee_code }}</span>
              </div>
            </div>
            <div style="display:flex;align-items:center;gap:6px">
              <span class="pill-badge" data-tone="blue">{{ s.employment_type }}</span>
              <AppRowMenu :items="staffRowActions(s)" title="Aksi Pegawai" aria-label="Aksi Pegawai" />
            </div>
          </div>
          <div class="m-card-sub">{{ s.specialization || s.profession }} · {{ s.unit?.name || '-' }}</div>
          <div class="m-card-rows">
            <div class="m-card-row">
              <span class="mono-num">STR: {{ s.str_number || '-' }}</span>
              <span
                v-if="s.str_status !== 'none'"
                class="m-card-state"
                :class="s.str_status === 'valid' ? 'is-ok' : (s.str_status === 'expiring_soon' ? 'is-warn' : 'is-bad')"
              >
                {{ s.str_status === 'valid' ? '● Valid' : (s.str_status === 'expiring_soon' ? '▲ Expiring Soon' : '● Expired') }}
              </span>
            </div>
            <div class="m-card-row">
              <span class="mono-num">SIP: {{ s.sip_number || '-' }}</span>
              <span
                v-if="s.sip_status !== 'none'"
                class="m-card-state"
                :class="s.sip_status === 'valid' ? 'is-ok' : (s.sip_status === 'expiring_soon' ? 'is-warn' : 'is-bad')"
              >
                {{ s.sip_status === 'valid' ? '● Valid' : (s.sip_status === 'expiring_soon' ? '▲ Expiring Soon' : '● Expired') }}
              </span>
            </div>
          </div>
          <div class="m-card-state" :class="s.user ? 'is-ok' : 'is-warn'">
            {{ s.user ? `● Terhubung (${s.user.email})` : '▲ Belum Terhubung' }}
          </div>
        </article>
      </template>
    </AppDataTable>

    <!-- TAB 2: RUANGAN, SHIFT & JADWAL DOKTER (1 Tabel Tunggal dengan Mode Switcher) -->
    <AppDataTable
      v-else-if="activeTab === 'schedules' && scheduleViewMode === 'live'"
      title="Dokter Praktik Hari Ini & Kuota Live"
      :badge="`${filteredPracticingToday.length} Sesi`"
      :is-empty="filteredPracticingToday.length === 0"
      empty-text="Belum ada sesi praktik dokter yang cocok atau aktif hari ini."
      :shown-count="filteredPracticingToday.length"
      :total-count="practicingToday.length"
      item-label="sesi praktik hari ini"
    >
      <template #head-actions>
        <div class="tbl-mode-pills" role="tablist">
          <button
            type="button"
            class="tbl-mode-pill"
            :class="{ active: scheduleViewMode === 'live' }"
            @click="scheduleViewMode = 'live'"
          >
            Kuota Live Hari Ini ({{ filteredPracticingToday.length }})
          </button>
          <button
            type="button"
            class="tbl-mode-pill"
            :class="{ active: scheduleViewMode === 'weekly' }"
            @click="scheduleViewMode = 'weekly'"
          >
            Jadwal Mingguan ({{ filteredSchedules.length }})
          </button>
        </div>
      </template>

      <template #filters>
        <div class="tbl-filter-bar">
          <span class="sub" style="margin:0">Menampilkan kuota reservasi &amp; kiosk aktif untuk praktik hari ini.</span>
          <div class="tbl-filter-right">
            <button type="button" class="tbl-reload-btn" :disabled="loading" title="Muat ulang data" @click="loadAll">
              <RefreshCw :size="13" :class="{ 'spin-icon': loading }" />
              <span>Muat Ulang</span>
            </button>
            <AppTableWidgetMenu />
          </div>
        </div>
      </template>

      <template #head>
        <tr><th>Dokter &amp; Poli</th><th>Ruangan &amp; Jam</th><th>Kuota Reservasi</th><th>Kuota Kiosk</th><th>Expired Dialihkan</th></tr>
      </template>

      <template #body>
        <tr v-for="p in filteredPracticingToday" :key="p.id">
          <td><strong>{{ p.staff?.name }}</strong><div class="sub">{{ p.unit?.name }} · SIP: {{ p.staff?.sip_status }}</div></td>
          <td>{{ p.room?.name || '-' }}<div class="sub mono-num">{{ p.start_time }} - {{ p.end_time }}</div></td>
          <td class="mono-num">{{ p.available_reservation_slots }} / {{ p.reservation_quota }}</td>
          <td><span class="pill-badge" :data-tone="p.available_walkin_slots > 0 ? 'mint' : 'pink'">{{ p.available_walkin_slots }} / {{ p.walkin_quota }}</span></td>
          <td>{{ p.expired_released_slots }} slot</td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="p in filteredPracticingToday" :key="`mp-${p.id}`" class="m-card">
          <div class="m-card-head">
            <div>
              <strong>{{ p.staff?.name }}</strong>
              <span class="m-card-sub">{{ p.unit?.name }} · {{ p.room?.name || '-' }}</span>
            </div>
            <span class="pill-badge" :data-tone="p.available_walkin_slots > 0 ? 'mint' : 'pink'">Kiosk {{ p.available_walkin_slots }}/{{ p.walkin_quota }}</span>
          </div>
          <div class="m-card-rows">
            <div class="m-card-row"><span>Jam Praktik</span><strong class="mono-num">{{ p.start_time }} - {{ p.end_time }}</strong></div>
            <div class="m-card-row"><span>Kuota Reservasi</span><strong class="mono-num">{{ p.available_reservation_slots }} / {{ p.reservation_quota }}</strong></div>
          </div>
        </article>
      </template>
    </AppDataTable>

    <AppDataTable
      v-else-if="activeTab === 'schedules'"
      title="Semua Jadwal Praktik & Ruangan"
      :badge="`${filteredSchedules.length} Jadwal`"
      :is-empty="scheduleSlice.visibleItems.value.length === 0"
      empty-text="Tidak ada jadwal praktik yang cocok dengan filter."
      :shown-count="scheduleSlice.shownCount.value"
      :total-count="scheduleSlice.totalCount.value"
      :has-more="scheduleSlice.hasMore.value"
      item-label="jadwal"
      :set-sentinel="(el) => (scheduleSlice.sentinelRef.value = el)"
    >
      <template #head-actions>
        <div class="tbl-mode-pills" role="tablist">
          <button
            type="button"
            class="tbl-mode-pill"
            :class="{ active: scheduleViewMode === 'live' }"
            @click="scheduleViewMode = 'live'"
          >
            Kuota Live Hari Ini ({{ filteredPracticingToday.length }})
          </button>
          <button
            type="button"
            class="tbl-mode-pill"
            :class="{ active: scheduleViewMode === 'weekly' }"
            @click="scheduleViewMode = 'weekly'"
          >
            Jadwal Mingguan ({{ filteredSchedules.length }})
          </button>
        </div>
      </template>

      <template #filters>
        <AppFilterBar
          :has-active="Boolean(scheduleFilter.day_of_week || scheduleFilter.unit_id)"
          :loading="loading"
          @reset="scheduleFilter.day_of_week = ''; scheduleFilter.unit_id = ''"
          @reload="loadAll"
        >
          <AppSelect
            v-model="scheduleFilter.day_of_week"
            variant="filter"
            prefix-label="Hari"
            :options="[
              { value: '', label: 'Semua' },
              ...Object.entries(dayNames).map(([day, label]) => ({ value: String(day), label })),
            ]"
          />
          <AppSelect
            v-model="scheduleFilter.unit_id"
            variant="filter"
            prefix-label="Unit / Poli"
            :options="[
              { value: '', label: 'Semua' },
              ...poliUnits.map((u) => ({ value: String(u.id), label: u.name })),
            ]"
          />
        </AppFilterBar>
      </template>

      <template #head>
        <tr><th>Hari &amp; Jam</th><th>Ruangan</th><th>Dokter</th><th>Poli</th><th>Kuota (Res / Kiosk)</th><th>Tenggang</th><th>Aksi</th></tr>
      </template>

      <template #body>
        <tr v-for="sc in scheduleSlice.visibleItems.value" :key="sc.id">
          <td><strong>{{ dayNames[sc.day_of_week] }}</strong><div class="sub mono-num">{{ sc.start_time }} - {{ sc.end_time }}</div></td>
          <td><span class="pill-badge" data-tone="mint">{{ sc.room?.name || '-' }}</span></td>
          <td>{{ sc.staff?.name }}</td>
          <td>{{ sc.unit?.name }}</td>
          <td class="mono-num">{{ sc.reservation_quota }} / {{ sc.walkin_quota }}</td>
          <td>{{ sc.reservation_grace_minutes }} mnt</td>
          <td><AppButton v-if="hasPermission('hris.manage')" variant="danger" size="sm" @click="removeSchedule(sc)">Hapus</AppButton></td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="sc in scheduleSlice.visibleItems.value" :key="`msc-${sc.id}`" class="m-card">
          <div class="m-card-head">
            <div>
              <strong>{{ sc.staff?.name }}</strong>
              <span class="m-card-sub">{{ dayNames[sc.day_of_week] }} · {{ sc.start_time }} - {{ sc.end_time }}</span>
            </div>
            <span class="pill-badge" data-tone="mint">{{ sc.room?.name || '-' }}</span>
          </div>
          <div class="m-card-rows">
            <div class="m-card-row"><span>Poli</span><span>{{ sc.unit?.name }}</span></div>
            <div class="m-card-row"><span>Kuota (Res / Kiosk)</span><span class="mono-num">{{ sc.reservation_quota }} / {{ sc.walkin_quota }}</span></div>
          </div>
          <div v-if="hasPermission('hris.manage')" class="m-card-actions">
            <AppButton variant="danger" size="sm" @click="removeSchedule(sc)">Hapus Jadwal</AppButton>
          </div>
        </article>
      </template>
    </AppDataTable>

    <!-- TAB 3: FASKES, UNIT & SALURAN ANTREAN (1 Fokus per Layar) -->
    <AppDataTable
      v-else-if="activeTab === 'facility' && facilityViewMode === 'units'"
      title="Daftar Unit Layanan"
      :badge="`${filteredUnits.length} Unit`"
      :is-empty="unitSlice.visibleItems.value.length === 0"
      empty-text="Tidak ada unit layanan yang cocok."
      :shown-count="unitSlice.shownCount.value"
      :total-count="unitSlice.totalCount.value"
      :has-more="unitSlice.hasMore.value"
      item-label="unit"
      :set-sentinel="(el) => (unitSlice.sentinelRef.value = el)"
    >
      <template #head-actions>
        <div class="tbl-mode-pills" role="tablist">
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'units' }" @click="facilityViewMode = 'units'">
            Unit Layanan ({{ filteredUnits.length }})
          </button>
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'channels' }" @click="facilityViewMode = 'channels'">
            Saluran Antrean ({{ filteredChannels.length }})
          </button>
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'identity' }" @click="facilityViewMode = 'identity'">
            Identitas Faskes
          </button>
        </div>
      </template>

      <template #filters>
        <AppFilterBar
          :has-active="Boolean(unitStatusFilter)"
          :loading="loading"
          @reset="unitStatusFilter = ''"
          @reload="loadAll"
        >
          <AppSelect
            v-model="unitStatusFilter"
            variant="filter"
            prefix-label="Status"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'active', label: 'Aktif' },
              { value: 'inactive', label: 'Nonaktif' },
            ]"
          />
        </AppFilterBar>
      </template>

      <template #head>
        <tr><th>Kode</th><th>Nama</th><th>Prefix</th><th>Lokasi</th><th>Status</th><th>Aksi</th></tr>
      </template>

      <template #body>
        <tr v-for="u in unitSlice.visibleItems.value" :key="u.id">
          <td><code>{{ u.code }}</code></td>
          <td><strong>{{ u.name }}</strong></td>
          <td class="mono-num">{{ u.queue_prefix }}</td>
          <td>{{ u.floor_label }}</td>
          <td><span class="pill-badge" :data-tone="u.is_active ? 'mint' : 'pink'">{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
          <td><AppButton v-if="hasPermission('hris.manage')" variant="secondary" size="sm" @click="toggleUnitActive(u)">{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</AppButton></td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="u in unitSlice.visibleItems.value" :key="`mu-${u.id}`" class="m-card">
          <div class="m-card-head">
            <div>
              <strong>{{ u.name }}</strong>
              <span class="m-card-sub"><code>{{ u.code }}</code> · Prefix {{ u.queue_prefix }}</span>
            </div>
            <span class="pill-badge" :data-tone="u.is_active ? 'mint' : 'pink'">{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</span>
          </div>
          <div class="m-card-sub">{{ u.floor_label }}</div>
          <div v-if="hasPermission('hris.manage')" class="m-card-actions">
            <AppButton variant="secondary" size="sm" @click="toggleUnitActive(u)">{{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</AppButton>
          </div>
        </article>
      </template>
    </AppDataTable>

    <AppDataTable
      v-else-if="activeTab === 'facility' && facilityViewMode === 'channels'"
      title="Saluran Antrean"
      :badge="`${filteredChannels.length} Saluran`"
      :is-empty="channelSlice.visibleItems.value.length === 0"
      empty-text="Tidak ada saluran antrean yang cocok."
      :shown-count="channelSlice.shownCount.value"
      :total-count="channelSlice.totalCount.value"
      :has-more="channelSlice.hasMore.value"
      item-label="saluran"
      :set-sentinel="(el) => (channelSlice.sentinelRef.value = el)"
    >
      <template #head-actions>
        <div class="tbl-mode-pills" role="tablist">
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'units' }" @click="facilityViewMode = 'units'">
            Unit Layanan ({{ filteredUnits.length }})
          </button>
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'channels' }" @click="facilityViewMode = 'channels'">
            Saluran Antrean ({{ filteredChannels.length }})
          </button>
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'identity' }" @click="facilityViewMode = 'identity'">
            Identitas Faskes
          </button>
        </div>
      </template>

      <template #filters>
        <AppFilterBar
          :has-active="Boolean(channelCategoryFilter)"
          :loading="loading"
          @reset="channelCategoryFilter = ''"
          @reload="loadAll"
        >
          <AppSelect
            v-model="channelCategoryFilter"
            variant="filter"
            prefix-label="Kategori"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'general', label: 'General' },
              { value: 'consultation', label: 'Consultation' },
              { value: 'supporting', label: 'Supporting' },
            ]"
          />
        </AppFilterBar>
      </template>

      <template #head>
        <tr><th>Prefix &amp; Nama</th><th>Kategori</th><th>Aturan</th></tr>
      </template>

      <template #body>
        <tr v-for="c in channelSlice.visibleItems.value" :key="c.id">
          <td><code>{{ c.prefix }}</code> · <strong>{{ c.name }}</strong></td>
          <td><span class="pill-badge" :data-tone="c.category === 'general' ? 'yellow' : (c.category === 'consultation' ? 'blue' : 'mint')">{{ c.category }}</span></td>
          <td class="sub">{{ c.requires_identity ? 'Wajib RM/NIK' : 'Bebas' }} · {{ c.requires_doctor_schedule ? 'Wajib Jadwal' : 'Non-Jadwal' }}</td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="c in channelSlice.visibleItems.value" :key="`mc-${c.id}`" class="m-card">
          <div class="m-card-head">
            <div><code>{{ c.prefix }}</code> · <strong>{{ c.name }}</strong></div>
            <span class="pill-badge" :data-tone="c.category === 'general' ? 'yellow' : (c.category === 'consultation' ? 'blue' : 'mint')">{{ c.category }}</span>
          </div>
          <div class="m-card-sub">{{ c.requires_identity ? 'Wajib RM/NIK' : 'Bebas' }} · {{ c.requires_doctor_schedule ? 'Wajib Jadwal' : 'Non-Jadwal' }}</div>
        </article>
      </template>
    </AppDataTable>

    <div v-else-if="activeTab === 'facility'" class="card tbl-card">
      <div class="tbl-card-head">
        <div class="tbl-card-head-left">
          <h3>Identitas Faskes &amp; Kebijakan Klinis</h3>
        </div>
        <div class="tbl-mode-pills" role="tablist">
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'units' }" @click="facilityViewMode = 'units'">
            Unit Layanan ({{ filteredUnits.length }})
          </button>
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'channels' }" @click="facilityViewMode = 'channels'">
            Saluran Antrean ({{ filteredChannels.length }})
          </button>
          <button type="button" class="tbl-mode-pill" :class="{ active: facilityViewMode === 'identity' }" @click="facilityViewMode = 'identity'">
            Identitas Faskes
          </button>
        </div>
      </div>

      <form v-if="hasPermission('hris.manage')" class="card form-stack" style="border-radius:0 0 6px 6px;border-top:0" @submit.prevent="saveFacility">
        <div class="card-head">
          <span class="sub" style="margin:0">Identitas instansi &amp; kebijakan klinis untuk header cetak.</span>
          <span class="pill-badge" data-tone="blue"><ShieldCheck :size="12" /> Header Cetak</span>
        </div>
        <AppInput
          v-model.trim="facilityForm.facility_name"
          variant="inset"
          label="Nama Resmi Faskes *"
          placeholder="RS Harapan Sehat"
          required
        />
        <AppInput
          v-model.trim="facilityForm.facility_address"
          type="textarea"
          variant="inset"
          label="Alamat"
          placeholder="Jl. Kesehatan No. ..."
          :rows="2"
        />
        <div class="form-grid">
          <AppInput
            v-model.trim="facilityForm.facility_phone"
            variant="inset"
            label="Telepon"
            placeholder="021-..."
          />
          <AppInput
            v-model="facilityForm.facility_timezone"
            variant="inset"
            label="Zona Waktu"
            :options="[
              { value: 'WIB', label: 'WIB' },
              { value: 'WITA', label: 'WITA' },
              { value: 'WIT', label: 'WIT' },
            ]"
          />
        </div>
        <AppInput
          v-model.trim="facilityForm.receipt_footer"
          variant="inset"
          label="Catatan Footer Struk/Kwitansi"
          placeholder="Semoga lekas sembuh · Simpan bukti ini sebagai arsip resmi"
        />
        <AppCheckbox
          v-model="facilityForm.require_initial_assessment_before_soap"
          label="Wajibkan Asesmen Awal (Perawat) sebelum Dokter finalisasi SOAP"
        />
        <div style="display:flex;justify-content:flex-start;padding-top:4px">
          <AppButton type="submit" variant="save">Simpan Pengaturan Faskes</AppButton>
        </div>
      </form>
    </div>

    <!-- TAB 4: PRESENSI HARIAN -->
    <AppDataTable
      v-else
      title="Log Presensi Pegawai Hari Ini"
      :badge="`${filteredAttendances.length} Presensi`"
      :is-empty="attendanceSlice.visibleItems.value.length === 0"
      empty-text="Belum ada catatan presensi yang cocok."
      :shown-count="attendanceSlice.shownCount.value"
      :total-count="attendanceSlice.totalCount.value"
      :has-more="attendanceSlice.hasMore.value"
      item-label="presensi"
      :set-sentinel="(el) => (attendanceSlice.sentinelRef.value = el)"
    >
      <template #filters>
        <AppFilterBar
          :has-active="Boolean(attendanceFilter.status || attendanceFilter.shift_id)"
          :loading="loading"
          @reset="attendanceFilter.status = ''; attendanceFilter.shift_id = ''"
          @reload="loadAll"
        >
          <AppSelect
            v-model="attendanceFilter.status"
            variant="filter"
            prefix-label="Status"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'present', label: 'Hadir' },
              { value: 'late', label: 'Terlambat' },
              { value: 'leave', label: 'Izin / Cuti' },
              { value: 'sick', label: 'Sakit' },
              { value: 'off', label: 'Libur' },
            ]"
          />
          <AppSelect
            v-model="attendanceFilter.shift_id"
            variant="filter"
            prefix-label="Shift"
            :options="[
              { value: '', label: 'Semua' },
              ...shifts.map((sh) => ({ value: String(sh.id), label: sh.name })),
            ]"
          />
        </AppFilterBar>
      </template>

      <template #head>
        <tr><th>Pegawai</th><th>Shift</th><th>Check-In</th><th>Check-Out</th><th>Status</th><th>Aksi</th></tr>
      </template>

      <template #body>
        <tr v-for="a in attendanceSlice.visibleItems.value" :key="a.id">
          <td><strong>{{ a.staff?.name }}</strong><div class="sub">{{ a.staff?.unit?.name || '-' }}</div></td>
          <td>{{ a.shift?.name || '-' }}</td>
          <td class="mono-num">{{ a.check_in_at ? new Date(a.check_in_at).toLocaleTimeString('id-ID') : '-' }}</td>
          <td class="mono-num">{{ a.check_out_at ? new Date(a.check_out_at).toLocaleTimeString('id-ID') : '-' }}</td>
          <td><span class="pill-badge" :data-tone="a.status === 'present' ? 'mint' : 'yellow'">{{ a.status }}</span></td>
          <td><AppButton v-if="!a.check_out_at && a.check_in_at && hasPermission('hris.manage')" variant="secondary" size="sm" @click="checkOutStaff(a)">Check-Out</AppButton></td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="a in attendanceSlice.visibleItems.value" :key="`ma-${a.id}`" class="m-card">
          <div class="m-card-head">
            <div>
              <strong>{{ a.staff?.name }}</strong>
              <span class="m-card-sub">{{ a.staff?.unit?.name || '-' }} · {{ a.shift?.name || '-' }}</span>
            </div>
            <span class="pill-badge" :data-tone="a.status === 'present' ? 'mint' : 'yellow'">{{ a.status }}</span>
          </div>
          <div class="m-card-rows">
            <div class="m-card-row"><span>Check-In</span><span class="mono-num">{{ a.check_in_at ? new Date(a.check_in_at).toLocaleTimeString('id-ID') : '-' }}</span></div>
            <div class="m-card-row"><span>Check-Out</span><span class="mono-num">{{ a.check_out_at ? new Date(a.check_out_at).toLocaleTimeString('id-ID') : '-' }}</span></div>
          </div>
          <div v-if="!a.check_out_at && a.check_in_at && hasPermission('hris.manage')" class="m-card-actions">
            <AppButton variant="secondary" size="sm" @click="checkOutStaff(a)">Check-Out</AppButton>
          </div>
        </article>
      </template>
    </AppDataTable>

    <AppDetailModal
      :open="Boolean(detailStaff)"
      :title="`Detail Pegawai: ${detailStaff?.name || ''}`"
      variant="D3"
      :profile="detailStaffProfile"
      :sections="detailStaffSections"
      action-label="Edit Pegawai"
      :show-action="hasPermission('hris.manage')"
      @close="detailStaff = null"
      @action="openEditStaffFromDetail"
    />

    <!-- MODALS -->
    <AppFormModal
      :open="showStaffModal"
      :title="editingStaffId ? 'Edit Data Pegawai & Nakes' : 'Registrasi Pegawai & Nakes'"
      submit-label="Simpan Pegawai"
      @close="showStaffModal = false"
      @submit="addStaff"
    >
      <AppQuickPresets
        v-if="!editingStaffId"
        :items="staffQuickPresets"
        :active-id="staffPresetId"
        @select="applyStaffPreset"
      />

      <AppFormSection title="1. Identitas & Kontak Pegawai">
        <AppTextField v-model.trim="staffForm.employee_code" label="Kode / NIP *" placeholder="DR-003" required />
        <AppTextField v-model.trim="staffForm.name" label="Nama Lengkap *" placeholder="dr. Nama Lengkap, Sp..." required />
        <AppTextField v-model.trim="staffForm.nik" label="NIK" placeholder="16 digit NIK" />
        <AppTextField v-model.trim="staffForm.email" type="email" label="Email" placeholder="nakes@rs.id" />
      </AppFormSection>

      <AppFormSection title="2. Profesi, Unit & Kredensial (STR/SIP)">
        <AppSelect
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
        <AppTextField v-model.trim="staffForm.specialization" label="Spesialisasi" placeholder="Poli Umum / Penyakit Dalam" />
        <AppSelect
          v-model="staffForm.unit_id"
          label="Unit Penempatan"
          searchable
          :options="units.map((u) => ({ value: u.id, label: u.name, subtitle: u.unit_type }))"
        />
        <AppSelect
          v-model="staffForm.employment_type"
          label="Status Kepegawaian"
          :options="[
            { value: 'tetap', label: 'Tetap' },
            { value: 'kontrak', label: 'Kontrak' },
            { value: 'mitra', label: 'Dokter Mitra' },
            { value: 'paruh_waktu', label: 'Paruh Waktu' },
          ]"
        />
        <AppTextField v-model.trim="staffForm.str_number" label="Nomor STR" placeholder="No. Registrasi Nakes" />
        <AppTextField v-model="staffForm.str_expires_at" type="date" label="Berlaku STR s/d" />
        <AppTextField v-model.trim="staffForm.sip_number" label="Nomor SIP" placeholder="No. Izin Praktik" />
        <AppTextField v-model="staffForm.sip_expires_at" type="date" label="Berlaku SIP s/d" />
      </AppFormSection>

      <AppFormSection
        v-model:enabled="staffForm.create_login"
        mode="switch"
        title="3. Akun Login RBAC SIMRS (Opsional)"
        subtitle="Buat & ikat akun login SIMRS sekaligus"
      >
        <AppTextField v-model="staffForm.login_password" type="password" show-password-toggle :clearable="false" minlength="8" label="Password Akun (min 8) *" placeholder="Minimal 8 karakter" required />
        <AppSelect
          v-model="staffForm.login_role"
          label="Peran RBAC"
          :options="Object.entries(roles).map(([key, info]) => ({ value: key, label: info.label }))"
        />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal
      :open="showScheduleModal"
      title="Atur Jadwal Praktik Dokter"
      submit-label="Simpan Jadwal"
      @close="showScheduleModal = false"
      @submit="addSchedule"
    >
      <AppFormSection title="1. Dokter, Poli & Ruangan Praktik">
        <AppSelect
          v-model="scheduleForm.staff_id"
          label="Dokter *"
          searchable
          :options="doctors.map((d) => ({ value: d.id, label: d.name, subtitle: d.specialization || 'Dokter' }))"
        />
        <AppSelect
          v-model="scheduleForm.unit_id"
          label="Poli / Unit *"
          :options="poliUnits.map((u) => ({ value: u.id, label: u.name }))"
        />
        <AppSelect
          v-model="scheduleForm.room_id"
          label="Ruangan Praktik"
          searchable
          :options="rooms.map((r) => ({ value: r.id, label: r.name, subtitle: r.floor_label }))"
        />
      </AppFormSection>

      <AppFormSection title="2. Hari, Jam Praktik & Kuota">
        <AppSelect
          v-model="scheduleForm.day_of_week"
          label="Hari Praktik"
          :options="Object.entries(dayNames).map(([num, label]) => ({ value: Number(num), label }))"
        />
        <AppTextField v-model="scheduleForm.start_time" type="time" label="Jam Mulai *" required />
        <AppTextField v-model="scheduleForm.end_time" type="time" label="Jam Selesai *" required />
        <AppTextField v-model.number="scheduleForm.reservation_quota" type="number" min="0" unit="pasien" :quick-values="[10, 20, 30]" label="Kuota Reservasi" required />
        <AppTextField v-model.number="scheduleForm.walkin_quota" type="number" min="0" unit="antrean" :quick-values="[10, 20, 30]" label="Kuota Antrian Kiosk" required />
        <AppTextField v-model.number="scheduleForm.reservation_grace_minutes" type="number" min="5" step="5" unit="menit" :quick-values="[{ value: 15, label: '15m' }, { value: 30, label: '30m' }, { value: 45, label: '45m' }]" label="Masa Tenggang Reservasi" required />
      </AppFormSection>
    </AppFormModal>

    <AppModal :open="showRoomModal" title="Tambah Ruangan Praktik" @close="showRoomModal = false">
      <form id="hris-room-form" class="form-stack" @submit.prevent="addRoom">
        <AppTextField v-model.trim="roomForm.code" label="Kode Ruang" placeholder="R-103" required />
        <AppTextField v-model.trim="roomForm.name" label="Nama Ruangan" placeholder="Ruang Konsultasi 3" required />
        <AppTextField v-model.trim="roomForm.floor_label" label="Lokasi Lantai" placeholder="Lantai 1" required />
        <AppSelect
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
        <AppTextField v-model.trim="shiftForm.code" label="Kode Shift" placeholder="SH-PG" required />
        <AppTextField v-model.trim="shiftForm.name" label="Nama Shift" placeholder="Shift Pagi" required />
        <AppTextField v-model="shiftForm.start_time" type="time" label="Jam Mulai" required />
        <AppTextField v-model="shiftForm.end_time" type="time" label="Jam Selesai" required />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showShiftModal = false">Batal</button>
        <button type="submit" form="hris-shift-form" class="btn-primary">Simpan Shift</button>
      </template>
    </AppModal>

    <AppModal :open="showChannelModal" title="Tambah Saluran Antrean" @close="showChannelModal = false">
      <form id="hris-channel-form" class="form-stack" @submit.prevent="addChannel">
        <AppTextField v-model.trim="channelForm.code" label="Kode Saluran" placeholder="LAB" required />
        <AppTextField v-model.trim="channelForm.name" label="Nama Layanan" placeholder="Laboratorium" required />
        <AppSelect
          v-model="channelForm.category"
          label="Kategori Saluran"
          :options="[
            { value: 'general', label: 'Umum (Seperti Bank)' },
            { value: 'consultation', label: 'Konsultasi Dokter' },
            { value: 'supporting', label: 'Penunjang' },
          ]"
        />
        <AppTextField v-model.trim="channelForm.prefix" label="Prefix Nomor" placeholder="L" required />
        <AppSelect
          v-model="channelForm.unit_id"
          label="Unit Layanan"
          :options="units.map((u) => ({ value: u.id, label: u.name }))"
        />
        <AppCheckbox v-model="channelForm.requires_identity" label="Wajib verifikasi NIK / No. RM / BPJS di Kiosk" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showChannelModal = false">Batal</button>
        <button type="submit" form="hris-channel-form" class="btn-primary">Simpan Saluran</button>
      </template>
    </AppModal>

    <AppModal :open="showUnitModal" title="Tambah Unit Layanan" @close="showUnitModal = false">
      <form id="hris-unit-form" class="form-stack" @submit.prevent="addUnit">
        <AppTextField v-model.trim="unitForm.code" label="Kode Unit" placeholder="POLI-GIGI" required />
        <AppTextField v-model.trim="unitForm.name" label="Nama Unit" placeholder="Poli Gigi" required />
        <AppSelect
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
        <AppTextField v-model.trim="unitForm.queue_prefix" label="Prefix" placeholder="G" required />
        <AppTextField v-model.trim="unitForm.floor_label" label="Lokasi Lantai" placeholder="Lantai 1" required />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showUnitModal = false">Batal</button>
        <button type="submit" form="hris-unit-form" class="btn-primary">Simpan Unit</button>
      </template>
    </AppModal>

    <AppModal :open="showAttendanceModal" title="Catat Presensi Pegawai" @close="showAttendanceModal = false">
      <form id="hris-att-form" class="form-stack" @submit.prevent="checkInStaff">
        <AppSelect
          v-model="attendanceForm.staff_id"
          label="Pegawai"
          searchable
          :options="staff.map((s) => ({ value: s.id, label: `${s.employee_code} — ${s.name}`, subtitle: s.profession }))"
        />
        <AppSelect
          v-model="attendanceForm.shift_id"
          label="Shift"
          :options="shifts.map((sh) => ({ value: sh.id, label: sh.name, subtitle: `${sh.start_time}-${sh.end_time}` }))"
        />
        <AppSelect
          v-model="attendanceForm.status"
          label="Status Kehadiran"
          :options="[
            { value: 'present', label: 'Hadir' },
            { value: 'late', label: 'Terlambat' },
            { value: 'leave', label: 'Izin / Cuti' },
            { value: 'sick', label: 'Sakit' },
          ]"
        />
        <AppTextField v-model.trim="attendanceForm.note" label="Catatan (Opsional)" placeholder="Keterangan presensi..." />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showAttendanceModal = false">Batal</button>
        <button type="submit" form="hris-att-form" class="btn-primary">Catat Presensi</button>
      </template>
    </AppModal>
  </section>
</template>
