<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { ClipboardCheck, HeartPulse, Printer, RefreshCw, Stethoscope, UserPlus, Users } from 'lucide-vue-next';
import { AppCheckbox, AppDataTable, AppFormModal, AppFormSection, AppModal, AppSelect, AppTableWidgetMenu, AppTextArea, AppTextField } from '@/components/ui';
import { apiFetch, executePrint, formatIdr, hasPermission, refreshPrintStatus } from '@/lib/api';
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

const advancedFilters = createPatientAdvanceFilterState();
const searchQuery = useHeaderSearch({
  placeholder: 'Cari no. kunjungan, pasien, alamat, no. RM, no. KTP, poli, atau dokter...',
  advancedTitle: 'Mode Advance · Cari Pasien Kunjungan',
  advancedSubtitle:
    'Cari pasien tanpa No. KTP atau No. RM menggunakan kombinasi nama, alamat, tgl lahir, atau no. HP.',
  advancedFields: PATIENT_ADVANCE_SEARCH_FIELDS,
  advancedValues: advancedFilters,
  advancedMatchCount: () => filteredEncounters.value.length,
});

const patientLookup = usePatientLookup();
const patients = patientLookup.patients;
const encounters = ref<any[]>([]);
const schedulesToday = ref<any[]>([]);
const units = ref<any[]>([]);
const doctors = ref<any[]>([]);
const items = ref<any[]>([]);
const services = ref<any[]>([]);
const requireAssessment = ref(false);
const error = ref('');
const notice = ref('');

const showPatientModal = ref(false);
const showEncounterModal = ref(false);

function resetEncounterModalForm() {
  error.value = '';
  encForm.patient_id = '';
  encForm.chief_complaint = '';
}

function openEncounterModal() {
  resetEncounterModalForm();
  showEncounterModal.value = true;
}

function closeEncounterModal() {
  showEncounterModal.value = false;
  resetEncounterModalForm();
}

useHeaderCreateActions(() => [
  {
    id: 'encounter',
    label: 'Daftarkan Kunjungan',
    subtitle: 'Registrasi kunjungan rawat jalan baru',
    icon: Stethoscope,
    onClick: openEncounterModal,
  },
  {
    id: 'patient',
    label: 'Tambah Pasien Baru',
    subtitle: 'Registrasi rekam medis pasien baru',
    icon: UserPlus,
    onClick: () => {
      showPatientModal.value = true;
    },
  },
]);
const rmeTab = ref<'soap' | 'order' | 'rx'>('soap');

const encForm = reactive({
  patient_id: '' as string | number,
  doctor_schedule_id: '' as string | number,
  unit_id: '' as string | number,
  doctor_id: '' as string | number,
  chief_complaint: '',
});

const assessEncounter = ref<any>(null);
const assessForm = reactive({
  height_cm: '' as string | number,
  weight_kg: '' as string | number,
  systolic_bp: '' as string | number,
  diastolic_bp: '' as string | number,
  heart_rate: '' as string | number,
  temperature_c: '' as string | number,
  respiratory_rate: '' as string | number,
  spo2: '' as string | number,
  pain_scale: 0,
  allergies: '',
  chief_complaint: '',
  nursing_notes: '',
});

const activeEncounter = ref<any>(null);
const soapForm = reactive({ subjective: '', objective: '', assessment: '', plan: '', finalize: true });
const serviceOrderForm = reactive({ service_id: '' as string | number, qty: 1, result_notes: '' });
const rxMode = ref<'standard' | 'compound'>('standard');
const rxItem = reactive({ item_id: '' as string | number, qty: 1, dosage_instruction: '3x1 sesudah makan' });
const compoundForm = reactive({
  compound_name: 'Puyer Demam Anak',
  qty: 10,
  compound_unit: 'Bungkus',
  dosage_instruction: '3x1 bungkus sesudah makan',
  ingredients: [{ item_id: '' as string | number, qty: 2 }],
});

const medicineItems = computed(() => items.value.filter((i) => i.category === 'medicine' && i.is_active));
const readyCount = computed(() => encounters.value.filter((e) => e.status === 'ready_for_doctor').length);
const completedCount = computed(() => encounters.value.filter((e) => e.status === 'completed' || e.status === 'billed').length);

useHeaderWidgets(() => {
  const totalEnc = encounters.value.length;
  const readyPct = totalEnc > 0 ? Math.round((readyCount.value / totalEnc) * 100) : 0;
  const donePct = totalEnc > 0 ? Math.round((completedCount.value / totalEnc) * 100) : 0;
  return [
    {
      id: 'encounters',
      label: 'Total Kunjungan',
      value: totalEnc,
      meta: 'Terdaftar di poli',
      tone: 'blue',
      icon: Stethoscope,
    },
    {
      id: 'ready',
      label: 'Siap Diperiksa Dokter',
      value: readyCount.value,
      meta: 'Asesmen awal selesai',
      tone: 'pink',
      icon: HeartPulse,
      progressPercent: readyPct,
      progressLabel: `${readyCount.value} / ${totalEnc} (${readyPct}%)`,
    },
    {
      id: 'completed',
      label: 'Selesai / Billed',
      value: completedCount.value,
      meta: 'SOAP terfinalisasi',
      tone: 'mint',
      icon: ClipboardCheck,
      progressPercent: donePct,
      progressLabel: `${completedCount.value} / ${totalEnc} (${donePct}%)`,
    },
    {
      id: 'patients',
      label: 'Master Pasien',
      value: patients.value.length,
      meta: 'Rekam medis terdaftar',
      tone: 'lavender',
      icon: Users,
    },
  ];
});
const filteredEncounters = computed(() => {
  const q = searchQuery.value;
  return encounters.value.filter((e) =>
    matchesPatientAdvance(e.patient, q, advancedFilters, [e.encounter_no, e.unit?.name, e.doctor?.name]),
  );
});

async function loadAll() {
  error.value = '';
  try {
    const [patRes, encRes, hrisRes, pracRes, invRes, svcRes] = await Promise.all([
      apiFetch<{ patients: any[] }>('/api/patients'),
      apiFetch<{ encounters: any[]; require_initial_assessment_before_soap: boolean }>('/api/encounters'),
      apiFetch<{ units: any[]; staff: any[] }>('/api/hris'),
      apiFetch<{ practicing_doctors: any[] }>('/api/hris/practicing-doctors'),
      apiFetch<{ items: any[] }>('/api/inventory'),
      apiFetch<{ services: any[] }>('/api/services'),
    ]);
    patients.value = patRes.patients;
    encounters.value = encRes.encounters;
    requireAssessment.value = encRes.require_initial_assessment_before_soap;
    units.value = hrisRes.units.filter((u) => u.unit_type === 'poli' || u.unit_type === 'igd');
    doctors.value = hrisRes.staff.filter((s) => s.profession === 'dokter');
    schedulesToday.value = pracRes.practicing_doctors || [];
    items.value = invRes.items;
    services.value = (svcRes.services || []).filter((s) => s.is_active);

    if (!encForm.doctor_schedule_id && schedulesToday.value.length) encForm.doctor_schedule_id = schedulesToday.value[0].id;
    if (!encForm.unit_id && units.value.length) encForm.unit_id = units.value[0].id;
    if (!encForm.doctor_id && doctors.value.length) encForm.doctor_id = doctors.value[0].id;
    if (!rxItem.item_id && medicineItems.value.length) rxItem.item_id = medicineItems.value[0].id;
    if (!compoundForm.ingredients[0].item_id && medicineItems.value.length) compoundForm.ingredients[0].item_id = medicineItems.value[0].id;
    if (!serviceOrderForm.service_id && services.value.length) serviceOrderForm.service_id = services.value[0].id;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function handlePatientSaved(patient: any, message: string) {
  if (patient && !patients.value.some((p) => p.id === patient.id)) {
    patients.value.unshift(patient);
  }
  if (patient?.id && showEncounterModal.value) {
    encForm.patient_id = patient.id;
  }
  notice.value = message;
  await loadAll();
}

async function createEncounter() {
  error.value = '';
  if (!encForm.patient_id) {
    error.value = 'Cari dan pilih pasien terlebih dahulu (No. RM, nama, alamat, atau no. KTP).';
    return;
  }
  try {
    const sched = schedulesToday.value.find((s) => s.id === Number(encForm.doctor_schedule_id));
    await apiFetch('/api/encounters', {
      method: 'POST',
      body: JSON.stringify({
        patient_id: Number(encForm.patient_id),
        doctor_schedule_id: sched ? sched.id : null,
        unit_id: sched ? sched.unit_id : Number(encForm.unit_id),
        doctor_id: sched ? sched.staff_id : (encForm.doctor_id ? Number(encForm.doctor_id) : null),
        chief_complaint: encForm.chief_complaint,
      }),
    });
    encForm.patient_id = '';
    encForm.chief_complaint = '';
    showEncounterModal.value = false;
    notice.value = 'Kunjungan dibuka (menunggu Asesmen Awal / Pemeriksaan).';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function openAssessment(enc: any) {
  assessEncounter.value = enc;
  const a = enc.initial_assessment;
  assessForm.height_cm = a?.height_cm ?? '';
  assessForm.weight_kg = a?.weight_kg ?? '';
  assessForm.systolic_bp = a?.systolic_bp ?? '';
  assessForm.diastolic_bp = a?.diastolic_bp ?? '';
  assessForm.heart_rate = a?.heart_rate ?? '';
  assessForm.temperature_c = a?.temperature_c ?? '';
  assessForm.respiratory_rate = a?.respiratory_rate ?? '';
  assessForm.spo2 = a?.spo2 ?? '';
  assessForm.pain_scale = a?.pain_scale ?? 0;
  assessForm.allergies = a?.allergies ?? '';
  assessForm.chief_complaint = a?.chief_complaint ?? enc.chief_complaint ?? '';
  assessForm.nursing_notes = a?.nursing_notes ?? '';
}

async function saveAssessment() {
  if (!assessEncounter.value) return;
  error.value = '';
  try {
    await apiFetch(`/api/encounters/${assessEncounter.value.id}/assessment`, {
      method: 'POST',
      body: JSON.stringify({
        height_cm: assessForm.height_cm ? Number(assessForm.height_cm) : null,
        weight_kg: assessForm.weight_kg ? Number(assessForm.weight_kg) : null,
        systolic_bp: assessForm.systolic_bp ? Number(assessForm.systolic_bp) : null,
        diastolic_bp: assessForm.diastolic_bp ? Number(assessForm.diastolic_bp) : null,
        heart_rate: assessForm.heart_rate ? Number(assessForm.heart_rate) : null,
        temperature_c: assessForm.temperature_c ? Number(assessForm.temperature_c) : null,
        respiratory_rate: assessForm.respiratory_rate ? Number(assessForm.respiratory_rate) : null,
        spo2: assessForm.spo2 ? Number(assessForm.spo2) : null,
        pain_scale: Number(assessForm.pain_scale),
        allergies: assessForm.allergies || null,
        chief_complaint: assessForm.chief_complaint,
        nursing_notes: assessForm.nursing_notes || null,
      }),
    });
    notice.value = 'Asesmen awal tersimpan — pasien siap diperiksa dokter.';
    assessEncounter.value = null;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function openSoap(enc: any) {
  activeEncounter.value = enc;
  soapForm.subjective = enc.soap_note?.subjective || enc.initial_assessment?.chief_complaint || '';
  soapForm.objective = enc.soap_note?.objective || '';
  soapForm.assessment = enc.soap_note?.assessment || '';
  soapForm.plan = enc.soap_note?.plan || '';
  soapForm.finalize = true;
}

async function saveSoap() {
  if (!activeEncounter.value) return;
  error.value = '';
  try {
    await apiFetch(`/api/encounters/${activeEncounter.value.id}/soap`, { method: 'POST', body: JSON.stringify(soapForm) });
    notice.value = soapForm.finalize ? 'SOAP difinalisasi & rekam medis diperbarui.' : 'Draft SOAP disimpan.';
    await refreshPrintStatus();
    await loadAll();
    activeEncounter.value = encounters.value.find((e) => e.id === activeEncounter.value.id) || null;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function orderService() {
  if (!activeEncounter.value) return;
  error.value = '';
  try {
    const res = await apiFetch<{ order: any }>(`/api/encounters/${activeEncounter.value.id}/services`, {
      method: 'POST',
      body: JSON.stringify({
        service_id: Number(serviceOrderForm.service_id),
        qty: Number(serviceOrderForm.qty),
        result_notes: serviceOrderForm.result_notes || null,
      }),
    });
    serviceOrderForm.result_notes = '';
    const q = res.order.supporting_queue?.queue_number ? ` · Antrean: ${res.order.supporting_queue.queue_number}` : '';
    notice.value = `Order ${res.order.service?.name} ditambahkan${q}.`;
    await loadAll();
    activeEncounter.value = encounters.value.find((e) => e.id === activeEncounter.value.id) || null;
  } catch (err: any) {
    error.value = err.message;
  }
}

function addCompoundIngredient() {
  compoundForm.ingredients.push({ item_id: medicineItems.value[0]?.id || '', qty: 1 });
}

async function addPrescription() {
  if (!activeEncounter.value) return;
  error.value = '';
  try {
    const itemPayload = rxMode.value === 'compound'
      ? {
          is_compound: true,
          compound_name: compoundForm.compound_name,
          qty: Number(compoundForm.qty),
          compound_unit: compoundForm.compound_unit,
          dosage_instruction: compoundForm.dosage_instruction,
          ingredients: compoundForm.ingredients.map((i) => ({ item_id: Number(i.item_id), qty: Number(i.qty) })),
        }
      : {
          is_compound: false,
          item_id: Number(rxItem.item_id),
          qty: Number(rxItem.qty),
          dosage_instruction: rxItem.dosage_instruction,
        };

    await apiFetch('/api/prescriptions', {
      method: 'POST',
      body: JSON.stringify({ encounter_id: activeEncounter.value.id, items: [itemPayload] }),
    });
    notice.value = 'Resep dikirim ke Farmasi.';
    await loadAll();
    activeEncounter.value = encounters.value.find((e) => e.id === activeEncounter.value.id) || null;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function printResume(enc: any) {
  error.value = '';
  try {
    await executePrint('soap_resume', enc.id);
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

    <AppDataTable
      title="Kunjungan Rawat Jalan"
      :badge="`${filteredEncounters.length} Kunjungan`"
      :is-empty="filteredEncounters.length === 0"
      empty-text="Belum ada kunjungan rawat jalan yang cocok."
      :shown-count="filteredEncounters.length"
      :total-count="encounters.length"
      item-label="kunjungan"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
        <AppTableWidgetMenu />
      </template>
      <template #head>
        <tr><th>No. Kunjungan</th><th>Pasien</th><th>Poli, Ruang &amp; Dokter</th><th>Status</th><th>Asesmen &amp; SOAP</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="e in filteredEncounters" :key="e.id">
          <td><code>{{ e.encounter_no }}</code></td>
          <td><strong>{{ e.patient?.name }}</strong><div class="sub mono-num">{{ e.patient?.mrn }}</div></td>
          <td>{{ e.unit?.name }} ({{ e.room?.name || '-' }})<div class="sub">{{ e.doctor?.name || '-' }}</div></td>
          <td><span class="pill-badge" :data-tone="e.status === 'ready_for_doctor' ? 'blue' : (e.status === 'completed' || e.status === 'billed' ? 'mint' : 'yellow')">{{ e.status }}</span></td>
          <td>
            <span class="pill-badge" :data-tone="e.initial_assessment ? 'mint' : 'pink'">Asesmen: {{ e.initial_assessment ? 'Sudah' : 'Belum' }}</span>
            <div class="sub">SOAP: {{ e.soap_note?.is_finalized ? 'Final' : 'Belum/Draft' }} · Layanan: {{ e.services?.length || 0 }}</div>
          </td>
          <td class="row-actions">
            <button v-if="hasPermission('rajal.soap')" type="button" class="btn-small" @click="openAssessment(e)">Asesmen</button>
            <button v-if="hasPermission('rajal.soap')" type="button" class="btn-small" @click="openSoap(e)">SOAP &amp; Order</button>
            <button type="button" class="btn-small" @click="printResume(e)"><Printer :size="12" /> Resume</button>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <PatientFormModal
      :open="showPatientModal"
      :nested="showEncounterModal"
      @close="showPatientModal = false"
      @saved="handlePatientSaved"
    />

    <AppModal :open="showEncounterModal" title="Buka Kunjungan Rawat Jalan" @close="closeEncounterModal">
      <form id="rajal-enc-form" class="form-stack" @submit.prevent="createEncounter">
        <PatientSearchPicker
          v-model="encForm.patient_id"
          :lookup="patientLookup"
          :allow-create="hasPermission('patients.manage')"
          @create="showPatientModal = true"
        />
        <AppSelect
          v-model="encForm.doctor_schedule_id"
          label="Jadwal Dokter & Ruangan Praktik"
          searchable
          :options="schedulesToday.map((s) => ({ value: s.id, label: `${s.staff?.name} · ${s.unit?.name}`, subtitle: `${s.room?.name || '-'} (${s.start_time}-${s.end_time})` }))"
        />
        <AppTextField v-model.trim="encForm.chief_complaint" label="Keluhan Awal Pasien" placeholder="Ringkasan keluhan saat registrasi" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="closeEncounterModal">Batal</button>
        <button type="submit" form="rajal-enc-form" class="btn-primary">Daftarkan Kunjungan</button>
      </template>
    </AppModal>

    <AppFormModal
      :open="Boolean(assessEncounter)"
      :title="`Asesmen Awal — ${assessEncounter?.encounter_no || ''}`"
      submit-label="Simpan Asesmen Awal"
      @close="assessEncounter = null"
      @submit="saveAssessment"
    >
      <template v-if="assessEncounter">
        <AppFormSection title="1. Antropometri & Tekanan Darah">
          <AppTextField v-model="assessForm.height_cm" type="number" step="0.1" unit="cm" label="Tinggi Badan" placeholder="Contoh: 168" />
          <AppTextField v-model="assessForm.weight_kg" type="number" step="0.1" unit="kg" label="Berat Badan" placeholder="Contoh: 64" />
          <AppTextField v-model="assessForm.systolic_bp" type="number" unit="mmHg" label="TD Sistol" placeholder="Contoh: 120" />
          <AppTextField v-model="assessForm.diastolic_bp" type="number" unit="mmHg" label="TD Diastol" placeholder="Contoh: 80" />
        </AppFormSection>

        <AppFormSection title="2. Pengamatan Klinis (Nadi, Suhu, SpO₂, Nyeri)">
          <AppTextField v-model="assessForm.heart_rate" type="number" unit="x/mnt" label="Nadi" placeholder="Contoh: 80" />
          <AppTextField v-model="assessForm.respiratory_rate" type="number" unit="x/mnt" label="Respirasi" placeholder="Contoh: 18" />
          <AppTextField v-model="assessForm.temperature_c" type="number" step="0.1" unit="°C" label="Suhu Tubuh" placeholder="Contoh: 36.6" />
          <AppTextField v-model="assessForm.spo2" type="number" unit="%" label="SpO₂" placeholder="Contoh: 99" />
          <AppTextField v-model="assessForm.pain_scale" type="number" min="0" max="10" unit="/10" label="Skala Nyeri" />
        </AppFormSection>

        <AppFormSection title="3. Keluhan Utama, Alergi & Catatan">
          <AppTextArea v-model="assessForm.chief_complaint" label="Keluhan Utama *" placeholder="Deskripsikan keluhan utama pasien" :rows="2" required />
          <AppTextField v-model="assessForm.allergies" label="Riwayat Alergi" placeholder="Tidak ada / Obat..." guide-text="Tampil sebagai peringatan merah di Farmasi" />
          <AppTextArea v-model="assessForm.nursing_notes" label="Catatan Keperawatan" placeholder="Observasi tambahan perawat (opsional)" :rows="2" />
        </AppFormSection>
      </template>
    </AppFormModal>

    <AppModal :open="Boolean(activeEncounter)" wide :title="`RME Dokter — ${activeEncounter?.encounter_no || ''}`" @close="activeEncounter = null">
      <div v-if="activeEncounter" class="form-stack">
        <div v-if="activeEncounter.initial_assessment" class="assessment-summary">
          <strong>Baseline Perawat:</strong>
          TB {{ activeEncounter.initial_assessment.height_cm || '-' }} cm ·
          BB {{ activeEncounter.initial_assessment.weight_kg || '-' }} kg (BMI {{ activeEncounter.initial_assessment.bmi || '-' }}) ·
          TD {{ activeEncounter.initial_assessment.systolic_bp || '-' }}/{{ activeEncounter.initial_assessment.diastolic_bp || '-' }} mmHg ·
          Suhu {{ activeEncounter.initial_assessment.temperature_c || '-' }}°C ·
          <strong>Alergi: {{ activeEncounter.initial_assessment.allergies || 'Tidak ada' }}</strong>
        </div>
        <p v-else class="sub">Asesmen awal belum diisi. {{ requireAssessment ? '(Kebijakan RS mewajibkan asesmen awal sebelum finalisasi SOAP)' : '' }}</p>

        <AppTabs
          v-model="rmeTab"
          :items="[
            { value: 'soap', label: 'Catatan SOAP', count: activeEncounter.soap_note?.is_finalized ? 'Final' : undefined },
            { value: 'order', label: 'Order Tindakan', count: activeEncounter.services?.length || 0 },
            { value: 'rx', label: 'Resep Obat', count: activeEncounter.prescriptions?.length || 0 },
          ]"
          aria-label="Bagian RME Dokter"
        />

        <div v-if="rmeTab === 'soap'" class="form-stack">
          <AppTextArea v-model="soapForm.subjective" label="Subjective (S)" placeholder="Anamnesis & keluhan pasien" :rows="2" />
          <AppTextArea v-model="soapForm.objective" label="Objective (O)" placeholder="Pemeriksaan fisik & tanda vital" :rows="2" />
          <AppTextArea v-model="soapForm.assessment" label="Assessment (A)" placeholder="Diagnosis kerja / ICD-10" :rows="2" />
          <AppTextArea v-model="soapForm.plan" label="Plan (P)" placeholder="Rencana terapi, tindakan & edukasi" :rows="2" />
          <AppCheckbox v-model="soapForm.finalize" label="Finalisasi SOAP & perbarui rekam medis" />
        </div>

        <div v-else-if="rmeTab === 'order'" class="form-stack">
          <AppSelect
            v-model="serviceOrderForm.service_id"
            label="Pilih Tindakan / Penunjang"
            searchable
            :options="services.map((sv) => ({ value: sv.id, label: `[${sv.category}] ${sv.name}`, subtitle: formatIdr(sv.total_price_idr) }))"
          />
          <AppTextField v-model.number="serviceOrderForm.qty" type="number" min="1" label="Jumlah Layanan" :clearable="false" />
          <AppTextField v-model="serviceOrderForm.result_notes" label="Indikasi Klinis" placeholder="Catatan untuk unit pelaksana..." />
          <div v-if="activeEncounter.services?.length" class="form-section">
            <div class="form-section-head">
              <span class="form-section-title">Order Tercatat ({{ activeEncounter.services.length }})</span>
            </div>
            <div v-for="sv in activeEncounter.services" :key="sv.id" class="sub" style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px dashed var(--border-soft)">
              <span>{{ sv.service?.name || 'Layanan' }}</span>
              <span>×{{ sv.qty }} ({{ sv.status }})</span>
            </div>
          </div>
        </div>

        <div v-else-if="rmeTab === 'rx'" class="form-stack">
          <AppTabs
            v-model="rxMode"
            :items="[
              { value: 'standard', label: 'Obat Standar' },
              { value: 'compound', label: 'Obat Racikan' },
            ]"
            aria-label="Mode Resep Obat"
          />

          <template v-if="rxMode === 'standard'">
            <AppSelect
              v-model="rxItem.item_id"
              label="Pilih Obat / Sediaan"
              searchable
              :options="medicineItems.map((m) => ({ value: m.id, label: m.name, subtitle: `${m.drug_class} · Stok: ${m.stock_qty} ${m.unit_label}` }))"
            />
            <AppTextField v-model.number="rxItem.qty" type="number" min="1" label="Jumlah (Qty)" :clearable="false" />
            <AppTextField v-model="rxItem.dosage_instruction" label="Aturan Pakai (Signa)" placeholder="3×1 sesudah makan" />
          </template>

          <template v-else>
            <AppTextField v-model="compoundForm.compound_name" label="Nama Racikan *" placeholder="Pulveres Batuk Anak" required />
            <AppTextField v-model="compoundForm.dosage_instruction" label="Signa Racikan" placeholder="3×1 bungkus" />
            <AppTextField v-model.number="compoundForm.qty" type="number" min="1" label="Jumlah Kemasan" />
            <AppTextField v-model="compoundForm.compound_unit" label="Satuan Kemasan" placeholder="bungkus / kapsul" />
            <div class="divider"></div>
            <div v-for="(ing, idx) in compoundForm.ingredients" :key="idx" class="form-stack" style="padding:10px;border:1px solid var(--border-soft);border-radius:var(--radius-md)">
              <AppSelect
                v-model="ing.item_id"
                :label="`Bahan Racikan #${idx + 1}`"
                searchable
                :options="medicineItems.map((m) => ({ value: m.id, label: m.name, subtitle: `Stok: ${m.stock_qty} ${m.unit_label}` }))"
              />
              <AppTextField v-model.number="ing.qty" type="number" min="1" label="Jumlah Bahan" :clearable="false" />
            </div>
            <button type="button" class="btn-small" style="align-self:flex-start" @click="addCompoundIngredient">+ Tambah Bahan Racikan</button>
          </template>

          <div v-if="activeEncounter.prescriptions?.length" class="form-section">
            <div class="form-section-head">
              <span class="form-section-title">Resep Tercatat ({{ activeEncounter.prescriptions.length }})</span>
            </div>
            <div v-for="rx in activeEncounter.prescriptions" :key="rx.id" class="sub" style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px dashed var(--border-soft)">
              <code>{{ rx.prescription_no }}</code>
              <span>{{ rx.items?.length || 0 }} item ({{ rx.status }})</span>
            </div>
          </div>
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="activeEncounter = null">Tutup RME</button>
        <button
          type="button"
          class="btn-save"
          @click="
            rmeTab === 'soap'
              ? saveSoap()
              : rmeTab === 'order'
                ? orderService()
                : addPrescription()
          "
        >
          {{ rmeTab === 'soap' ? 'Simpan SOAP' : rmeTab === 'order' ? 'Kirim Order' : 'Kirim Resep' }}
        </button>
      </template>
    </AppModal>
  </section>
</template>
