<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Eye, GraduationCap, Printer, RefreshCw, Trash2, UserPlus } from 'lucide-vue-next';
import {
  AppButton,
  AppDataTable,
  AppDetailModal,
  AppFilterBar,
  AppFormModal,
  AppFormSection,
  AppRowMenu,
  AppSelect,
  AppTextField,
  type AppRowMenuItem,
  type DetailProfile,
  type DetailSection,
} from '@/components/ui';
import { apiFetch, executePrint, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';
import { useInfiniteSlice } from '@/lib/useInfiniteSlice';

const searchQuery = useHeaderSearch('Cari nama siswa, NISN, NIS, atau wali murid...');
const students = ref<any[]>([]);
const classrooms = ref<any[]>([]);
const fundingSources = ref<any[]>([]);
const loading = ref(false);
const error = ref('');
const notice = ref('');

const showModal = ref(false);
const showEnrollModal = ref(false);
const detailStudent = ref<any | null>(null);
const saving = ref(false);

const form = reactive({
  nisn: '',
  nis: '',
  name: '',
  gender: 'L' as 'L' | 'P',
  grade_level: '10',
  birth_date: '',
  guardian_name: '',
  guardian_phone: '',
  funding_source_id: '' as string | number,
});

const enrollForm = reactive({
  student_id: '' as string | number,
  classroom_id: '' as string | number,
});

const filteredStudents = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return students.value;
  return students.value.filter((s) =>
    [s.nisn, s.nis, s.name, s.guardian_name, s.grade_level]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

const slice = useInfiniteSlice(filteredStudents);

useHeaderWidgets(() => [
  { id: 'st-total', label: 'TOTAL SISWA', value: students.value.length, meta: 'Terdaftar di sekolah', tone: 'blue', icon: GraduationCap },
  { id: 'st-active', label: 'SISWA AKTIF', value: students.value.filter((s) => s.status === 'active').length, meta: 'Status aktif belajar', tone: 'mint', icon: GraduationCap },
  { id: 'st-class', label: 'ROMBEL AKTIF', value: classrooms.value.length, meta: 'Kelas tahun ajaran', tone: 'lavender', icon: UserPlus },
]);

useHeaderCreateActions(() =>
  hasPermission('students.manage')
    ? [
        { id: 'add-student', label: 'Registrasi Siswa Baru', subtitle: 'Input NISN, biodata & wali murid', icon: UserPlus, onClick: () => (showModal.value = true) },
        { id: 'enroll-student', label: 'Tempatkan ke Kelas', subtitle: 'Assign siswa ke rombel', icon: GraduationCap, onClick: () => (showEnrollModal.value = true) },
      ]
    : [],
);

const detailProfile = computed<DetailProfile | null>(() => {
  const s = detailStudent.value;
  if (!s) return null;
  return {
    avatarText: String(s.name || 'S').slice(0, 2).toUpperCase(),
    name: s.name,
    code: s.nisn,
    subtitle: `Tingkat ${s.grade_level} · ${s.enrollments?.[0]?.classroom?.name || 'Belum masuk rombel'}`,
    badge: s.status,
    badgeTone: s.status === 'active' ? 'teal' : 'neutral',
  };
});

const detailSections = computed<DetailSection[]>(() => {
  const s = detailStudent.value;
  if (!s) return [];
  return [
    {
      key: 'identitas',
      title: 'Identitas Siswa',
      rows: [
        { label: 'NISN', value: s.nisn, mono: true, copyable: true },
        { label: 'NIS', value: s.nis || '—', mono: true },
        { label: 'Jenis Kelamin', value: s.gender === 'L' ? 'Laki-laki' : 'Perempuan' },
        { label: 'Tanggal Lahir', value: s.birth_date || '—' },
        { label: 'Wali Murid', value: s.guardian_name || '—' },
        { label: 'Telepon Wali', value: s.guardian_phone || '—' },
      ],
    },
  ];
});

function rowActions(s: any): AppRowMenuItem[] {
  const actions: AppRowMenuItem[] = [
    { id: 'detail', label: 'Detail Siswa', icon: Eye, onClick: () => (detailStudent.value = s) },
    { id: 'print-card', label: 'Cetak Kartu Pelajar', icon: Printer, onClick: () => printCard(s.id) },
    { id: 'print-rapor', label: 'Cetak Rapor', icon: Printer, onClick: () => printRapor(s.id) },
  ];
  if (hasPermission('students.manage')) {
    actions.push({ id: 'delete', label: 'Hapus', icon: Trash2, danger: true, onClick: () => deleteStudent(s) });
  }
  return actions;
}

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const [sRes, bRes] = await Promise.all([apiFetch('/api/students'), apiFetch('/api/invoices').catch(() => ({ funding_sources: [] }))]);
    students.value = sRes.students || [];
    classrooms.value = sRes.classrooms || [];
    fundingSources.value = bRes.funding_sources || [];
    if (!enrollForm.student_id && students.value.length) enrollForm.student_id = students.value[0].id;
    if (!enrollForm.classroom_id && classrooms.value.length) enrollForm.classroom_id = classrooms.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitStudent() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/students', {
      method: 'POST',
      body: JSON.stringify({ ...form, funding_source_id: form.funding_source_id ? Number(form.funding_source_id) : null }),
    });
    form.nisn = '';
    form.nis = '';
    form.name = '';
    form.guardian_name = '';
    form.guardian_phone = '';
    showModal.value = false;
    notice.value = 'Siswa baru berhasil didaftarkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function submitEnroll() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/students/enroll', {
      method: 'POST',
      body: JSON.stringify({ student_id: Number(enrollForm.student_id), classroom_id: Number(enrollForm.classroom_id) }),
    });
    showEnrollModal.value = false;
    notice.value = 'Siswa berhasil ditempatkan ke kelas.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function deleteStudent(s: any) {
  error.value = '';
  try {
    await apiFetch(`/api/students/${s.id}`, { method: 'DELETE' });
    notice.value = `Data siswa ${s.name} dihapus.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function printCard(id: number) {
  error.value = '';
  try {
    await executePrint('student_card', id);
  } catch (err: any) {
    error.value = err.message;
  }
}

async function printRapor(id: number) {
  error.value = '';
  try {
    await executePrint('student_rapor', id);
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

    <div class="toolbar-row" style="justify-content:flex-end">
      <button type="button" class="btn-icon-only" title="Segarkan" :disabled="loading" @click="loadAll">
        <RefreshCw :size="15" />
      </button>
    </div>

    <AppDataTable
      title="Direktori Siswa & NISN"
      :is-empty="filteredStudents.length === 0"
      empty-text="Belum ada data siswa."
      :shown-count="slice.visibleItems.value.length"
      :total-count="filteredStudents.length"
      :has-more="slice.hasMore.value"
      :set-sentinel="slice.setSentinel"
      item-label="siswa"
    >
      <template #filters>
        <AppFilterBar :loading="loading" @reload="loadAll" />
      </template>
      <template #head>
        <tr><th>Siswa</th><th>NISN / NIS</th><th>Kelas / Tingkat</th><th>Wali &amp; Skema</th><th>Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="s in slice.visibleItems.value" :key="s.id">
          <td><strong>{{ s.name }}</strong><div class="sub">{{ s.gender === 'L' ? 'Laki-laki' : 'Perempuan' }}</div></td>
          <td><code class="mono">{{ s.nisn }}</code><div class="sub mono">NIS: {{ s.nis || '—' }}</div></td>
          <td><strong>{{ s.enrollments?.[0]?.classroom?.name || 'Belum masuk kelas' }}</strong><div class="sub">Tingkat {{ s.grade_level }}</div></td>
          <td>{{ s.guardian_name || '—' }}<div class="sub">{{ s.funding_source?.name || 'Mandiri' }}</div></td>
          <td><span class="pill-badge" :data-tone="s.status === 'active' ? 'mint' : 'lavender'">{{ s.status }}</span></td>
          <td><AppRowMenu :items="rowActions(s)" /></td>
        </tr>
      </template>
      <template #mobile>
        <div v-for="s in slice.visibleItems.value" :key="s.id" class="m-card">
          <div class="m-card-head"><strong>{{ s.name }}</strong><span class="mono">{{ s.nisn }}</span></div>
          <div>{{ s.enrollments?.[0]?.classroom?.name || `Tingkat ${s.grade_level}` }}</div>
        </div>
      </template>
    </AppDataTable>

    <AppFormModal :open="showModal" title="Registrasi Siswa Baru" submit-label="Simpan Siswa" :loading="saving" @close="showModal = false" @submit="submitStudent">
      <AppFormSection title="1. Identitas Siswa">
        <AppTextField v-model.trim="form.nisn" label="NISN *" required />
        <AppTextField v-model.trim="form.nis" label="NIS" />
        <AppTextField v-model.trim="form.name" label="Nama Lengkap *" required />
        <AppSelect v-model="form.gender" label="Jenis Kelamin" :options="[{ value: 'L', label: 'Laki-laki' }, { value: 'P', label: 'Perempuan' }]" />
        <AppTextField v-model.trim="form.grade_level" label="Tingkat Kelas *" placeholder="10" required />
        <AppTextField v-model.trim="form.birth_date" type="date" label="Tanggal Lahir" />
      </AppFormSection>
      <AppFormSection title="2. Wali Murid & Pembiayaan">
        <AppTextField v-model.trim="form.guardian_name" label="Nama Wali Murid" />
        <AppTextField v-model.trim="form.guardian_phone" label="Telepon Wali" />
        <AppSelect v-if="fundingSources.length" v-model="form.funding_source_id" label="Sumber Dana / Beasiswa" :options="fundingSources.map((f) => ({ value: f.id, label: f.name }))" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showEnrollModal" title="Tempatkan Siswa ke Kelas" submit-label="Simpan Penempatan" :loading="saving" @close="showEnrollModal = false" @submit="submitEnroll">
      <AppFormSection title="Penempatan Rombel">
        <AppSelect v-model="enrollForm.student_id" label="Pilih Siswa" searchable :options="students.map((s) => ({ value: s.id, label: `${s.name} (${s.nisn})` }))" />
        <AppSelect v-model="enrollForm.classroom_id" label="Kelas / Rombel" :options="classrooms.map((c) => ({ value: c.id, label: c.name }))" />
      </AppFormSection>
    </AppFormModal>

    <AppDetailModal :open="Boolean(detailStudent)" title="Profil Siswa" :profile="detailProfile" :sections="detailSections" @close="detailStudent = null" />
  </section>
</template>
