<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Award, BookOpen, ClipboardCheck, Printer, RefreshCw, Users } from 'lucide-vue-next';
import {
  AppButton,
  AppCheckbox,
  AppDataTable,
  AppFilterBar,
  AppFormModal,
  AppFormSection,
  AppSelect,
  AppTabs,
  AppTextArea,
  AppTextField,
  type AppTabItem,
} from '@/components/ui';
import { apiFetch, executePrint, hasPermission, refreshPrintStatus } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const activeTab = ref<'assessments' | 'sessions' | 'classrooms' | 'counseling'>('assessments');
const searchQuery = useHeaderSearch('Cari siswa, kelas, mata pelajaran, atau topik KBM...');

const classrooms = ref<any[]>([]);
const subjects = ref<any[]>([]);
const students = ref<any[]>([]);
const sessions = ref<any[]>([]);
const assessments = ref<any[]>([]);
const counselingNotes = ref<any[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');

const showGradeModal = ref(false);
const showSessionModal = ref(false);
const showClassroomModal = ref(false);
const showBkModal = ref(false);

const gradeForm = reactive({
  student_id: '' as string | number,
  classroom_id: '' as string | number,
  subject_id: '' as string | number,
  assessment_type: 'rapor' as 'tugas' | 'uts' | 'uas' | 'praktik' | 'rapor',
  score: 85,
  teacher_note: '',
  is_finalized: true,
});

const sessionForm = reactive({
  classroom_id: '' as string | number,
  subject_id: '' as string | number,
  topic: '',
  notes: '',
});

const classroomForm = reactive({
  code: '',
  name: '',
  grade_level: '10',
  capacity: 36,
});

const bkForm = reactive({
  student_id: '' as string | number,
  category: 'konseling' as 'prestasi' | 'konseling' | 'pelanggaran',
  points: 0,
  summary: '',
  follow_up: '',
  parent_notified: false,
});

const tabs = computed<AppTabItem[]>(() => [
  { value: 'assessments', label: 'Nilai & Rapor', icon: Award, count: filteredAssessments.value.length },
  { value: 'sessions', label: 'Jurnal KBM', icon: BookOpen, count: filteredSessions.value.length },
  { value: 'classrooms', label: 'Rombel & Mapel', icon: Users, count: classrooms.value.length },
  { value: 'counseling', label: 'Catatan BK', icon: ClipboardCheck, count: counselingNotes.value.length },
]);

useHeaderWidgets(() => [
  { id: 'ac-cls', label: 'ROMBEL AKTIF', value: classrooms.value.length, meta: `${subjects.value.length} mata pelajaran`, tone: 'blue', icon: Users },
  { id: 'ac-kbm', label: 'PERTEMUAN KBM', value: sessions.value.length, meta: 'Jurnal mengajar', tone: 'lavender', icon: BookOpen },
  { id: 'ac-nil', label: 'NILAI TERINPUT', value: assessments.value.length, meta: 'Finalisasi rapor', tone: 'mint', icon: Award },
  { id: 'ac-bk', label: 'CATATAN BK', value: counselingNotes.value.length, meta: 'Prestasi & pembinaan', tone: 'pink', icon: ClipboardCheck },
]);

useHeaderCreateActions(() => {
  const actions = [];
  if (hasPermission('academic.grade')) {
    actions.push(
      { id: 'add-grade', label: 'Input Nilai / Rapor', subtitle: 'Catat nilai & finalisasi rapor', icon: Award, onClick: () => (showGradeModal.value = true) },
      { id: 'add-session', label: 'Catat Jurnal KBM', subtitle: 'Topik & kehadiran pertemuan', icon: BookOpen, onClick: () => (showSessionModal.value = true) },
      { id: 'add-bk', label: 'Tambah Catatan BK', subtitle: 'Prestasi, konseling, atau pelanggaran', icon: ClipboardCheck, onClick: () => (showBkModal.value = true) },
    );
  }
  if (hasPermission('students.manage')) {
    actions.push({ id: 'add-class', label: 'Tambah Rombel / Kelas', subtitle: 'Buat kelas tahun ajaran aktif', icon: Users, onClick: () => (showClassroomModal.value = true) });
  }
  return actions;
});

const filteredAssessments = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return assessments.value;
  return assessments.value.filter((a) =>
    [a.student?.name, a.student?.nisn, a.subject?.name, a.classroom?.name, a.assessment_type]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const filteredSessions = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return sessions.value;
  return sessions.value.filter((s) =>
    [s.session_code, s.topic, s.subject?.name, s.classroom?.name]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const [ov, st] = await Promise.all([apiFetch('/api/academic/overview'), apiFetch('/api/students')]);
    classrooms.value = ov.classrooms || [];
    subjects.value = ov.subjects || [];
    sessions.value = ov.sessions || [];
    assessments.value = ov.assessments || [];
    counselingNotes.value = ov.counseling_notes || [];
    students.value = st.students || [];

    if (!gradeForm.student_id && students.value.length) gradeForm.student_id = students.value[0].id;
    if (!gradeForm.classroom_id && classrooms.value.length) gradeForm.classroom_id = classrooms.value[0].id;
    if (!gradeForm.subject_id && subjects.value.length) gradeForm.subject_id = subjects.value[0].id;
    if (!sessionForm.classroom_id && classrooms.value.length) sessionForm.classroom_id = classrooms.value[0].id;
    if (!sessionForm.subject_id && subjects.value.length) sessionForm.subject_id = subjects.value[0].id;
    if (!bkForm.student_id && students.value.length) bkForm.student_id = students.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitGrade() {
  saving.value = true;
  error.value = '';
  try {
    const res = await apiFetch('/api/academic/assessments', {
      method: 'POST',
      body: JSON.stringify({
        ...gradeForm,
        student_id: Number(gradeForm.student_id),
        classroom_id: Number(gradeForm.classroom_id),
        subject_id: Number(gradeForm.subject_id),
      }),
    });
    showGradeModal.value = false;
    notice.value = res.license_usage?.deducted
      ? `Nilai disimpan & kuota terpotong (sisa ${res.license_usage.remaining_balance}).`
      : 'Nilai akademik berhasil disimpan.';
    await loadAll();
    await refreshPrintStatus();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitSession() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/academic/sessions', {
      method: 'POST',
      body: JSON.stringify({
        ...sessionForm,
        classroom_id: Number(sessionForm.classroom_id),
        subject_id: Number(sessionForm.subject_id),
      }),
    });
    sessionForm.topic = '';
    sessionForm.notes = '';
    showSessionModal.value = false;
    notice.value = 'Jurnal KBM berhasil dicatat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitClassroom() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/academic/classrooms', { method: 'POST', body: JSON.stringify(classroomForm) });
    classroomForm.code = '';
    classroomForm.name = '';
    showClassroomModal.value = false;
    notice.value = 'Rombel baru berhasil dibuat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitBk() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/academic/counseling-notes', {
      method: 'POST',
      body: JSON.stringify({ ...bkForm, student_id: Number(bkForm.student_id) }),
    });
    bkForm.summary = '';
    bkForm.follow_up = '';
    showBkModal.value = false;
    notice.value = 'Catatan BK berhasil ditambahkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function printRapor(studentId: number) {
  error.value = '';
  try {
    await executePrint('student_rapor', studentId);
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

    <AppDataTable v-if="activeTab === 'assessments'" title="Daftar Nilai & Rapor Siswa" :is-empty="filteredAssessments.length === 0" empty-text="Belum ada nilai akademik.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Siswa</th><th>Kelas &amp; Mapel</th><th>Jenis</th><th>Nilai / Predikat</th><th>Status</th><th>Aksi</th></tr></template>
      <template #body>
        <tr v-for="a in filteredAssessments" :key="a.id">
          <td><strong>{{ a.student?.name }}</strong><div class="sub mono">{{ a.student?.nisn }}</div></td>
          <td>{{ a.subject?.name }}<div class="sub">{{ a.classroom?.name }}</div></td>
          <td>{{ String(a.assessment_type).toUpperCase() }}</td>
          <td class="mono"><strong>{{ a.score }}</strong> ({{ a.predicate }})</td>
          <td><span class="pill-badge" :data-tone="a.is_finalized ? 'mint' : 'yellow'">{{ a.is_finalized ? 'Final' : 'Draft' }}</span></td>
          <td><AppButton size="sm" variant="ghost" @click="printRapor(a.student_id)"><Printer :size="13" /> Rapor</AppButton></td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else-if="activeTab === 'sessions'" title="Jurnal Pertemuan KBM" :is-empty="filteredSessions.length === 0" empty-text="Belum ada pertemuan KBM.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Kode &amp; Tanggal</th><th>Kelas &amp; Mapel</th><th>Topik Pembelajaran</th><th>Status</th></tr></template>
      <template #body>
        <tr v-for="s in filteredSessions" :key="s.id">
          <td class="mono">{{ s.session_code }}<div class="sub">{{ s.session_date }}</div></td>
          <td><strong>{{ s.classroom?.name }}</strong><div class="sub">{{ s.subject?.name }}</div></td>
          <td>{{ s.topic }}<div class="sub">{{ s.notes || '—' }}</div></td>
          <td><span class="pill-badge" data-tone="mint">{{ s.status }}</span></td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else-if="activeTab === 'classrooms'" title="Daftar Rombel & Mata Pelajaran" :is-empty="classrooms.length === 0" empty-text="Belum ada rombel.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Kode</th><th>Nama Rombel</th><th>Tingkat</th><th>Wali Kelas</th><th>Jumlah Siswa</th></tr></template>
      <template #body>
        <tr v-for="c in classrooms" :key="c.id">
          <td class="mono">{{ c.code }}</td>
          <td><strong>{{ c.name }}</strong></td>
          <td>Tingkat {{ c.grade_level }}</td>
          <td>{{ c.homeroom_staff?.name || '—' }}</td>
          <td class="mono">{{ c.enrollments_count ?? 0 }} / {{ c.capacity }}</td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else title="Catatan Bimbingan Konseling (BK)" :is-empty="counselingNotes.length === 0" empty-text="Belum ada catatan BK.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Tanggal</th><th>Siswa</th><th>Kategori</th><th>Ringkasan &amp; Tindak Lanjut</th><th>Poin</th></tr></template>
      <template #body>
        <tr v-for="n in counselingNotes" :key="n.id">
          <td class="mono">{{ n.note_date }}</td>
          <td><strong>{{ n.student?.name }}</strong></td>
          <td><span class="pill-badge" :data-tone="n.category === 'prestasi' ? 'mint' : n.category === 'pelanggaran' ? 'pink' : 'blue'">{{ n.category }}</span></td>
          <td>{{ n.summary }}<div class="sub">{{ n.follow_up || '—' }}</div></td>
          <td class="mono">{{ n.points }}</td>
        </tr>
      </template>
    </AppDataTable>

    <AppFormModal :open="showGradeModal" title="Input Nilai & Rapor" submit-label="Simpan Nilai" :loading="saving" @close="showGradeModal = false" @submit="submitGrade">
      <AppFormSection title="Data Penilaian">
        <AppSelect v-model="gradeForm.student_id" label="Siswa" searchable :options="students.map((s) => ({ value: s.id, label: `${s.name} (${s.nisn})` }))" />
        <AppSelect v-model="gradeForm.classroom_id" label="Kelas" :options="classrooms.map((c) => ({ value: c.id, label: c.name }))" />
        <AppSelect v-model="gradeForm.subject_id" label="Mata Pelajaran" :options="subjects.map((sub) => ({ value: sub.id, label: sub.name }))" />
        <AppSelect v-model="gradeForm.assessment_type" label="Jenis Penilaian" :options="[{ value: 'rapor', label: 'Nilai Akhir Rapor' }, { value: 'uas', label: 'UAS / PAS' }, { value: 'uts', label: 'UTS / PTS' }, { value: 'tugas', label: 'Tugas / Harian' }]" />
        <AppTextField v-model.number="gradeForm.score" type="number" min="0" max="100" label="Skor (0-100) *" required />
        <AppTextArea v-model.trim="gradeForm.teacher_note" label="Catatan Guru" :rows="2" />
        <AppCheckbox v-model="gradeForm.is_finalized" label="Finalisasi nilai rapor (memicu sinkronisasi lisensi jika mode kuota)" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showSessionModal" title="Catat Jurnal Pertemuan KBM" submit-label="Simpan Jurnal" :loading="saving" @close="showSessionModal = false" @submit="submitSession">
      <AppFormSection title="Detail Pertemuan">
        <AppSelect v-model="sessionForm.classroom_id" label="Kelas" :options="classrooms.map((c) => ({ value: c.id, label: c.name }))" />
        <AppSelect v-model="sessionForm.subject_id" label="Mata Pelajaran" :options="subjects.map((sub) => ({ value: sub.id, label: sub.name }))" />
        <AppTextField v-model.trim="sessionForm.topic" label="Topik Materi *" required />
        <AppTextArea v-model.trim="sessionForm.notes" label="Catatan Pembelajaran" :rows="2" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showClassroomModal" title="Tambah Rombel / Kelas" submit-label="Simpan Rombel" :loading="saving" @close="showClassroomModal = false" @submit="submitClassroom">
      <AppFormSection title="Identitas Rombel">
        <AppTextField v-model.trim="classroomForm.code" label="Kode Rombel *" placeholder="XI-IPA-1" required />
        <AppTextField v-model.trim="classroomForm.name" label="Nama Rombel *" placeholder="Kelas XI IPA 1" required />
        <AppTextField v-model.trim="classroomForm.grade_level" label="Tingkat *" placeholder="11" required />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showBkModal" title="Catat Bimbingan Konseling (BK)" submit-label="Simpan Catatan" :loading="saving" @close="showBkModal = false" @submit="submitBk">
      <AppFormSection title="Detail Pembinaan">
        <AppSelect v-model="bkForm.student_id" label="Siswa" searchable :options="students.map((s) => ({ value: s.id, label: `${s.name} (${s.nisn})` }))" />
        <AppSelect v-model="bkForm.category" label="Kategori" :options="[{ value: 'prestasi', label: 'Prestasi' }, { value: 'konseling', label: 'Konseling' }, { value: 'pelanggaran', label: 'Pelanggaran' }]" />
        <AppTextField v-model.number="bkForm.points" type="number" label="Poin" />
        <AppTextField v-model.trim="bkForm.summary" label="Ringkasan *" required />
        <AppTextArea v-model.trim="bkForm.follow_up" label="Tindak Lanjut" :rows="2" />
        <AppCheckbox v-model="bkForm.parent_notified" label="Wali murid sudah dikonfirmasi" />
      </AppFormSection>
    </AppFormModal>
  </section>
</template>
