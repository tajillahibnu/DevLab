<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { CreditCard, Eye, IdCard, Pencil, Trash2, UserPlus, Users } from 'lucide-vue-next';
import {
  AppDataTable,
  AppDetailModal,
  AppFilterBar,
  AppRowMenu,
  AppSelect,
  type AppRowMenuItem,
  type DetailProfile,
  type DetailSection,
} from '@/components/ui';
import { apiFetch, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import {
  PATIENT_ADVANCE_SEARCH_FIELDS,
  createPatientAdvanceFilterState,
  matchesPatientAdvance,
  useHeaderSearch,
} from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';
import { useInfiniteSlice } from '@/lib/useInfiniteSlice';
import PatientFormModal from '../components/PatientFormModal.vue';

const advancedFilters = createPatientAdvanceFilterState();
const searchQuery = useHeaderSearch({
  placeholder: 'Cari no. RM, nama, alamat, no. KTP, BPJS, atau alamat + nama...',
  advancedTitle: 'Mode Advance · Cari Data Pasien',
  advancedSubtitle:
    'Cari pasien yang lupa No. KTP & No. RM dengan mengombinasikan nama, alamat, tanggal lahir, atau no. HP.',
  advancedFields: PATIENT_ADVANCE_SEARCH_FIELDS,
  advancedValues: advancedFilters,
  advancedMatchCount: () => filteredPatients.value.length,
});

const patients = ref<any[]>([]);
const loading = ref(false);
const error = ref('');
const notice = ref('');
const showPatientModal = ref(false);
const editingPatient = ref<any | null>(null);
const detailPatient = ref<any | null>(null);

const filters = reactive({
  gender: '',
  bpjs: '',
});

function openCreatePatient() {
  editingPatient.value = null;
  showPatientModal.value = true;
}

function openEditPatient(p: any) {
  editingPatient.value = p;
  showPatientModal.value = true;
}

function closePatientModal() {
  showPatientModal.value = false;
  editingPatient.value = null;
}

function patientRowActions(p: any): AppRowMenuItem[] {
  const actions: AppRowMenuItem[] = [
    {
      id: 'detail',
      label: 'Detail',
      icon: Eye,
      onClick: () => {
        detailPatient.value = p;
      },
    },
  ];
  if (hasPermission('patients.manage')) {
    actions.push(
      { id: 'edit', label: 'Edit', icon: Pencil, onClick: () => openEditPatient(p) },
      { id: 'delete', label: 'Hapus', icon: Trash2, danger: true, onClick: () => deletePatient(p) },
    );
  }
  return actions;
}

useHeaderCreateActions(() =>
  hasPermission('patients.manage')
    ? [
        {
          id: 'patient',
          label: 'Tambah Pasien Baru',
          subtitle: 'Registrasi rekam medis pasien baru',
          icon: UserPlus,
          onClick: openCreatePatient,
        },
      ]
    : [],
);

const filteredPatients = computed(() => {
  const q = searchQuery.value;
  return patients.value.filter((p) => {
    if (filters.gender && p.gender !== filters.gender) return false;
    if (filters.bpjs === 'yes' && !p.bpjs_number) return false;
    if (filters.bpjs === 'no' && p.bpjs_number) return false;
    return matchesPatientAdvance(p, q, advancedFilters);
  });
});

const patientSlice = useInfiniteSlice(filteredPatients, 25);

const nikCount = computed(() => patients.value.filter((p) => Boolean(p.nik)).length);
const bpjsCount = computed(() => patients.value.filter((p) => Boolean(p.bpjs_number)).length);

useHeaderWidgets(() => {
  const total = patients.value.length;
  const nikPct = total > 0 ? Math.round((nikCount.value / total) * 100) : 0;
  const bpjsPct = total > 0 ? Math.round((bpjsCount.value / total) * 100) : 0;
  return [
    {
      id: 'total-patients',
      label: 'Total Pasien Terdaftar',
      value: total,
      meta: 'Master Rekam Medis (RM)',
      tone: 'mint',
      icon: Users,
    },
    {
      id: 'nik-patients',
      label: 'Teridentifikasi NIK',
      value: nikCount.value,
      meta: 'Siap verifikasi Kiosk & SatuSehat',
      tone: 'blue',
      icon: IdCard,
      progressPercent: nikPct,
      progressLabel: `${nikCount.value} / ${total} (${nikPct}%)`,
    },
    {
      id: 'bpjs-patients',
      label: 'Peserta BPJS',
      value: bpjsCount.value,
      meta: 'Nomor kartu terdaftar',
      tone: 'lavender',
      icon: CreditCard,
      progressPercent: bpjsPct,
      progressLabel: `${bpjsCount.value} / ${total} (${bpjsPct}%)`,
    },
  ];
});

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const res = await apiFetch<{ patients: any[] }>('/api/patients');
    patients.value = res.patients || [];
  } catch (err: any) {
    error.value = err.message || 'Gagal memuat data pasien.';
  } finally {
    loading.value = false;
  }
}

function formatBirthDate(value?: string | null): string {
  if (!value) return '-';
  return String(value).slice(0, 10);
}

function formatAge(value?: string | null): string {
  if (!value) return '';
  const dob = new Date(String(value));
  if (Number.isNaN(dob.getTime())) return '';
  const now = new Date();
  let age = now.getUTCFullYear() - dob.getUTCFullYear();
  const monthDiff = now.getUTCMonth() - dob.getUTCMonth();
  if (monthDiff < 0 || (monthDiff === 0 && now.getUTCDate() < dob.getUTCDate())) {
    age -= 1;
  }
  return age >= 0 ? `${age} thn` : '';
}

function patientDemographicsSubtitle(p: any): string {
  const genderLabel = p?.gender === 'P' ? 'Perempuan' : 'Laki-laki';
  const ageLabel = formatAge(p?.birth_date);
  return [genderLabel, ageLabel].filter(Boolean).join(' • ');
}

const detailPatientProfile = computed<DetailProfile | null>(() => {
  const p = detailPatient.value;
  if (!p) return null;
  return {
    name: p.name || 'Pasien',
    code: p.mrn || '',
    subtitle: patientDemographicsSubtitle(p),
    badge: p.bpjs_number ? 'Peserta BPJS' : 'Pasien Umum',
    badgeTone: p.bpjs_number ? 'teal' : 'neutral',
  };
});

const detailPatientSections = computed<DetailSection[]>(() => {
  const p = detailPatient.value;
  if (!p) return [];
  const birth = formatBirthDate(p.birth_date);
  const ageLabel = formatAge(p.birth_date);
  const birthDisplay = birth !== '-' && ageLabel ? `${birth} (${ageLabel})` : birth;
  return [
    {
      key: 'biodata',
      title: '1. Biodata & Kontak',
      tabLabel: 'Biodata & Kontak',
      rows: [
        { label: 'Nama Lengkap', value: p.name },
        { label: 'Jenis Kelamin', value: p.gender === 'P' ? 'Perempuan' : 'Laki-laki' },
        { label: 'Tanggal Lahir', value: birthDisplay, mono: true },
        { label: 'No. HP / WhatsApp', value: p.phone, copyable: true },
        { label: 'Alamat Domisili', value: p.address },
      ],
    },
    {
      key: 'dokumen',
      title: '2. Dokumen & Penjamin',
      tabLabel: 'Dokumen & Penjamin',
      rows: [
        { label: 'No. Rekam Medis', value: p.mrn, mono: true, copyable: true },
        { label: 'NIK KTP', value: p.nik, mono: true, copyable: true },
        { label: 'No. Kartu BPJS', value: p.bpjs_number, mono: true, copyable: true },
        {
          label: 'Jenis Penjamin',
          value: p.bpjs_number ? 'BPJS Kesehatan' : 'Umum / Mandiri',
          badge: p.bpjs_number ? 'Aktif' : 'Umum',
          badgeTone: p.bpjs_number ? 'teal' : 'neutral',
        },
      ],
    },
  ];
});

function openEditFromDetail() {
  const target = detailPatient.value;
  detailPatient.value = null;
  if (target) openEditPatient(target);
}

async function deletePatient(p: any) {
  if (!window.confirm(`Hapus data pasien ${p.name} (${p.mrn})?`)) return;
  error.value = '';
  try {
    const res = await apiFetch<{ message?: string }>(`/api/patients/${p.id}`, { method: 'DELETE' });
    notice.value = res.message || `Data pasien ${p.name} berhasil dihapus.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message || 'Gagal menghapus data pasien.';
  }
}

async function handlePatientSaved(_patient: any, message: string) {
  notice.value = message;
  await loadAll();
}

onMounted(loadAll);
</script>

<template>
  <section class="stack">
    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <AppDataTable
      title="Master Pasien & Rekam Medis"
      :badge="`${filteredPatients.length} Pasien`"
      :is-empty="patientSlice.visibleItems.value.length === 0"
      empty-text="Belum ada data pasien yang cocok dengan filter."
      :shown-count="patientSlice.shownCount.value"
      :total-count="patientSlice.totalCount.value"
      :has-more="patientSlice.hasMore.value"
      item-label="pasien"
      :set-sentinel="(el) => (patientSlice.sentinelRef.value = el)"
    >
      <template #filters>
        <AppFilterBar
          :has-active="Boolean(filters.gender || filters.bpjs)"
          :loading="loading"
          @reset="filters.gender = ''; filters.bpjs = ''"
          @reload="loadAll"
        >
          <AppSelect
            v-model="filters.gender"
            variant="filter"
            prefix-label="Gender"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'L', label: 'Laki-laki' },
              { value: 'P', label: 'Perempuan' },
            ]"
          />
          <AppSelect
            v-model="filters.bpjs"
            variant="filter"
            prefix-label="BPJS"
            :options="[
              { value: '', label: 'Semua' },
              { value: 'yes', label: 'Terdaftar' },
              { value: 'no', label: 'Non-BPJS' },
            ]"
          />
        </AppFilterBar>
      </template>

      <template #head>
        <tr>
          <th>No. RM</th>
          <th>Nama Pasien</th>
          <th>NIK / BPJS</th>
          <th>Kontak &amp; Alamat</th>
          <th style="width:64px">Aksi</th>
        </tr>
      </template>

      <template #body>
        <tr v-for="p in patientSlice.visibleItems.value" :key="p.id">
          <td><code class="mono-num">{{ p.mrn }}</code></td>
          <td>
            <strong>{{ p.name }}</strong>
            <div class="sub">{{ patientDemographicsSubtitle(p) }}</div>
          </td>
          <td class="mono-num">
            <div>NIK: {{ p.nik || '-' }}</div>
            <div class="sub">BPJS: {{ p.bpjs_number || '-' }}</div>
          </td>
          <td>
            <div>{{ p.phone || '-' }}</div>
            <div v-if="p.address" class="sub">{{ p.address }}</div>
          </td>
          <td>
            <AppRowMenu :items="patientRowActions(p)" title="Aksi Pasien" aria-label="Aksi Pasien" />
          </td>
        </tr>
      </template>

      <template #mobile>
        <article v-for="p in patientSlice.visibleItems.value" :key="`mp-${p.id}`" class="m-card">
          <div class="m-card-head">
            <div>
              <strong>{{ p.name }}</strong>
              <span class="m-card-sub"><code class="mono-num">{{ p.mrn }}</code> · {{ patientDemographicsSubtitle(p) }}</span>
            </div>
            <div style="display:flex;align-items:center;gap:6px">
              <span class="pill-badge" :data-tone="p.bpjs_number ? 'mint' : 'blue'">
                {{ p.bpjs_number ? 'BPJS' : 'Umum' }}
              </span>
              <AppRowMenu :items="patientRowActions(p)" title="Aksi Pasien" aria-label="Aksi Pasien" />
            </div>
          </div>
          <div class="m-card-rows">
            <div class="m-card-row"><span>NIK</span><strong class="mono-num">{{ p.nik || '-' }}</strong></div>
            <div class="m-card-row"><span>HP</span><strong>{{ p.phone || '-' }}</strong></div>
            <div v-if="p.address" class="m-card-row"><span>Alamat</span><strong>{{ p.address }}</strong></div>
          </div>
        </article>
      </template>
    </AppDataTable>

    <AppDetailModal
      :open="Boolean(detailPatient)"
      :title="`Detail Pasien: ${detailPatient?.name || ''}`"
      variant="D3"
      :profile="detailPatientProfile"
      :sections="detailPatientSections"
      action-label="Edit Pasien"
      :show-action="hasPermission('patients.manage')"
      @close="detailPatient = null"
      @action="openEditFromDetail"
    />

    <PatientFormModal
      :open="showPatientModal"
      :patient="editingPatient"
      @close="closePatientModal"
      @saved="handlePatientSaved"
    />
  </section>
</template>
