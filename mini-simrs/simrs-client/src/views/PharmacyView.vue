<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { apiFetch, executePrint, formatIdr, hasPermission } from '../lib/api';

const prescriptions = ref<any[]>([]);
const policy = ref<any>(null);
const verifyingRx = ref<any>(null);
const error = ref('');
const notice = ref('');

const verifyForm = reactive({
  benar_pasien: true,
  benar_obat: true,
  benar_dosis: true,
  benar_rute: true,
  benar_waktu: true,
  bebas_alergi_interaksi: true,
  notes: '',
});

async function loadAll() {
  error.value = '';
  try {
    const res = await apiFetch<{ prescriptions: any[]; policy: any }>('/api/prescriptions');
    prescriptions.value = res.prescriptions;
    policy.value = res.policy;
  } catch (err: any) {
    error.value = err.message;
  }
}

async function submitVerify() {
  if (!verifyingRx.value) return;
  error.value = '';
  try {
    await apiFetch(`/api/prescriptions/${verifyingRx.value.id}/verify`, {
      method: 'POST',
      body: JSON.stringify(verifyForm),
    });
    notice.value = `Telaah resep ${verifyingRx.value.prescription_no} disetujui apoteker.`;
    verifyingRx.value = null;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function dispense(rx: any) {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch(`/api/prescriptions/${rx.id}/dispense`, { method: 'POST' });
    notice.value = `Resep ${rx.prescription_no} berhasil diserahkan sesuai strategi ${policy.value?.stock_allocation_strategy?.toUpperCase()}.`;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function printLabel(rx: any) {
  error.value = '';
  try {
    await executePrint('pharmacy_label', rx.id);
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

    <div class="card row-bar" v-if="policy">
      <div>
        <strong>Kebijakan Farmasi Aktif:</strong>
        Strategi Batch: <code>{{ policy.stock_allocation_strategy.toUpperCase() }}</code> ·
        Telaah 7 Benar: <code>{{ policy.require_pharmacy_verification ? 'WAJIB' : 'OPSIONAL' }}</code> ·
        Embalase: {{ formatIdr(policy.default_embalase_fee_idr) }}
      </div>
    </div>

    <form v-if="verifyingRx" class="card form-stack" @submit.prevent="submitVerify">
      <div class="row-bar">
        <h3>Telaah Resep (Standar Permenkes 72/2016) — {{ verifyingRx.prescription_no }}</h3>
        <button type="button" class="btn-small" @click="verifyingRx = null">Tutup</button>
      </div>
      <div v-if="verifyingRx.encounter?.initial_assessment?.allergies" class="alert-err">
        PERINGATAN ALERGI PASIEN: {{ verifyingRx.encounter.initial_assessment.allergies }}
      </div>
      <div class="form-grid">
        <label class="inline-check"><input v-model="verifyForm.benar_pasien" type="checkbox" required /> Benar Pasien</label>
        <label class="inline-check"><input v-model="verifyForm.benar_obat" type="checkbox" required /> Benar Obat & Kekuatan</label>
        <label class="inline-check"><input v-model="verifyForm.benar_dosis" type="checkbox" required /> Benar Dosis</label>
        <label class="inline-check"><input v-model="verifyForm.benar_rute" type="checkbox" required /> Benar Rute Pemberian</label>
        <label class="inline-check"><input v-model="verifyForm.benar_waktu" type="checkbox" required /> Benar Waktu / Frekuensi</label>
        <label class="inline-check"><input v-model="verifyForm.bebas_alergi_interaksi" type="checkbox" required /> Bebas Alergi & Interaksi Klinis</label>
      </div>
      <label>Catatan Apoteker<input v-model="verifyForm.notes" /></label>
      <button type="submit" class="btn-primary">Setujui Telaah Resep</button>
    </form>

    <div class="card">
      <h3>Antrean Resep Farmasi ({{ prescriptions.length }})</h3>
      <table class="tbl">
        <thead><tr><th>No. Resep</th><th>Pasien & Alergi</th><th>Daftar Obat & Racikan</th><th>Telaah & Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="rx in prescriptions" :key="rx.id">
            <td><code>{{ rx.prescription_no }}</code><div class="sub">Embalase: {{ formatIdr(rx.embalase_fee_idr) }}</div></td>
            <td>
              {{ rx.encounter?.patient?.mrn }} · {{ rx.encounter?.patient?.name }}
              <div class="sub" v-if="rx.encounter?.initial_assessment?.allergies">Alergi: {{ rx.encounter.initial_assessment.allergies }}</div>
            </td>
            <td>
              <div v-for="line in rx.items" :key="line.id" style="margin-bottom:4px">
                <template v-if="line.is_compound">
                  <span class="cred-pill">RACIKAN</span> <strong>{{ line.compound_name }}</strong> × {{ line.qty }} {{ line.compound_unit }} ({{ line.dosage_instruction }})
                  <div class="sub">Bahan: {{ line.ingredients?.map((ig: any) => `${ig.item?.name} (${ig.qty})`).join(' + ') }}</div>
                </template>
                <template v-else>
                  {{ line.item?.name }} <span class="cred-pill">{{ line.item?.drug_class }}</span> × {{ line.qty }} ({{ line.dosage_instruction }})
                </template>
              </div>
            </td>
            <td>
              <code>{{ rx.status }}</code>
              <div class="sub">{{ rx.verified_at ? `Telaah OK (${rx.verifier?.name || 'Apoteker'})` : 'Belum telaah' }}</div>
            </td>
            <td class="row-actions">
              <button v-if="rx.status === 'draft' && !rx.verified_at && hasPermission('pharmacy.dispense')" type="button" class="btn-small" @click="verifyingRx = rx">
                Telaah 7 Benar
              </button>
              <button v-if="rx.status === 'draft' && hasPermission('pharmacy.dispense')" type="button" class="btn-small" @click="dispense(rx)">
                Serahkan Obat
              </button>
              <button type="button" class="btn-small" @click="printLabel(rx)">Cetak Etiket</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
