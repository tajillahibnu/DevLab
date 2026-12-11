<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { CheckCircle2, ClipboardCheck, Pill, Printer, RefreshCw, Search } from 'lucide-vue-next';
import { AppCheckbox, AppDataTable, AppModal, AppTextField } from '@/components/ui';
import { apiFetch, executePrint, formatIdr, hasPermission } from '@/lib/api';
import { useHeaderSearch } from '@/lib/headerSearch';

const searchQuery = useHeaderSearch('Cari resep, pasien, atau nomor RM...');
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

const draftCount = computed(() => prescriptions.value.filter((r) => r.status === 'draft').length);
const verifiedCount = computed(() => prescriptions.value.filter((r) => Boolean(r.verified_at)).length);
const filteredRx = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return prescriptions.value;
  return prescriptions.value.filter((rx) => `${rx.prescription_no} ${rx.encounter?.patient?.name || ''} ${rx.encounter?.patient?.mrn || ''}`.toLowerCase().includes(q));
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
  if (!verifyForm.benar_pasien || !verifyForm.benar_obat || !verifyForm.benar_dosis || !verifyForm.benar_rute || !verifyForm.benar_waktu || !verifyForm.bebas_alergi_interaksi) {
    error.value = 'Seluruh poin Telaah 7 Benar wajib dicentang.';
    return;
  }
  error.value = '';
  try {
    await apiFetch(`/api/prescriptions/${verifyingRx.value.id}/verify`, { method: 'POST', body: JSON.stringify(verifyForm) });
    notice.value = `Telaah resep ${verifyingRx.value.prescription_no} disetujui.`;
    verifyingRx.value = null;
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function dispense(rx: any) {
  error.value = '';
  try {
    await apiFetch(`/api/prescriptions/${rx.id}/dispense`, { method: 'POST' });
    notice.value = `Resep ${rx.prescription_no} diserahkan (${policy.value?.stock_allocation_strategy?.toUpperCase()}).`;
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
    <div class="kpi-grid" v-if="policy">
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="mint"><Pill :size="20" /></span>
        <div><small>ANTREAN RESEP</small><strong>{{ draftCount }}</strong><span class="meta">Dari {{ prescriptions.length }} resep</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="blue"><ClipboardCheck :size="20" /></span>
        <div><small>STRATEGI BATCH</small><strong>{{ policy.stock_allocation_strategy.toUpperCase() }}</strong><span class="meta">Anti-kedaluwarsa aktif</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="lavender"><CheckCircle2 :size="20" /></span>
        <div><small>TELAAH 7 BENAR</small><strong>{{ verifiedCount }}</strong><span class="meta">{{ policy.require_pharmacy_verification ? 'Wajib sebelum serah' : 'Opsional' }}</span></div>
      </div>
      <div class="kpi-card">
        <span class="icon-squircle" data-tone="peach"><Pill :size="20" /></span>
        <div><small>TARIF EMBALASE</small><strong class="mono-num">{{ formatIdr(policy.default_embalase_fee_idr) }}</strong><span class="meta">Dinamis per RS</span></div>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-if="notice" class="alert-ok">{{ notice }}</p>

    <div class="toolbar-row">
      <div></div>
      <div class="row-actions">
        <div class="search-wrap"><Search :size="15" color="#7A94A6" /><input v-model.trim="searchQuery" placeholder="Cari no resep, pasien, RM..." /></div>
        <button type="button" class="btn-secondary" @click="loadAll"><RefreshCw :size="14" /> Refresh</button>
      </div>
    </div>

    <AppDataTable
      title="Daftar Resep Farmasi"
      :badge="`${filteredRx.length} Resep`"
      :is-empty="filteredRx.length === 0"
      empty-text="Belum ada resep farmasi yang cocok."
      :shown-count="filteredRx.length"
      :total-count="prescriptions.length"
      item-label="resep"
    >
      <template #head-actions>
        <button type="button" class="tbl-reload-btn" @click="loadAll"><RefreshCw :size="13" /> <span>Muat Ulang</span></button>
      </template>
      <template #head>
        <tr><th>No. Resep</th><th>Pasien &amp; Alergi</th><th>Daftar Obat &amp; Racikan</th><th>Telaah &amp; Status</th><th>Aksi</th></tr>
      </template>
      <template #body>
        <tr v-for="rx in filteredRx" :key="rx.id">
          <td><code>{{ rx.prescription_no }}</code><div class="sub mono-num">Embalase: {{ formatIdr(rx.embalase_fee_idr) }}</div></td>
          <td>
            <strong>{{ rx.encounter?.patient?.name }}</strong>
            <div class="sub mono-num">{{ rx.encounter?.patient?.mrn }}</div>
            <span v-if="rx.encounter?.initial_assessment?.allergies" class="pill-badge" data-tone="pink">Alergi: {{ rx.encounter.initial_assessment.allergies }}</span>
          </td>
          <td>
            <div v-for="line in rx.items" :key="line.id" style="margin-bottom:4px">
              <template v-if="line.is_compound">
                <span class="pill-badge" data-tone="lavender">RACIKAN</span> <strong>{{ line.compound_name }}</strong> × {{ line.qty }} {{ line.compound_unit }} ({{ line.dosage_instruction }})
                <div class="sub">Bahan: {{ line.ingredients?.map((ig: any) => `${ig.item?.name} (${ig.qty})`).join(' + ') }}</div>
              </template>
              <template v-else>
                {{ line.item?.name }} <span class="cred-pill">{{ line.item?.drug_class }}</span> × {{ line.qty }} ({{ line.dosage_instruction }})
              </template>
            </div>
          </td>
          <td>
            <span class="pill-badge" :data-tone="rx.status === 'dispensed' ? 'mint' : 'yellow'">{{ rx.status }}</span>
            <div class="sub">{{ rx.verified_at ? `Telaah OK (${rx.verifier?.name || 'Apoteker'})` : 'Belum telaah' }}</div>
          </td>
          <td class="row-actions">
            <button v-if="rx.status === 'draft' && !rx.verified_at && hasPermission('pharmacy.dispense')" type="button" class="btn-small" @click="verifyingRx = rx">Telaah 7 Benar</button>
            <button v-if="rx.status === 'draft' && hasPermission('pharmacy.dispense')" type="button" class="btn-small" @click="dispense(rx)">Serahkan Obat</button>
            <button type="button" class="btn-small" @click="printLabel(rx)"><Printer :size="12" /> Etiket</button>
          </td>
        </tr>
      </template>
    </AppDataTable>

    <AppModal :open="Boolean(verifyingRx)" :title="`Telaah Resep — ${verifyingRx?.prescription_no || ''}`" @close="verifyingRx = null">
      <form id="rx-verify-form" v-if="verifyingRx" class="form-stack" @submit.prevent="submitVerify">
        <div v-if="verifyingRx.encounter?.initial_assessment?.allergies" class="alert-err">
          PERINGATAN ALERGI PASIEN: {{ verifyingRx.encounter.initial_assessment.allergies }}
        </div>
        <AppCheckbox v-model="verifyForm.benar_pasien" label="Benar Pasien (Permenkes 72/2016)" />
        <AppCheckbox v-model="verifyForm.benar_obat" label="Benar Obat & Kekuatan" />
        <AppCheckbox v-model="verifyForm.benar_dosis" label="Benar Dosis" />
        <AppCheckbox v-model="verifyForm.benar_rute" label="Benar Rute Pemberian" />
        <AppCheckbox v-model="verifyForm.benar_waktu" label="Benar Waktu / Frekuensi" />
        <AppCheckbox v-model="verifyForm.bebas_alergi_interaksi" label="Bebas Alergi & Interaksi" />
        <AppTextField v-model="verifyForm.notes" label="Catatan Apoteker" placeholder="Instruksi konseling obat (opsional)" />
      </form>
      <template #footer>
        <button type="button" class="btn-secondary" @click="verifyingRx = null">Batal</button>
        <button type="submit" form="rx-verify-form" class="btn-primary">Setujui Telaah Resep</button>
      </template>
    </AppModal>
  </section>
</template>
