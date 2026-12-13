<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Activity, FileText, Printer, RefreshCw } from 'lucide-vue-next';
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
import { apiFetch, executePrint, formatIdr, hasPermission } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';
import { useHeaderWidgets } from '@/lib/headerWidgets';

const activeTab = ref<'requests' | 'catalog'>('requests');
const searchQuery = useHeaderSearch('Cari layanan surat, legalisir, eskul, atau nama siswa...');

const services = ref<any[]>([]);
const requests = ref<any[]>([]);
const students = ref<any[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');

const showReqModal = ref(false);
const showCatalogModal = ref(false);

const reqForm = reactive({ student_id: '' as string | number, service_catalog_id: '' as string | number, result_note: '' });
const catForm = reactive({ code: '', name: '', category: 'surat' as 'surat' | 'legalisir' | 'ujian' | 'ekstrakurikuler' | 'lab', fee_idr: 0 });

const tabs = computed<AppTabItem[]>(() => [
  { value: 'requests', label: 'Permohonan Layanan', icon: FileText, count: filteredRequests.value.length },
  { value: 'catalog', label: 'Katalog Layanan', icon: Activity, count: filteredServices.value.length },
]);

useHeaderWidgets(() => [
  { id: 'srv-cat', label: 'KATALOG LAYANAN', value: services.value.length, meta: 'Surat, legalisir & eskul', tone: 'peach', icon: Activity },
  { id: 'srv-req', label: 'PERMOHONAN', value: requests.value.length, meta: 'Total pengajuan', tone: 'blue', icon: FileText },
]);

useHeaderCreateActions(() => {
  const actions = [
    { id: 'new-req', label: 'Ajukan Layanan Siswa', subtitle: 'Surat aktif, legalisir, atau eskul', icon: FileText, onClick: () => (showReqModal.value = true) },
  ];
  if (hasPermission('hris.manage')) {
    actions.push({ id: 'new-cat', label: 'Tambah Katalog Layanan', subtitle: 'Master tarif layanan akademik', icon: Activity, onClick: () => (showCatalogModal.value = true) });
  }
  return actions;
});

const filteredRequests = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return requests.value;
  return requests.value.filter((r) => [r.request_code, r.student?.name, r.catalog?.name, r.status].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)));
});

const filteredServices = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return services.value;
  return services.value.filter((s) => [s.code, s.name, s.category].filter(Boolean).some((v) => String(v).toLowerCase().includes(q)));
});

async function loadAll() {
  loading.value = true;
  error.value = '';
  try {
    const [srvRes, stRes] = await Promise.all([apiFetch('/api/services'), apiFetch('/api/students')]);
    services.value = srvRes.services || [];
    requests.value = srvRes.requests || [];
    students.value = stRes.students || [];
    if (!reqForm.student_id && students.value.length) reqForm.student_id = students.value[0].id;
    if (!reqForm.service_catalog_id && services.value.length) reqForm.service_catalog_id = services.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitRequest() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/services/requests', {
      method: 'POST',
      body: JSON.stringify({ ...reqForm, student_id: Number(reqForm.student_id), service_catalog_id: Number(reqForm.service_catalog_id) }),
    });
    reqForm.result_note = '';
    showReqModal.value = false;
    notice.value = 'Pengajuan layanan siswa dibuat.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function completeRequest(r: any) {
  error.value = '';
  try {
    await apiFetch(`/api/services/requests/${r.id}/complete`, { method: 'POST', body: JSON.stringify({ result_note: 'Selesai diproses Tata Usaha' }) });
    notice.value = `Permohonan ${r.request_code} diselesaikan.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function submitCatalog() {
  saving.value = true;
  error.value = '';
  try {
    await apiFetch('/api/services', { method: 'POST', body: JSON.stringify(catForm) });
    catForm.code = '';
    catForm.name = '';
    catForm.fee_idr = 0;
    showCatalogModal.value = false;
    notice.value = 'Layanan ditambahkan ke katalog.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  } finally {
    saving.value = false;
  }
}

async function printLetter(id: number) {
  error.value = '';
  try {
    await executePrint('service_letter', id);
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

    <AppDataTable v-if="activeTab === 'requests'" title="Permohonan Layanan & Surat Siswa" :is-empty="filteredRequests.length === 0" empty-text="Belum ada pengajuan layanan.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Kode</th><th>Siswa</th><th>Layanan</th><th>Biaya</th><th>Status</th><th>Aksi</th></tr></template>
      <template #body>
        <tr v-for="r in filteredRequests" :key="r.id">
          <td class="mono">{{ r.request_code }}</td>
          <td><strong>{{ r.student?.name }}</strong><div class="sub mono">{{ r.student?.nisn }}</div></td>
          <td>{{ r.catalog?.name }}<div class="sub">{{ r.result_note || '—' }}</div></td>
          <td class="mono">{{ formatIdr(r.fee_idr) }}</td>
          <td><span class="pill-badge" :data-tone="r.status === 'completed' ? 'mint' : 'yellow'">{{ r.status }}</span></td>
          <td>
            <div class="row-actions">
              <AppButton v-if="r.status !== 'completed' && hasPermission('academic.grade')" size="sm" variant="primary" @click="completeRequest(r)">Selesaikan</AppButton>
              <AppButton size="sm" variant="ghost" @click="printLetter(r.id)"><Printer :size="13" /></AppButton>
            </div>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <AppDataTable v-else title="Katalog Layanan Akademik & Eskul" :is-empty="filteredServices.length === 0" empty-text="Belum ada katalog layanan.">
      <template #filters><AppFilterBar :loading="loading" @reload="loadAll" /></template>
      <template #head><tr><th>Kode</th><th>Nama Layanan</th><th>Kategori</th><th>Biaya</th></tr></template>
      <template #body>
        <tr v-for="s in filteredServices" :key="s.id">
          <td class="mono">{{ s.code }}</td>
          <td><strong>{{ s.name }}</strong></td>
          <td><span class="pill-badge" data-tone="peach">{{ s.category }}</span></td>
          <td class="mono">{{ formatIdr(s.fee_idr) }}</td>
        </tr>
      </template>
    </AppDataTable>

    <AppFormModal :open="showReqModal" title="Ajukan Layanan Siswa" submit-label="Kirim Pengajuan" :loading="saving" @close="showReqModal = false" @submit="submitRequest">
      <AppFormSection title="Detail Pengajuan">
        <AppSelect v-model="reqForm.student_id" label="Siswa" searchable :options="students.map((s) => ({ value: s.id, label: `${s.name} (${s.nisn})` }))" />
        <AppSelect v-model="reqForm.service_catalog_id" label="Jenis Layanan" :options="services.map((s) => ({ value: s.id, label: `${s.name} (${formatIdr(s.fee_idr)})` }))" />
        <AppTextField v-model.trim="reqForm.result_note" label="Keperluan / Catatan" placeholder="Untuk keperluan beasiswa / lomba" />
      </AppFormSection>
    </AppFormModal>

    <AppFormModal :open="showCatalogModal" title="Tambah Katalog Layanan" submit-label="Simpan Layanan" :loading="saving" @close="showCatalogModal = false" @submit="submitCatalog">
      <AppFormSection title="Master Layanan">
        <AppTextField v-model.trim="catForm.code" label="Kode *" placeholder="SRT-02" required />
        <AppTextField v-model.trim="catForm.name" label="Nama Layanan *" required />
        <AppSelect v-model="catForm.category" label="Kategori" :options="[{ value: 'surat', label: 'Surat Keterangan' }, { value: 'legalisir', label: 'Legalisir' }, { value: 'ekstrakurikuler', label: 'Ekstrakurikuler' }, { value: 'lab', label: 'Praktikum / Lab' }]" />
        <AppTextField v-model.number="catForm.fee_idr" type="number" min="0" label="Tarif (IDR)" />
      </AppFormSection>
    </AppFormModal>
  </section>
</template>
