<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { apiFetch, executePrint, formatIdr, hasPermission, refreshPrintStatus } from '../lib/api';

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
    notice.value = 'Kunjungan dibuka (menunggu Asesmen Awal / Pemeriksaan).';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

function openAssessment(enc: any) {
  activeEncounter.value = null;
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
  assessEncounter.value = null;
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
  notice.value = '';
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
    const q = res.order.supporting_queue?.queue_number ? ` · Antrean Penunjang: ${res.order.supporting_queue.queue_number}` : '';
    notice.value = `Order ${res.order.service?.name} ditambahkan${q}.`;
    await loadAll();
    activeEncounter.value = encounters.value.find((e) => e.id === activeEncounter.value.id) || null;
  } catch (err: any) {
    error.value = err.message;
  }
}

function addCompoundIngredient() {
  const defaultId = medicineItems.value[0]?.id || '';
  compoundForm.ingredients.push({ item_id: defaultId, qty: 1 });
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
    notice.value = 'Resep dikirim ke Farmasi (siap telaah apoteker).';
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

    <div class="two-col" v-if="hasPermission('patients.manage')">
      <form class="card form-stack" @submit.prevent="createPatient">
        <h3>Registrasi Pasien Baru</h3>
        <div class="form-grid">
          <label>Nama Lengkap<input v-model.trim="patientForm.name" required /></label>
          <label>NIK KTP<input v-model.trim="patientForm.nik" /></label>
          <label>No. BPJS<input v-model.trim="patientForm.bpjs_number" /></label>
          <label>Jenis Kelamin<select v-model="patientForm.gender"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></label>
          <label>Tanggal Lahir<input v-model="patientForm.birth_date" type="date" /></label>
          <label>No. HP<input v-model.trim="patientForm.phone" /></label>
        </div>
        <button class="btn-primary" type="submit">Simpan Pasien (Auto No. RM)</button>
      </form>

      <form class="card form-stack" @submit.prevent="createEncounter">
        <h3>Buka Kunjungan Rawat Jalan</h3>
        <div class="form-grid">
          <label>Pasien
            <select v-model="encForm.patient_id" required>
              <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.mrn }} — {{ p.name }}</option>
            </select>
          </label>
          <label>Jadwal Dokter & Ruangan Praktik
            <select v-model="encForm.doctor_schedule_id">
              <option v-for="s in schedulesToday" :key="s.id" :value="s.id">
                {{ s.staff?.name }} · {{ s.unit?.name }} ({{ s.room?.name || '-' }}, {{ s.start_time }}-{{ s.end_time }})
              </option>
            </select>
          </label>
          <label>Keluhan Awal<input v-model.trim="encForm.chief_complaint" /></label>
        </div>
        <button class="btn-primary" type="submit">Daftarkan Kunjungan</button>
      </form>
    </div>

    <!-- ASESMEN AWAL -->
    <form v-if="assessEncounter && hasPermission('rajal.soap')" class="card form-stack" @submit.prevent="saveAssessment">
      <div class="row-bar">
        <h3>Asesmen Awal (Perawat / Triase) — {{ assessEncounter.encounter_no }} ({{ assessEncounter.patient?.name }})</h3>
        <button type="button" class="btn-small" @click="assessEncounter = null">Tutup</button>
      </div>
      <div class="form-grid">
        <label>Tinggi Badan (cm)<input v-model="assessForm.height_cm" type="number" step="0.1" /></label>
        <label>Berat Badan (kg)<input v-model="assessForm.weight_kg" type="number" step="0.1" /></label>
        <label>TD Sistol (mmHg)<input v-model="assessForm.systolic_bp" type="number" /></label>
        <label>TD Diastol (mmHg)<input v-model="assessForm.diastolic_bp" type="number" /></label>
        <label>Nadi (x/mnt)<input v-model="assessForm.heart_rate" type="number" /></label>
        <label>Suhu (°C)<input v-model="assessForm.temperature_c" type="number" step="0.1" /></label>
        <label>Respirasi (RR)<input v-model="assessForm.respiratory_rate" type="number" /></label>
        <label>SpO₂ (%)<input v-model="assessForm.spo2" type="number" /></label>
        <label>Skala Nyeri (0-10)<input v-model="assessForm.pain_scale" type="number" min="0" max="10" /></label>
        <label>Riwayat Alergi<input v-model="assessForm.allergies" placeholder="Tidak ada / Obat..." /></label>
      </div>
      <label>Keluhan Utama<textarea v-model="assessForm.chief_complaint" rows="2" required></textarea></label>
      <label>Catatan Keperawatan<textarea v-model="assessForm.nursing_notes" rows="2"></textarea></label>
      <button type="submit" class="btn-primary">Simpan Asesmen Awal</button>
    </form>

    <!-- SOAP DOKTER + ORDER LAYANAN + RESEP -->
    <div v-if="activeEncounter && hasPermission('rajal.soap')" class="card form-stack">
      <div class="row-bar">
        <h3>Pemeriksaan Dokter (SOAP) — {{ activeEncounter.encounter_no }} ({{ activeEncounter.patient?.name }})</h3>
        <button type="button" class="btn-small" @click="activeEncounter = null">Tutup</button>
      </div>

      <div v-if="activeEncounter.initial_assessment" class="assessment-summary">
        <strong>Baseline Perawat:</strong>
        TB {{ activeEncounter.initial_assessment.height_cm || '-' }} cm ·
        BB {{ activeEncounter.initial_assessment.weight_kg || '-' }} kg (BMI {{ activeEncounter.initial_assessment.bmi || '-' }}) ·
        TD {{ activeEncounter.initial_assessment.systolic_bp || '-' }}/{{ activeEncounter.initial_assessment.diastolic_bp || '-' }} mmHg ·
        Suhu {{ activeEncounter.initial_assessment.temperature_c || '-' }}°C ·
        <strong>Alergi: {{ activeEncounter.initial_assessment.allergies || 'Tidak ada' }}</strong>
      </div>
      <p v-else class="sub">
        Asesmen awal belum diisi. {{ requireAssessment ? '(Kebijakan faskes mewajibkan asesmen awal sebelum finalisasi SOAP)' : '' }}
      </p>

      <div class="form-grid">
        <label>Subjective (S)<textarea v-model="soapForm.subjective" rows="2"></textarea></label>
        <label>Objective (O)<textarea v-model="soapForm.objective" rows="2"></textarea></label>
        <label>Assessment (A)<textarea v-model="soapForm.assessment" rows="2"></textarea></label>
        <label>Plan (P)<textarea v-model="soapForm.plan" rows="2"></textarea></label>
      </div>
      <label class="inline-check"><input v-model="soapForm.finalize" type="checkbox" /> Finalisasi SOAP & perbarui rekam medis</label>
      <button type="button" class="btn-primary" @click="saveSoap">Simpan SOAP</button>

      <div class="divider"></div>
      <h4>Order Tindakan Medis / Pemeriksaan Penunjang (Lab & Radiologi)</h4>
      <div class="row-bar">
        <select v-model="serviceOrderForm.service_id">
          <option v-for="sv in services" :key="sv.id" :value="sv.id">[{{ sv.category }}] {{ sv.name }} ({{ formatIdr(sv.total_price_idr) }})</option>
        </select>
        <input v-model.number="serviceOrderForm.qty" type="number" min="1" style="max-width:80px" />
        <input v-model="serviceOrderForm.result_notes" placeholder="Catatan klinis / indikasi" />
        <button type="button" class="btn-secondary" @click="orderService">Order Layanan</button>
      </div>
      <div v-if="activeEncounter.services?.length" class="sub">
        Layanan tercatat:
        <span v-for="(os, idx) in activeEncounter.services" :key="os.id">
          {{ idx > 0 ? ', ' : '' }}{{ os.service?.name }} ({{ os.status }}{{ os.supporting_queue ? ` · ${os.supporting_queue.queue_number}` : '' }})
        </span>
      </div>

      <div class="divider"></div>
      <h4>Buat Resep Obat (Standar & Racikan)</h4>
      <div class="tab-bar">
        <button type="button" :class="{ active: rxMode === 'standard' }" @click="rxMode = 'standard'">Obat Standar</button>
        <button type="button" :class="{ active: rxMode === 'compound' }" @click="rxMode = 'compound'">Obat Racikan (Puyer/Kapsul)</button>
      </div>

      <div v-if="rxMode === 'standard'" class="row-bar">
        <select v-model="rxItem.item_id"><option v-for="m in medicineItems" :key="m.id" :value="m.id">{{ m.name }} [{{ m.drug_class }}] (Stok: {{ m.stock_qty }})</option></select>
        <input v-model.number="rxItem.qty" type="number" min="1" style="max-width:85px" />
        <input v-model="rxItem.dosage_instruction" placeholder="Aturan pakai (Signa)" />
        <button type="button" class="btn-secondary" @click="addPrescription">Kirim Resep</button>
      </div>

      <div v-else class="form-stack">
        <div class="form-grid">
          <label>Nama Racikan<input v-model="compoundForm.compound_name" required /></label>
          <label>Jumlah Kemasan<input v-model.number="compoundForm.qty" type="number" min="1" /></label>
          <label>Satuan Kemasan<input v-model="compoundForm.compound_unit" /></label>
          <label>Aturan Pakai (Signa)<input v-model="compoundForm.dosage_instruction" /></label>
        </div>
        <div v-for="(ing, idx) in compoundForm.ingredients" :key="idx" class="row-bar">
          <select v-model="ing.item_id">
            <option v-for="m in medicineItems" :key="m.id" :value="m.id">{{ m.name }} (Stok: {{ m.stock_qty }})</option>
          </select>
          <input v-model.number="ing.qty" type="number" min="1" style="max-width:90px" />
        </div>
        <div class="row-actions">
          <button type="button" class="btn-small" @click="addCompoundIngredient">+ Tambah Bahan Obat</button>
          <button type="button" class="btn-secondary" @click="addPrescription">Kirim Resep Racikan</button>
        </div>
      </div>
    </div>

    <div class="card">
      <h3>Daftar Kunjungan Rawat Jalan ({{ encounters.length }})</h3>
      <table class="tbl">
        <thead><tr><th>No. Kunjungan</th><th>Pasien</th><th>Poli, Ruang & Dokter</th><th>Status</th><th>Asesmen & SOAP</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="e in encounters" :key="e.id">
            <td><code>{{ e.encounter_no }}</code></td>
            <td>{{ e.patient?.mrn }} · {{ e.patient?.name }}</td>
            <td>{{ e.unit?.name }} ({{ e.room?.name || '-' }})<div class="sub">{{ e.doctor?.name || '-' }}</div></td>
            <td><code>{{ e.status }}</code></td>
            <td>
              Asesmen: {{ e.initial_assessment ? 'Sudah' : 'Belum' }}
              <div class="sub">SOAP: {{ e.soap_note?.is_finalized ? 'Final' : 'Belum/Draft' }} · Layanan: {{ e.services?.length || 0 }}</div>
            </td>
            <td class="row-actions">
              <button v-if="hasPermission('rajal.soap')" type="button" class="btn-small" @click="openAssessment(e)">Asesmen Awal</button>
              <button v-if="hasPermission('rajal.soap')" type="button" class="btn-small" @click="openSoap(e)">SOAP, Tindakan & Resep</button>
              <button type="button" class="btn-small" @click="printResume(e)">Cetak Resume</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
