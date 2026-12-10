<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { ClipboardCheck, HeartPulse, Plus, Printer, RefreshCw, Search, Stethoscope, UserPlus, Users } from 'lucide-vue-next';
import { AppModal, HisCheckbox, HisGroupField, HisSelect, HisTextArea, HisTextField } from '@/components/ui';
import { apiFetch, executePrint, formatIdr, hasPermission, refreshPrintStatus } from '@/lib/api';
import { useHeaderCreateActions } from '@/lib/headerActions';
import { useHeaderSearch } from '@/lib/headerSearch';

const activeTab = ref<'encounters' | 'patients'>('encounters');
const searchQuery = useHeaderSearch('Cari kunjungan, pasien, atau no. RM...');

const patients = ref<any[]>([]);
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

useHeaderCreateActions(() => [
  {
    id: 'encounter',
    label: 'Daftarkan Kunjungan',
    subtitle: 'Registrasi kunjungan rawat jalan baru',
    icon: Stethoscope,
    onClick: () => {
      showEncounterModal.value = true;
    },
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
const patientGroupPopup = ref<'identity' | 'profile' | null>(null);
const assessGroupPopup = ref<'vitals' | 'biometry' | 'complaint' | null>(null);
const rmeGroupPopup = ref<'soap' | 'order' | 'rx' | null>(null);

const patientForm = reactive({ name: '', nik: '', bpjs_number: '', gender: 'L', birth_date: '', phone: '' });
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
const filteredEncounters = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return encounters.value;
  return encounters.value.filter((e) => `${e.encounter_no} ${e.patient?.name || ''} ${e.patient?.mrn || ''} ${e.doctor?.name || ''}`.toLowerCase().includes(q));
});
const filteredPatients = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return patients.value;
  return patients.value.filter((p) => `${p.mrn} ${p.name} ${p.nik || ''} ${p.bpjs_number || ''}`.toLowerCase().includes(q));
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

    if (!encForm.patient_id && patients.value.length) encForm.patient_id = patients.value[0].id;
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

async function createPatient() {
  error.value = '';
  try {
    await apiFetch('/api/patients', { method: 'POST', body: JSON.stringify(patientForm) });
    patientForm.name = '';
    patientForm.nik = '';
    patientForm.bpjs_number = '';
    patientForm.phone = '';
    showPatientModal.value = false;
    notice.value = 'Pasien baru berhasil didaftarkan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createEncounter() {
  error.value = '';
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
    <div class="hero-banner">
      <div>
        <span class="hero-eyebrow">RAWAT JALAN, ASESMEN AWAL & REKAM MEDIS (SOAP)</span>
        <h2>Pelayanan Klinis Pasien Terintegrasi</h2>
        <p>Alur berurutan dari registrasi pasien, triase tanda vital perawat, analisa SOAP dokter, order tindakan/penunjang, hingga resep farmasi standar Indonesia.</p>
      </div>
      <div class="hero-actions" v-if="hasPermission('patients.manage')">
        <button type="button" class="btn-pastel" @click="showPatientModal = true"><UserPlus :size="15" /> Pasien Baru</button>
        <button type="button" class="btn-secondary" @click="showEncounterModal = true"><Plus :size="15" /> Buka Kunjungan</button>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="blue"><Stethoscope :size="20" /></span>
        <div><small>TOTAL KUNJUNGAN</small><strong>{{ encounters.length }}</strong><span class="meta">Terdaftar di poli</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="pink"><HeartPulse :size="20" /></span>
        <div><small>SIAP DIPERIKSA DOKTER</small><strong>{{ readyCount }}</strong><span class="meta">Asesmen awal selesai</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="mint"><ClipboardCheck :size="20" /></span>
        <div><small>SELESAI / BILLED</small><strong>{{ completedCount }}</strong><span class="meta">SOAP terfinalisasi</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="lavender"><Users :size="20" /></span>
        <div><small>MASTER PASIEN</small><strong>{{ patients.length }}</strong><span class="meta">Rekam medis terdaftar</span></div>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <div class="tab-bar">
        <button type="button" :class="{ active: activeTab === 'encounters' }" @click="activeTab = 'encounters'">Daftar Kunjungan</button>
        <button type="button" :class="{ active: activeTab === 'patients' }" @click="activeTab = 'patients'">Master Pasien (RM)</button>
      </div>
      <div class="row-actions">
        <div class="search-wrap"><Search :size="15" color="#7A94A6" /><input v-model.trim="searchQuery" placeholder="Cari RM, nama pasien, dokter..." /></div>
        <button type="button" class="btn-secondary" @click="loadAll"><RefreshCw :size="14" /> Refresh</button>
      </div>
    </div>

    <div v-if="activeTab === 'encounters'" class="card">
      <div class="card-head"><h3>Kunjungan Rawat Jalan ({{ filteredEncounters.length }})</h3></div>
      <table class="tbl">
        <thead><tr><th>No. Kunjungan</th><th>Pasien</th><th>Poli, Ruang & Dokter</th><th>Status</th><th>Asesmen & SOAP</th><th>Aksi</th></tr></thead>
        <tbody>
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
              <button v-if="hasPermission('rajal.soap')" type="button" class="btn-small" @click="openSoap(e)">SOAP & Order</button>
              <button type="button" class="btn-small" @click="printResume(e)"><Printer :size="12" /> Resume</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-else class="card">
      <div class="card-head"><h3>Master Pasien ({{ filteredPatients.length }})</h3></div>
      <table class="tbl">
        <thead><tr><th>No. RM</th><th>Nama Pasien</th><th>NIK / BPJS</th><th>Tgl Lahir</th><th>Kontak</th></tr></thead>
        <tbody>
          <tr v-for="p in filteredPatients" :key="p.id">
            <td><code>{{ p.mrn }}</code></td>
            <td><strong>{{ p.name }}</strong> ({{ p.gender }})</td>
            <td class="mono-num">NIK: {{ p.nik || '-' }}<div class="sub">BPJS: {{ p.bpjs_number || '-' }}</div></td>
            <td class="mono-num">{{ p.birth_date || '-' }}</td>
            <td>{{ p.phone || '-' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- MODALS (worklist single-column 480px HIS dialog + Group Popup pattern) -->
    <AppModal :open="showPatientModal" title="Registrasi Pasien Baru" @close="showPatientModal = false; patientGroupPopup = null">
      <div class="form-stack">
        <HisGroupField
          title="1. Identitas Pasien (Nama, NIK / BPJS)"
          :has-data="Boolean(patientForm.name || patientForm.nik || patientForm.bpjs_number)"
          badge="Wajib"
          :items="[
            { label: 'Nama Lengkap', value: patientForm.name },
            { label: 'NIK KTP / BPJS', value: [patientForm.nik, patientForm.bpjs_number].filter(Boolean).join(' · ') || '-' },
          ]"
          @open="patientGroupPopup = 'identity'"
        />
        <HisGroupField
          title="2. Detail Profil Kelahiran & Kontak"
          :has-data="Boolean(patientForm.birth_date || patientForm.phone || patientForm.gender)"
          :items="[
            { label: 'Jenis Kelamin', value: patientForm.gender === 'P' ? 'Perempuan' : 'Laki-laki' },
            { label: 'Tanggal Lahir & HP', value: [patientForm.birth_date, patientForm.phone].filter(Boolean).join(' · ') || '-' },
          ]"
          @open="patientGroupPopup = 'profile'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showPatientModal = false; patientGroupPopup = null">Batal</button>
        <button type="button" class="btn-primary" @click="createPatient">Simpan Pasien (Auto No. RM)</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(patientGroupPopup)"
      nested
      show-back
      :title="patientGroupPopup === 'identity' ? 'Identitas Pasien' : 'Detail Profil & Kontak'"
      @back="patientGroupPopup = null"
      @close="patientGroupPopup = null"
    >
      <div v-if="patientGroupPopup === 'identity'" class="form-stack">
        <HisTextField v-model.trim="patientForm.name" label="Nama Lengkap Pasien" placeholder="Sesuai identitas resmi" required />
        <HisTextField v-model.trim="patientForm.nik" label="NIK KTP (16 Digit)" placeholder="3201..." guide-text="Digunakan untuk verifikasi Kiosk & SatuSehat" />
        <HisTextField v-model.trim="patientForm.bpjs_number" label="No. Kartu BPJS" placeholder="000..." />
      </div>
      <div v-else-if="patientGroupPopup === 'profile'" class="form-stack">
        <HisSelect
          v-model="patientForm.gender"
          label="Jenis Kelamin"
          :options="[
            { value: 'L', label: 'Laki-laki' },
            { value: 'P', label: 'Perempuan' },
          ]"
        />
        <HisTextField v-model="patientForm.birth_date" type="date" label="Tanggal Lahir" />
        <HisTextField v-model.trim="patientForm.phone" type="tel" label="No. HP / WhatsApp" placeholder="0812..." />
      </div>
      <template #footer>
        <button type="button" class="btn-primary" @click="patientGroupPopup = null">Simpan Bagian</button>
      </template>
    </AppModal>

    <AppModal :open="showEncounterModal" title="Buka Kunjungan Rawat Jalan" @close="showEncounterModal = false">
      <form id="rajal-enc-form" class="form-stack" @submit.prevent="createEncounter">
        <HisSelect
          v-model="encForm.patient_id"
          label="Pasien (No. RM / Nama)"
          searchable
          :options="patients.map((p) => ({ value: p.id, label: `${p.mrn} — ${p.name}`, subtitle: p.nik || p.bpjs_number || 'Pasien terdaftar' }))"
        />
        <HisSelect
          v-model="encForm.doctor_schedule_id"
          label="Jadwal Dokter & Ruangan Praktik"
          searchable
          :options="schedulesToday.map((s) => ({ value: s.id, label: `${s.staff?.name} · ${s.unit?.name}`, subtitle: `${s.room?.name || '-'} (${s.start_time}-${s.end_time})` }))"
        />
        <HisTextField v-model.trim="encForm.chief_complaint" label="Keluhan Awal Pasien" placeholder="Ringkasan keluhan saat registrasi" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="showEncounterModal = false">Batal</button>
        <button type="submit" form="rajal-enc-form" class="btn-primary">Daftarkan Kunjungan</button>
      </template>
    </AppModal>

    <AppModal :open="Boolean(assessEncounter)" :title="`Asesmen Awal — ${assessEncounter?.encounter_no || ''}`" @close="assessEncounter = null; assessGroupPopup = null">
      <div v-if="assessEncounter" class="form-stack">
        <HisGroupField
          title="1. Antropometri & Tekanan Darah"
          :has-data="Boolean(assessForm.height_cm || assessForm.weight_kg || assessForm.systolic_bp)"
          :items="[
            { label: 'TB / BB', value: `${assessForm.height_cm || '-'} cm / ${assessForm.weight_kg || '-'} kg` },
            { label: 'Tekanan Darah', value: `${assessForm.systolic_bp || '-'}/${assessForm.diastolic_bp || '-'} mmHg` },
          ]"
          @open="assessGroupPopup = 'vitals'"
        />
        <HisGroupField
          title="2. Pengamatan Klinis (Nadi, Suhu, SpO₂, Nyeri)"
          :has-data="Boolean(assessForm.heart_rate || assessForm.temperature_c || assessForm.spo2)"
          :items="[
            { label: 'Nadi & Respirasi', value: `${assessForm.heart_rate || '-'} x/mnt · RR ${assessForm.respiratory_rate || '-'}` },
            { label: 'Suhu & SpO₂', value: `${assessForm.temperature_c || '-'} °C · SpO₂ ${assessForm.spo2 || '-'}% · Nyeri ${assessForm.pain_scale}/10` },
          ]"
          @open="assessGroupPopup = 'biometry'"
        />
        <HisGroupField
          title="3. Keluhan Utama, Alergi & Catatan"
          :has-data="Boolean(assessForm.chief_complaint || assessForm.allergies)"
          badge="Wajib"
          :items="[
            { label: 'Keluhan Utama', value: assessForm.chief_complaint },
            { label: 'Riwayat Alergi', value: assessForm.allergies || 'Tidak ada' },
            { label: 'Catatan Perawat', value: assessForm.nursing_notes || '-' },
          ]"
          @open="assessGroupPopup = 'complaint'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="assessEncounter = null; assessGroupPopup = null">Batal</button>
        <button type="button" class="btn-primary" @click="saveAssessment">Simpan Asesmen Awal</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(assessGroupPopup)"
      nested
      show-back
      :title="
        assessGroupPopup === 'vitals'
          ? 'Antropometri & Tekanan Darah'
          : assessGroupPopup === 'biometry'
            ? 'Pengamatan Klinis & Nyeri'
            : 'Keluhan Utama & Alergi'
      "
      @back="assessGroupPopup = null"
      @close="assessGroupPopup = null"
    >
      <div v-if="assessGroupPopup === 'vitals'" class="form-stack">
        <HisTextField v-model="assessForm.height_cm" type="number" step="0.1" label="Tinggi Badan (cm)" placeholder="Contoh: 168" />
        <HisTextField v-model="assessForm.weight_kg" type="number" step="0.1" label="Berat Badan (kg)" placeholder="Contoh: 64" />
        <HisTextField v-model="assessForm.systolic_bp" type="number" label="TD Sistol (mmHg)" placeholder="Contoh: 120" />
        <HisTextField v-model="assessForm.diastolic_bp" type="number" label="TD Diastol (mmHg)" placeholder="Contoh: 80" />
      </div>
      <div v-else-if="assessGroupPopup === 'biometry'" class="form-stack">
        <HisTextField v-model="assessForm.heart_rate" type="number" label="Nadi (x/mnt)" placeholder="Contoh: 80" />
        <HisTextField v-model="assessForm.respiratory_rate" type="number" label="Respirasi (x/mnt)" placeholder="Contoh: 18" />
        <HisTextField v-model="assessForm.temperature_c" type="number" step="0.1" label="Suhu Tubuh (°C)" placeholder="Contoh: 36.6" />
        <HisTextField v-model="assessForm.spo2" type="number" label="SpO₂ (%)" placeholder="Contoh: 99" />
        <HisTextField v-model="assessForm.pain_scale" type="number" min="0" max="10" label="Skala Nyeri (0-10)" />
      </div>
      <div v-else-if="assessGroupPopup === 'complaint'" class="form-stack">
        <HisTextArea v-model="assessForm.chief_complaint" label="Keluhan Utama" placeholder="Deskripsikan keluhan utama pasien" :rows="2" required />
        <HisTextField v-model="assessForm.allergies" label="Riwayat Alergi" placeholder="Tidak ada / Obat..." guide-text="Tampil sebagai peringatan merah di Farmasi" />
        <HisTextArea v-model="assessForm.nursing_notes" label="Catatan Keperawatan" placeholder="Observasi tambahan perawat (opsional)" :rows="2" />
      </div>
      <template #footer>
        <button type="button" class="btn-primary" @click="assessGroupPopup = null">Simpan Bagian</button>
      </template>
    </AppModal>

    <AppModal :open="Boolean(activeEncounter)" :title="`RME Dokter — ${activeEncounter?.encounter_no || ''}`" @close="activeEncounter = null; rmeGroupPopup = null">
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

        <HisGroupField
          title="1. Catatan Medis SOAP (S / O / A / P)"
          :has-data="Boolean(soapForm.subjective || soapForm.objective || soapForm.assessment || soapForm.plan)"
          :badge="activeEncounter.soap_note?.is_finalized ? 'Final' : undefined"
          :items="[
            { label: 'Subjective (S)', value: soapForm.subjective },
            { label: 'Objective (O)', value: soapForm.objective },
            { label: 'Assessment (A)', value: soapForm.assessment },
            { label: 'Plan (P)', value: soapForm.plan },
          ]"
          @open="rmeGroupPopup = 'soap'"
        />

        <HisGroupField
          title="2. Order Tindakan & Penunjang (Lab / Radiologi)"
          :has-data="Boolean(activeEncounter.services?.length)"
          :badge="activeEncounter.services?.length ? `${activeEncounter.services.length} order` : undefined"
          edit-label="+ Tambah Order"
          :items="(activeEncounter.services || []).map((sv: any) => ({ label: sv.service?.name || 'Layanan', value: `×${sv.qty} (${sv.status})` }))"
          @open="rmeGroupPopup = 'order'"
        />

        <HisGroupField
          title="3. Resep Obat (Standar & Racikan)"
          :has-data="Boolean(activeEncounter.prescriptions?.length)"
          :badge="activeEncounter.prescriptions?.length ? `${activeEncounter.prescriptions.length} resep` : undefined"
          edit-label="+ Buat Resep"
          :items="(activeEncounter.prescriptions || []).map((rx: any) => ({ label: rx.prescription_no, value: `${rx.items?.length || 0} item (${rx.status})` }))"
          @open="rmeGroupPopup = 'rx'"
        />
      </div>
      <template #footer>
        <button type="button" class="btn-secondary" @click="activeEncounter = null; rmeGroupPopup = null">Tutup RME</button>
      </template>
    </AppModal>

    <AppModal
      :open="Boolean(rmeGroupPopup)"
      nested
      show-back
      :title="
        rmeGroupPopup === 'soap'
          ? 'Catatan Medis SOAP'
          : rmeGroupPopup === 'order'
            ? 'Order Tindakan & Penunjang'
            : 'Buat Resep Obat'
      "
      @back="rmeGroupPopup = null"
      @close="rmeGroupPopup = null"
    >
      <div v-if="rmeGroupPopup === 'soap'" class="form-stack">
        <HisTextArea v-model="soapForm.subjective" label="Subjective (S)" placeholder="Anamnesis & keluhan pasien" :rows="2" />
        <HisTextArea v-model="soapForm.objective" label="Objective (O)" placeholder="Pemeriksaan fisik & tanda vital" :rows="2" />
        <HisTextArea v-model="soapForm.assessment" label="Assessment (A)" placeholder="Diagnosis kerja / ICD-10" :rows="2" />
        <HisTextArea v-model="soapForm.plan" label="Plan (P)" placeholder="Rencana terapi, tindakan & edukasi" :rows="2" />
        <HisCheckbox v-model="soapForm.finalize" label="Finalisasi SOAP & perbarui rekam medis" />
      </div>

      <div v-else-if="rmeGroupPopup === 'order'" class="form-stack">
        <HisSelect
          v-model="serviceOrderForm.service_id"
          label="Pilih Tindakan / Penunjang"
          searchable
          :options="services.map((sv) => ({ value: sv.id, label: `[${sv.category}] ${sv.name}`, subtitle: formatIdr(sv.total_price_idr) }))"
        />
        <HisTextField v-model.number="serviceOrderForm.qty" type="number" min="1" label="Jumlah Layanan" :clearable="false" />
        <HisTextField v-model="serviceOrderForm.result_notes" label="Indikasi Klinis" placeholder="Catatan untuk unit pelaksana..." />
      </div>

      <div v-else-if="rmeGroupPopup === 'rx'" class="form-stack">
        <div class="tab-bar">
          <button type="button" :class="{ active: rxMode === 'standard' }" @click="rxMode = 'standard'">Obat Standar</button>
          <button type="button" :class="{ active: rxMode === 'compound' }" @click="rxMode = 'compound'">Obat Racikan</button>
        </div>

        <template v-if="rxMode === 'standard'">
          <HisSelect
            v-model="rxItem.item_id"
            label="Pilih Obat / Sediaan"
            searchable
            :options="medicineItems.map((m) => ({ value: m.id, label: m.name, subtitle: `${m.drug_class} · Stok: ${m.stock_qty} ${m.unit_label}` }))"
          />
          <HisTextField v-model.number="rxItem.qty" type="number" min="1" label="Jumlah (Qty)" :clearable="false" />
          <HisTextField v-model="rxItem.dosage_instruction" label="Aturan Pakai (Signa)" placeholder="3×1 sesudah makan" />
        </template>

        <template v-else>
          <HisTextField v-model="compoundForm.compound_name" label="Nama Racikan" placeholder="Pulveres Batuk Anak" required />
          <HisTextField v-model.number="compoundForm.qty" type="number" min="1" label="Jumlah Kemasan" />
          <HisTextField v-model="compoundForm.compound_unit" label="Satuan Kemasan" placeholder="bungkus / kapsul" />
          <HisTextField v-model="compoundForm.dosage_instruction" label="Signa Racikan" placeholder="3×1 bungkus" />
          <div class="divider"></div>
          <div v-for="(ing, idx) in compoundForm.ingredients" :key="idx" class="form-stack" style="padding:10px;border:1px solid var(--border-soft);border-radius:10px">
            <HisSelect
              v-model="ing.item_id"
              :label="`Bahan Racikan #${idx + 1}`"
              searchable
              :options="medicineItems.map((m) => ({ value: m.id, label: m.name, subtitle: `Stok: ${m.stock_qty} ${m.unit_label}` }))"
            />
            <HisTextField v-model.number="ing.qty" type="number" min="1" label="Jumlah Bahan" :clearable="false" />
          </div>
          <button type="button" class="btn-small" style="align-self:flex-start" @click="addCompoundIngredient">+ Tambah Bahan Racikan</button>
        </template>
      </div>

      <template #footer>
        <button type="button" class="btn-secondary" @click="rmeGroupPopup = null">Batal</button>
        <button
          type="button"
          class="btn-primary"
          @click="
            rmeGroupPopup === 'soap'
              ? saveSoap().then(() => { rmeGroupPopup = null; })
              : rmeGroupPopup === 'order'
                ? orderService().then(() => { rmeGroupPopup = null; })
                : addPrescription().then(() => { rmeGroupPopup = null; })
          "
        >
          {{ rmeGroupPopup === 'soap' ? 'Simpan SOAP' : rmeGroupPopup === 'order' ? 'Kirim Order' : 'Kirim Resep' }}
        </button>
      </template>
    </AppModal>
  </section>
</template>
