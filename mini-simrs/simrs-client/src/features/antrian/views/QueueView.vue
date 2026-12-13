<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { CalendarCheck, CalendarClock, Printer, Ticket, UserPlus, Users } from 'lucide-vue-next';
import { AppDataTable, AppFilterBar, AppModal, AppSelect, AppTabs, AppTextField } from '@/components/ui';
import { apiFetch, executePrint, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import {
  PATIENT_ADVANCE_SEARCH_FIELDS,
  createPatientAdvanceFilterState,
  matchesPatientAdvance,
  useHeaderSearch,
} from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';
import PatientFormModal from '@/features/pasien/components/PatientFormModal.vue';
import PatientSearchPicker from '@/features/pasien/components/PatientSearchPicker.vue';
import { usePatientLookup } from '@/features/pasien/composables/usePatientLookup';

const DAY_NAMES_ID: Record<number, string> = {
  1: 'Senin',
  2: 'Selasa',
  3: 'Rabu',
  4: 'Kamis',
  5: 'Jumat',
  6: 'Sabtu',
  7: 'Minggu',
};

function localDateIso(d = new Date()): string {
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
}

function isoWeekdayFromDate(dateStr: string): number {
  if (!dateStr) return 0;
  const [y, m, d] = dateStr.split('-').map(Number);
  if (!y || !m || !d) return 0;
  const jsDay = new Date(y, m - 1, d).getDay();
  return jsDay === 0 ? 7 : jsDay;
}

function formatHumanDate(dateStr?: string | null): string {
  if (!dateStr) return '-';
  const clean = String(dateStr).slice(0, 10);
  const [y, m, d] = clean.split('-').map(Number);
  if (!y || !m || !d) return clean;
  const dt = new Date(y, m - 1, d);
  const dayName = DAY_NAMES_ID[isoWeekdayFromDate(clean)] || '';
  const formatted = dt.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
  return dayName ? `${dayName}, ${formatted}` : formatted;
}

function fmtHm(t?: string | null): string {
  return t ? String(t).slice(0, 5) : '';
}

const activeTab = ref<'queues' | 'reservations'>('queues');
const advancedFilters = createPatientAdvanceFilterState();
const searchQuery = useHeaderSearch({
  placeholder: () =>
    activeTab.value === 'queues'
      ? 'Cari nomor antrean, pasien, alamat, RM, KTP, atau dokter...'
      : 'Cari kode reservasi, pasien, alamat, RM, KTP, atau dokter...',
  scopeKey: () => activeTab.value,
  advancedTitle: 'Mode Advance · Cari Pasien Antrean & Reservasi',
  advancedSubtitle:
    'Cari pasien tanpa No. KTP atau No. RM menggunakan kombinasi nama, alamat, tgl lahir, atau no. HP.',
  advancedFields: PATIENT_ADVANCE_SEARCH_FIELDS,
  advancedValues: advancedFilters,
  advancedMatchCount: () =>
    activeTab.value === 'queues' ? filteredQueues.value.length : filteredReservations.value.length,
});

const queues = ref<any[]>([]);
const channels = ref<any[]>([]);
const patientLookup = usePatientLookup();
const patients = patientLookup.patients;
const schedulesToday = ref<any[]>([]);
const allSchedules = ref<any[]>([]);
const reservationSchedules = ref<any[]>([]);
const loadingResSchedules = ref(false);
const reservations = ref<any[]>([]);
const loading = ref(false);
const error = ref('');
const queueModalError = ref('');
const resModalError = ref('');
const notice = ref('');

const showQueueModal = ref(false);
const showReservationModal = ref(false);
const showPatientModal = ref(false);

function resetQueueFormSelection() {
  queueModalError.value = '';
  queueForm.patient_id = '';
}

function openQueueModal() {
  resetQueueFormSelection();
  if (!queueForm.queue_channel_id && channels.value.length) queueForm.queue_channel_id = channels.value[0].id;
  if (hasQueuePolis.value) {
    if (!queueForm.unit_id || !availableQueuePolis.value.some((p) => p.id === Number(queueForm.unit_id))) {
      queueForm.unit_id = availableQueuePolis.value[0].id;
    }
  } else {
    queueForm.unit_id = '';
  }
  if (
    !filteredQueueSchedules.value.some((s) => Number(s.id) === Number(queueForm.doctor_schedule_id)) &&
    filteredQueueSchedules.value.length
  ) {
    queueForm.doctor_schedule_id = filteredQueueSchedules.value[0].id;
  }
  showQueueModal.value = true;
}

function closeQueueModal() {
  showQueueModal.value = false;
  resetQueueFormSelection();
}

function resetReservationFormSelection() {
  resModalError.value = '';
  resForm.patient_id = '';
  resForm.notes = '';
}

async function openReservationModal() {
  resetReservationFormSelection();
  if (hasResPolis.value) {
    if (!resForm.unit_id || !availableResPolis.value.some((p) => p.id === Number(resForm.unit_id))) {
      resForm.unit_id = availableResPolis.value[0].id;
    }
  } else {
    resForm.unit_id = '';
  }
  if (!resForm.reservation_date) {
    resForm.reservation_date = localDateIso();
  }
  const dayIso = isoWeekdayFromDate(resForm.reservation_date);
  const scopedSchedules = filterSchedulesByPoli(allSchedules.value, resForm.unit_id, hasResPolis.value);
  const hasMatchForCurrentDate = scopedSchedules.some((s) => Number(s.day_of_week) === dayIso);
  if (!hasMatchForCurrentDate && upcomingPracticeDates.value.length > 0) {
    resForm.reservation_date = upcomingPracticeDates.value[0].date;
  }
  showReservationModal.value = true;
  await loadReservationSchedules(resForm.reservation_date);
}

function closeReservationModal() {
  showReservationModal.value = false;
  resetReservationFormSelection();
}

useHeaderCreateActions(() => {
  const actions = [
    {
      id: 'queue',
      label: 'Buat Antrean Langsung',
      subtitle: 'Pasien sudah hadir hari ini — langsung masuk daftar panggil poli/loket',
      icon: Ticket,
      onClick: openQueueModal,
    },
    {
      id: 'reservation',
      label: 'Buat Reservasi Kunjungan',
      subtitle: 'Pesan tanggal & jam praktik dokter — check-in saat pasien tiba',
      icon: CalendarCheck,
      onClick: () => {
        void openReservationModal();
      },
    },
  ];
  if (hasPermission('patients.manage')) {
    actions.push({
      id: 'patient',
      label: 'Tambah Pasien Baru',
      subtitle: 'Registrasi rekam medis pasien baru',
      icon: UserPlus,
      onClick: () => {
        showPatientModal.value = true;
      },
    });
  }
  return actions;
});

type PoliOptionMeta = { id: number; name: string; code: string; floor_label?: string; count: number };

function extractPoliOptions(schedules: any[]): PoliOptionMeta[] {
  const map = new Map<number, PoliOptionMeta>();
  for (const s of schedules) {
    const unit = s.unit;
    if (!unit || unit.is_active === false || unit.unit_type !== 'poli') continue;
    const id = Number(unit.id);
    const existing = map.get(id);
    if (existing) {
      existing.count += 1;
    } else {
      map.set(id, {
        id,
        name: unit.name,
        code: unit.code,
        floor_label: unit.floor_label,
        count: 1,
      });
    }
  }
  return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name));
}

function buildPoliSelectOptions(polis: PoliOptionMeta[]) {
  const mapped = polis.map((p) => ({
    value: p.id,
    label: p.name,
    subtitle: `${p.floor_label ? `${p.floor_label} · ` : ''}${p.count} jadwal praktik`,
    keywords: `${p.name} ${p.code} ${p.floor_label || ''}`,
  }));
  if (mapped.length > 1) {
    return [
      { value: '', label: 'Semua Poli', subtitle: `Tampilkan dokter dari ${mapped.length} poli aktif` },
      ...mapped,
    ];
  }
  return mapped;
}

function filterSchedulesByPoli(schedules: any[], unitId: string | number, hasPolis: boolean) {
  if (!hasPolis || !unitId) return schedules;
  return schedules.filter((s) => Number(s.unit_id) === Number(unitId));
}

function formatDoctorScheduleOption(
  s: any,
  slotsField: 'available_walkin_slots' | 'available_reservation_slots',
  options: { includeDay?: boolean; includeUnit?: boolean; respectAvailability?: boolean } = {},
) {
  const dayName = DAY_NAMES_ID[Number(s.day_of_week)] || '';
  const dayPrefix = options.includeDay && dayName ? `${dayName}, ` : '';
  const unitPrefix = options.includeUnit && s.unit?.name ? `${s.unit.name} · ` : '';
  const roomPart = s.room?.name ? `${s.room.name} · ` : '';
  const slots = Number(s[slotsField] ?? 0);
  const unavailable = Boolean(s.doctor_unavailable);
  return {
    value: s.id,
    label: `${s.staff?.name || '-'} (${dayPrefix}${fmtHm(s.start_time)}-${fmtHm(s.end_time)})`,
    subtitle: unavailable
      ? `${unitPrefix}Dokter sedang izin/libur`
      : `${unitPrefix}${roomPart}Sisa kuota${slotsField === 'available_walkin_slots' ? ' antrean' : ''}: ${slots}`,
    keywords: `${s.staff?.name || ''} ${s.unit?.name || ''} ${s.room?.name || ''} ${dayName}`,
    ...(options.respectAvailability ? { disabled: unavailable || slots <= 0 } : {}),
  };
}

const queueForm = reactive({
  queue_channel_id: '' as string | number,
  patient_id: '' as string | number,
  unit_id: '' as string | number,
  doctor_schedule_id: '' as string | number,
});

const availableQueuePolis = computed(() => extractPoliOptions(schedulesToday.value));
const hasQueuePolis = computed(() => availableQueuePolis.value.length > 0);
const queuePoliOptions = computed(() => buildPoliSelectOptions(availableQueuePolis.value));
const filteredQueueSchedules = computed(() =>
  filterSchedulesByPoli(schedulesToday.value, queueForm.unit_id, hasQueuePolis.value),
);
const selectedQueueSchedule = computed(
  () => schedulesToday.value.find((s) => Number(s.id) === Number(queueForm.doctor_schedule_id)) || null,
);

const resForm = reactive({
  patient_id: '' as string | number,
  unit_id: '' as string | number,
  doctor_schedule_id: '' as string | number,
  reservation_date: localDateIso(),
  slot_time: '08:30',
  notes: '',
});

const availableResPolis = computed(() => extractPoliOptions(allSchedules.value));
const hasResPolis = computed(() => availableResPolis.value.length > 0);
const resPoliOptions = computed(() => buildPoliSelectOptions(availableResPolis.value));
const filteredReservationSchedules = computed(() =>
  filterSchedulesByPoli(reservationSchedules.value, resForm.unit_id, hasResPolis.value),
);

const selectedResSchedule = computed(
  () => reservationSchedules.value.find((s) => Number(s.id) === Number(resForm.doctor_schedule_id)) || null,
);

const upcomingPracticeDates = computed(() => {
  const scoped = filterSchedulesByPoli(allSchedules.value, resForm.unit_id, hasResPolis.value);
  if (!scoped.length) return [] as Array<{ date: string; label: string; count: number }>;
  const results: Array<{ date: string; label: string; count: number }> = [];
  const base = new Date();
  for (let offset = 0; offset < 14 && results.length < 5; offset += 1) {
    const dt = new Date(base.getFullYear(), base.getMonth(), base.getDate() + offset);
    const iso = localDateIso(dt);
    const weekday = isoWeekdayFromDate(iso);
    const count = scoped.filter((s) => Number(s.day_of_week) === weekday).length;
    if (count > 0) {
      results.push({
        date: iso,
        label: offset === 0 ? `Hari Ini (${DAY_NAMES_ID[weekday]})` : formatHumanDate(iso),
        count,
      });
    }
  }
  return results;
});

const selectedChannel = computed(() => channels.value.find((c) => c.id === Number(queueForm.queue_channel_id)) || null);
const waitingCount = computed(() => queues.value.filter((q) => q.status === 'waiting').length);
const activeResCount = computed(() => reservations.value.filter((r) => r.status === 'booked').length);

useHeaderWidgets(() => {
  const totalQ = queues.value.length;
  const waitPct = totalQ > 0 ? Math.round((waitingCount.value / totalQ) * 100) : 0;
  const totalRes = reservations.value.length;
  const resPct = totalRes > 0 ? Math.round((activeResCount.value / totalRes) * 100) : 0;
  return [
    {
      id: 'waiting',
      label: 'Menunggu Dipanggil',
      value: waitingCount.value,
      meta: `Dari ${totalQ} antrean hari ini`,
      tone: 'yellow',
      icon: Ticket,
      progressPercent: waitPct,
      progressLabel: `${waitingCount.value} / ${totalQ} (${waitPct}%)`,
    },
    {
      id: 'active-res',
      label: 'Reservasi Aktif',
      value: activeResCount.value,
      meta: 'Menunggu check-in pasien',
      tone: 'blue',
      icon: CalendarClock,
      progressPercent: resPct,
      progressLabel: `${activeResCount.value} / ${totalRes} (${resPct}%)`,
    },
    {
      id: 'channels',
      label: 'Saluran Layanan',
      value: channels.value.length,
      meta: 'Umum, Konsultasi, Penunjang',
      tone: 'mint',
      icon: Users,
    },
    {
      id: 'schedules-today',
      label: 'Jadwal Dokter Hari Ini',
      value: schedulesToday.value.length,
      meta: 'Terhubung kuota Kiosk',
      tone: 'lavender',
      icon: CalendarCheck,
    },
  ];
});
const queueFilters = reactive({
  channelId: '',
  doctorId: '',
  source: '',
  status: '',
});

const hasActiveQueueFilters = computed(() =>
  Boolean(queueFilters.channelId || queueFilters.doctorId || queueFilters.source || queueFilters.status),
);

function resetQueueFilters() {
  queueFilters.channelId = '';
  queueFilters.doctorId = '';
  queueFilters.source = '';
  queueFilters.status = '';
}

function uniqueDoctorOptions(rows: any[]): Array<{ value: string; label: string }> {
  const map = new Map<string, string>();
  for (const row of rows) {
    const id = row.doctor_id || row.doctor?.id;
    const name = row.doctor?.name;
    if (id && name && !map.has(String(id))) {
      map.set(String(id), name);
    }
  }
  return [
    { value: '', label: 'Semua' },
    ...Array.from(map.entries()).map(([value, label]) => ({ value, label })),
  ];
}

const queueChannelFilterOptions = computed(() => {
  const map = new Map<string, string>();
  for (const ch of channels.value) {
    if (ch.id && ch.name) map.set(String(ch.id), ch.name);
  }
  for (const q of queues.value) {
    const id = q.queue_channel_id || q.channel?.id;
    const name = q.channel?.name || q.unit?.name;
    if (id && name && !map.has(String(id))) {
      map.set(String(id), name);
    }
  }
  return [
    { value: '', label: 'Semua' },
    ...Array.from(map.entries()).map(([value, label]) => ({ value, label })),
  ];
});

const queueDoctorFilterOptions = computed(() => uniqueDoctorOptions(queues.value));

const filteredQueues = computed(() => {
  const q = activeTab.value === 'queues' ? searchQuery.value : '';
  return queues.value.filter((row) => {
    const chId = String(row.queue_channel_id || row.channel?.id || '');
    if (queueFilters.channelId && chId !== String(queueFilters.channelId)) return false;

    const docId = String(row.doctor_id || row.doctor?.id || '');
    if (queueFilters.doctorId && docId !== String(queueFilters.doctorId)) return false;

    if (queueFilters.source && row.source !== queueFilters.source) return false;
    if (queueFilters.status && row.status !== queueFilters.status) return false;

    return matchesPatientAdvance(row.patient, q, advancedFilters, [
      row.queue_number,
      row.doctor?.name,
      row.room?.name,
      row.channel?.name,
    ]);
  });
});
const resFilters = reactive({
  date: '',
  doctorId: '',
  status: '',
});

const hasActiveResFilters = computed(() => Boolean(resFilters.date || resFilters.doctorId || resFilters.status));

function resetResFilters() {
  resFilters.date = '';
  resFilters.doctorId = '';
  resFilters.status = '';
}

const resDateFilterOptions = computed(() => {
  const today = localDateIso();
  const tomorrowDt = new Date();
  tomorrowDt.setDate(tomorrowDt.getDate() + 1);
  const tomorrow = localDateIso(tomorrowDt);

  const opts: Array<{ value: string; label: string }> = [
    { value: '', label: 'Semua' },
    { value: 'today', label: 'Hari Ini' },
    { value: 'tomorrow', label: 'Besok' },
    { value: 'upcoming', label: 'Mendatang (> Hari Ini)' },
  ];

  const seen = new Set<string>([today, tomorrow]);
  for (const r of reservations.value) {
    const d = String(r.reservation_date || '').slice(0, 10);
    if (d && !seen.has(d)) {
      seen.add(d);
      opts.push({ value: `exact:${d}`, label: formatHumanDate(d) });
    }
  }
  return opts;
});

const resDoctorFilterOptions = computed(() => uniqueDoctorOptions(reservations.value));

const filteredReservations = computed(() => {
  const q = activeTab.value === 'reservations' ? searchQuery.value : '';
  const today = localDateIso();
  const tomorrowDt = new Date();
  tomorrowDt.setDate(tomorrowDt.getDate() + 1);
  const tomorrow = localDateIso(tomorrowDt);

  return reservations.value.filter((r) => {
    const resDate = String(r.reservation_date || '').slice(0, 10);
    if (resFilters.date === 'today' && resDate !== today) return false;
    if (resFilters.date === 'tomorrow' && resDate !== tomorrow) return false;
    if (resFilters.date === 'upcoming' && resDate <= today) return false;
    if (resFilters.date.startsWith('exact:') && resDate !== resFilters.date.slice(6)) return false;

    const docId = String(r.doctor_id || r.doctor?.id || '');
    if (resFilters.doctorId && docId !== String(resFilters.doctorId)) return false;

    if (resFilters.status && r.status !== resFilters.status) return false;

    return matchesPatientAdvance(r.patient, q, advancedFilters, [
      r.reservation_code,
      r.doctor?.name,
      r.room?.name,
      r.unit?.name,
    ]);
  });
});

function syncSlotTimeToSchedule(sched: any) {
  if (!sched) return;
  const start = fmtHm(sched.start_time) || '08:00';
  const end = fmtHm(sched.end_time) || '17:00';
  const cur = fmtHm(resForm.slot_time);
  if (!cur || cur < start || cur > end) {
    resForm.slot_time = start;
  }
  if (resForm.reservation_date === localDateIso()) {
    const now = new Date();
    const nowHm = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
    if (resForm.slot_time < nowHm && nowHm <= end) {
      resForm.slot_time = nowHm >= start ? nowHm : start;
    }
  }
}

async function loadReservationSchedules(date: string) {
  if (!date) {
    reservationSchedules.value = [];
    resForm.doctor_schedule_id = '';
    return;
  }
  const previousSchedule =
    reservationSchedules.value.find((s) => Number(s.id) === Number(resForm.doctor_schedule_id)) ||
    allSchedules.value.find((s) => Number(s.id) === Number(resForm.doctor_schedule_id)) ||
    null;
  const preferredStaffId = previousSchedule?.staff_id;

  loadingResSchedules.value = true;
  try {
    const res = await apiFetch<{ practicing_doctors: any[] }>(
      `/api/hris/practicing-doctors?date=${encodeURIComponent(date)}`,
    );
    const list = res.practicing_doctors || [];
    reservationSchedules.value = list;
    const candidates = filterSchedulesByPoli(list, resForm.unit_id, hasResPolis.value);

    if (!candidates.length) {
      resForm.doctor_schedule_id = '';
      return;
    }

    const keepSameSchedule = candidates.find((s) => Number(s.id) === Number(resForm.doctor_schedule_id));
    const matchSameDoctor = preferredStaffId
      ? candidates.find((s) => Number(s.staff_id) === Number(preferredStaffId) && s.available_reservation_slots > 0 && !s.doctor_unavailable) ||
        candidates.find((s) => Number(s.staff_id) === Number(preferredStaffId))
      : null;
    const firstAvailable =
      candidates.find((s) => s.available_reservation_slots > 0 && !s.doctor_unavailable) || candidates[0];

    const picked = keepSameSchedule || matchSameDoctor || firstAvailable;
    resForm.doctor_schedule_id = picked ? picked.id : '';
    syncSlotTimeToSchedule(picked);
  } catch (err: any) {
    resModalError.value = err.message || 'Gagal memuat jadwal dokter untuk tanggal tersebut.';
  } finally {
    loadingResSchedules.value = false;
  }
}

watch(
  () => queueForm.unit_id,
  () => {
    queueModalError.value = '';
    const candidates = filteredQueueSchedules.value;
    if (!candidates.length) {
      queueForm.doctor_schedule_id = '';
      return;
    }
    if (candidates.some((s) => Number(s.id) === Number(queueForm.doctor_schedule_id))) return;
    const firstAvail =
      candidates.find((s) => Number(s.available_walkin_slots ?? 0) > 0 && !s.doctor_unavailable) || candidates[0];
    queueForm.doctor_schedule_id = firstAvail ? firstAvail.id : '';
  },
);

watch(
  () => resForm.unit_id,
  () => {
    resModalError.value = '';
    if (!showReservationModal.value) return;
    const candidates = filteredReservationSchedules.value;
    if (candidates.length > 0) {
      const keep = candidates.find((s) => Number(s.id) === Number(resForm.doctor_schedule_id));
      const picked =
        keep ||
        candidates.find((s) => Number(s.available_reservation_slots ?? 0) > 0 && !s.doctor_unavailable) ||
        candidates[0];
      resForm.doctor_schedule_id = picked ? picked.id : '';
      syncSlotTimeToSchedule(picked || null);
      return;
    }
    resForm.doctor_schedule_id = '';
    if (upcomingPracticeDates.value.length > 0 && upcomingPracticeDates.value[0].date !== resForm.reservation_date) {
      resForm.reservation_date = upcomingPracticeDates.value[0].date;
    }
  },
);

watch(
  () => resForm.reservation_date,
  (newDate) => {
    resModalError.value = '';
    if (showReservationModal.value) {
      void loadReservationSchedules(newDate);
    }
  },
);

watch(
  () => resForm.doctor_schedule_id,
  () => {
    resModalError.value = '';
    syncSlotTimeToSchedule(selectedResSchedule.value);
  },
);

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const today = localDateIso();
    const [qRes, resList, patRes, pracRes] = await Promise.all([
      apiFetch<{ queues: any[]; channels: any[] }>('/api/queues'),
      apiFetch<{ reservations: any[] }>('/api/reservations'),
      apiFetch<{ patients: any[] }>('/api/patients'),
      apiFetch<{ practicing_doctors: any[]; all_schedules?: any[] }>(
        `/api/hris/practicing-doctors?date=${encodeURIComponent(today)}&all_days=1`,
      ),
    ]);
    queues.value = qRes.queues;
    channels.value = qRes.channels || [];
    reservations.value = resList.reservations || [];
    patients.value = patRes.patients || [];
    schedulesToday.value = pracRes.practicing_doctors || [];
    allSchedules.value = pracRes.all_schedules || pracRes.practicing_doctors || [];

    if (!queueForm.queue_channel_id && channels.value.length) queueForm.queue_channel_id = channels.value[0].id;
    if (hasQueuePolis.value) {
      if (!queueForm.unit_id || !availableQueuePolis.value.some((p) => p.id === Number(queueForm.unit_id))) {
        queueForm.unit_id = availableQueuePolis.value[0].id;
      }
    } else {
      queueForm.unit_id = '';
    }
    if (
      !filteredQueueSchedules.value.some((s) => Number(s.id) === Number(queueForm.doctor_schedule_id)) &&
      filteredQueueSchedules.value.length
    ) {
      queueForm.doctor_schedule_id = filteredQueueSchedules.value[0].id;
    }
    if (hasResPolis.value) {
      if (!resForm.unit_id || !availableResPolis.value.some((p) => p.id === Number(resForm.unit_id))) {
        resForm.unit_id = availableResPolis.value[0].id;
      }
    } else {
      resForm.unit_id = '';
    }
    if (showReservationModal.value) {
      await loadReservationSchedules(resForm.reservation_date);
    } else if (!resForm.doctor_schedule_id && schedulesToday.value.length) {
      resForm.doctor_schedule_id = schedulesToday.value[0].id;
    }
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function handlePatientSaved(patient: any, message: string) {
  if (patient && !patients.value.some((p) => p.id === patient.id)) {
    patients.value.unshift(patient);
  }
  if (patient?.id) {
    if (showQueueModal.value) {
      queueForm.patient_id = patient.id;
    }
    if (showReservationModal.value) {
      resForm.patient_id = patient.id;
    }
  }
  notice.value = message;
  await loadAll();
}

async function takeQueue() {
  error.value = '';
  queueModalError.value = '';
  if (selectedChannel.value?.requires_identity && !queueForm.patient_id) {
    queueModalError.value = 'Cari dan pilih pasien terlebih dahulu (No. RM, nama, alamat, atau no. KTP).';
    return;
  }
  if (selectedChannel.value?.requires_doctor_schedule && !queueForm.doctor_schedule_id) {
    queueModalError.value = hasQueuePolis.value
      ? 'Pilih poli dan jadwal praktik dokter hari ini terlebih dahulu.'
      : 'Pilih jadwal praktik dokter hari ini terlebih dahulu.';
    return;
  }
  try {
    const chosenScheduleUnitId = selectedChannel.value?.requires_doctor_schedule
      ? selectedQueueSchedule.value?.unit_id || (queueForm.unit_id ? Number(queueForm.unit_id) : undefined)
      : undefined;
    const res = await apiFetch<{ queue: any }>('/api/queues', {
      method: 'POST',
      body: JSON.stringify({
        queue_channel_id: Number(queueForm.queue_channel_id),
        ...(chosenScheduleUnitId ? { unit_id: Number(chosenScheduleUnitId) } : {}),
        patient_id: selectedChannel.value?.requires_identity && queueForm.patient_id ? Number(queueForm.patient_id) : null,
        doctor_schedule_id: selectedChannel.value?.requires_doctor_schedule && queueForm.doctor_schedule_id ? Number(queueForm.doctor_schedule_id) : null,
      }),
    });
    queueForm.patient_id = '';
    showQueueModal.value = false;
    notice.value = `Nomor antrean ${res.queue.queue_number} dibuat.`;
    await loadAll();
  } catch (err: any) {
    queueModalError.value = err.message;
  }
}

async function createReservation() {
  error.value = '';
  resModalError.value = '';
  if (!resForm.patient_id) {
    resModalError.value = 'Cari dan pilih pasien terlebih dahulu (No. RM, nama, alamat, atau no. KTP).';
    return;
  }
  if (!resForm.doctor_schedule_id) {
    resModalError.value = 'Pilih jadwal dokter yang praktik pada tanggal kunjungan yang dipilih.';
    return;
  }
  try {
    const res = await apiFetch<{ reservation: any }>('/api/reservations', {
      method: 'POST',
      body: JSON.stringify({
        ...resForm,
        patient_id: Number(resForm.patient_id),
        doctor_schedule_id: Number(resForm.doctor_schedule_id),
      }),
    });
    resForm.patient_id = '';
    resForm.notes = '';
    showReservationModal.value = false;
    notice.value = `Reservasi ${res.reservation.reservation_code} dibuat untuk ${formatHumanDate(res.reservation.reservation_date)} (${res.reservation.slot_time}).`;
    await loadAll();
  } catch (err: any) {
    resModalError.value = err.message;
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
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <AppTabs
        v-model="activeTab"
        :items="[
          { value: 'queues', label: 'Antrean Hari Ini', count: filteredQueues.length },
          { value: 'reservations', label: 'Reservasi & Tenggang', count: filteredReservations.length },
        ]"
        aria-label="Tab Antrean & Reservasi"
      />
    </div>

    <AppDataTable
      v-if="activeTab === 'queues'"
      title="Antrean Aktif"
      :badge="`${filteredQueues.length} Antrean`"
      :is-empty="filteredQueues.length === 0"
      empty-text="Belum ada antrean aktif hari ini yang cocok dengan filter."
      :shown-count="filteredQueues.length"
      :total-count="queues.length"
      item-label="antrean"
    >
      <template #filters>
        <AppFilterBar
          :has-active="hasActiveQueueFilters"
          :loading="loading"
          @reset="resetQueueFilters"
          @reload="loadAll"
        >
          <AppSelect
            v-model="queueFilters.channelId"
            variant="filter"
            prefix-label="Saluran"
            :options="queueChannelFilterOptions"
          />
          <AppSelect
            v-model="queueFilters.doctorId"
            variant="filter"
            prefix-label="Dokter"
            searchable
            :options="queueDoctorFilterOptions"
          />
          <AppSelect
            v-model="queueFilters.source"
            variant="filter"
            prefix-label="Sumber"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'loket', label: 'Loket' },
              { value: 'kiosk', label: 'Kiosk' },
              { value: 'reservation', label: 'Reservasi' },
            ]"
          />
          <AppSelect
            v-model="queueFilters.status"
            variant="filter"
            prefix-label="Status"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'waiting', label: 'Waiting' },
              { value: 'called', label: 'Called' },
              { value: 'serving', label: 'Serving' },
              { value: 'done', label: 'Done' },
              { value: 'cancelled', label: 'Cancelled' },
            ]"
          />
        </AppFilterBar>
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
      title="Daftar Reservasi"
      :badge="`${filteredReservations.length} Reservasi`"
      :is-empty="filteredReservations.length === 0"
      empty-text="Belum ada reservasi kunjungan yang cocok dengan filter."
      :shown-count="filteredReservations.length"
      :total-count="reservations.length"
      item-label="reservasi"
    >
      <template #filters>
        <AppFilterBar
          :has-active="hasActiveResFilters"
          :loading="loading"
          @reset="resetResFilters"
          @reload="loadAll"
        >
          <AppSelect
            v-model="resFilters.date"
            variant="filter"
            prefix-label="Tanggal"
            :options="resDateFilterOptions"
          />
          <AppSelect
            v-model="resFilters.doctorId"
            variant="filter"
            prefix-label="Dokter"
            searchable
            :options="resDoctorFilterOptions"
          />
          <AppSelect
            v-model="resFilters.status"
            variant="filter"
            prefix-label="Status"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'booked', label: 'Booked' },
              { value: 'checked_in', label: 'Checked-in' },
              { value: 'expired', label: 'Expired' },
              { value: 'cancelled', label: 'Dibatalkan' },
            ]"
          />
        </AppFilterBar>
      </template>
      <template #head>
        <tr><th>Kode &amp; Pasien</th><th>Dokter &amp; Ruang</th><th>Slot &amp; Tenggang</th><th>Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="r in filteredReservations" :key="r.id">
          <td><code>{{ r.reservation_code }}</code><div class="sub">{{ r.patient?.mrn }} · {{ r.patient?.name }}</div></td>
          <td>{{ r.doctor?.name }}<div class="sub">{{ r.room?.name || r.unit?.name }}</div></td>
          <td class="mono-num">
            {{ formatHumanDate(r.reservation_date) }} · {{ r.slot_time }}
            <div class="sub">Deadline: {{ new Date(r.checkin_deadline_at).toLocaleTimeString('id-ID') }}</div>
          </td>
          <td><span class="pill-badge" :data-tone="r.status === 'checked_in' ? 'mint' : (r.status === 'expired' ? 'pink' : 'yellow')">{{ r.status }}</span></td>
          <td><button v-if="r.status === 'booked'" type="button" class="btn-small" @click="checkInRes(r)">Check-in</button></td>
        </tr>
      </template>
    </AppDataTable>

    <AppModal :open="showQueueModal" title="Buat Antrean Langsung (Walk-in Hari Ini)" @close="closeQueueModal">
      <form id="q-take-form" class="form-stack" @submit.prevent="takeQueue">
        <p v-if="queueModalError" class="alert-err">{{ queueModalError }}</p>
        <AppSelect
          v-model="queueForm.queue_channel_id"
          label="Saluran Layanan"
          searchable
          :options="channels.map((c) => ({ value: c.id, label: `[${c.prefix}] ${c.name}`, subtitle: c.category }))"
        />
        <PatientSearchPicker
          v-if="selectedChannel?.requires_identity"
          v-model="queueForm.patient_id"
          :lookup="patientLookup"
          :allow-create="hasPermission('patients.manage')"
          @create="showPatientModal = true"
        />
        <AppSelect
          v-if="selectedChannel?.requires_doctor_schedule && hasQueuePolis"
          v-model="queueForm.unit_id"
          label="Poli"
          searchable
          search-placeholder="Cari poli..."
          :options="queuePoliOptions"
        />
        <AppSelect
          v-if="selectedChannel?.requires_doctor_schedule"
          v-model="queueForm.doctor_schedule_id"
          label="Dokter & Jadwal Praktik Hari Ini"
          searchable
          search-placeholder="Cari dokter atau ruang..."
          :disabled="filteredQueueSchedules.length === 0"
          :placeholder="filteredQueueSchedules.length === 0 ? 'Tidak ada dokter praktik hari ini di poli ini' : 'Pilih dokter & jadwal'"
          :options="filteredQueueSchedules.map((s) => formatDoctorScheduleOption(s, 'available_walkin_slots', { includeUnit: !hasQueuePolis || !queueForm.unit_id }))"
        />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="closeQueueModal">Batal</button>
        <button type="submit" form="q-take-form" class="btn-primary">Buat Nomor Antrean</button>
      </template>
    </AppModal>

    <AppModal :open="showReservationModal" title="Buat Reservasi Kunjungan Dokter" @close="closeReservationModal">
      <form id="q-res-form" class="form-stack" @submit.prevent="createReservation">
        <p v-if="resModalError" class="alert-err">{{ resModalError }}</p>
        <PatientSearchPicker
          v-model="resForm.patient_id"
          :lookup="patientLookup"
          :allow-create="hasPermission('patients.manage')"
          @create="showPatientModal = true"
        />
        <AppSelect
          v-if="hasResPolis"
          v-model="resForm.unit_id"
          label="Poli"
          searchable
          search-placeholder="Cari poli..."
          :options="resPoliOptions"
        />
        <AppTextField
          v-model="resForm.reservation_date"
          type="date"
          label="Tanggal Kunjungan"
          :guide-text="resForm.reservation_date ? `Hari kunjungan: ${formatHumanDate(resForm.reservation_date)}` : ''"
          required
        />
        <div v-if="upcomingPracticeDates.length" class="his-res-date-chips">
          <button
            v-for="item in upcomingPracticeDates"
            :key="item.date"
            type="button"
            class="his-res-date-chip"
            :class="{ 'is-active': resForm.reservation_date === item.date }"
            @click="resForm.reservation_date = item.date"
          >
            <span>{{ item.label }}</span>
            <small>{{ item.count }} jadwal</small>
          </button>
        </div>
        <AppSelect
          v-model="resForm.doctor_schedule_id"
          label="Jadwal Dokter"
          searchable
          search-placeholder="Cari dokter, poli, atau ruang..."
          :disabled="loadingResSchedules || filteredReservationSchedules.length === 0"
          :placeholder="loadingResSchedules ? 'Memuat jadwal dokter...' : (filteredReservationSchedules.length === 0 ? 'Tidak ada dokter praktik pada tanggal ini' : 'Pilih jadwal dokter')"
          :options="
            filteredReservationSchedules.map((s) =>
              formatDoctorScheduleOption(s, 'available_reservation_slots', {
                includeDay: true,
                includeUnit: !hasResPolis || !resForm.unit_id,
                respectAvailability: true,
              }),
            )
          "
        />
        <p v-if="!loadingResSchedules && filteredReservationSchedules.length === 0" class="his-res-empty-note">
          Tidak ada dokter yang praktik {{ hasResPolis && resForm.unit_id ? 'di poli ini ' : '' }}pada hari <strong>{{ formatHumanDate(resForm.reservation_date) }}</strong>. Pilih tanggal kunjungan lain atau klik salah satu hari praktik di atas.
        </p>
        <AppTextField
          v-model="resForm.slot_time"
          type="time"
          label="Jam Slot"
          :guide-text="selectedResSchedule ? `Rentang praktik dokter: ${fmtHm(selectedResSchedule.start_time)} - ${fmtHm(selectedResSchedule.end_time)}` : ''"
          required
        />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="closeReservationModal">Batal</button>
        <button
          type="submit"
          form="q-res-form"
          class="btn-primary"
          :disabled="loadingResSchedules || !resForm.doctor_schedule_id"
        >
          Simpan Reservasi
        </button>
      </template>
    </AppModal>

    <PatientFormModal
      :open="showPatientModal"
      :nested="showQueueModal || showReservationModal"
      @close="showPatientModal = false"
      @saved="handlePatientSaved"
    />
  </section>
</template>
