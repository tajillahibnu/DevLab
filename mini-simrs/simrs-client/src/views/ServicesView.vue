<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { apiFetch, formatIdr, hasPermission } from '../lib/api';

const services = ref<any[]>([]);
const orders = ref<any[]>([]);
const units = ref<any[]>([]);
const channels = ref<any[]>([]);
const error = ref('');
const notice = ref('');

const form = reactive({
  code: '',
  name: '',
  category: 'procedure',
  unit_id: '' as string | number,
  queue_channel_id: '' as string | number,
  facility_fee_idr: 50000,
  doctor_fee_idr: 50000,
});

async function loadAll() {
  error.value = '';
  try {
    const [svcRes, hrisRes, qRes] = await Promise.all([
      apiFetch<{ services: any[]; orders: any[] }>('/api/services'),
      apiFetch<{ units: any[] }>('/api/hris'),
      apiFetch<{ channels: any[] }>('/api/queues'),
    ]);
    services.value = svcRes.services;
    orders.value = svcRes.orders;
    units.value = hrisRes.units;
    channels.value = qRes.channels || [];
  } catch (err: any) {
    error.value = err.message;
  }
}

async function createService() {
  error.value = '';
  notice.value = '';
  try {
    await apiFetch('/api/services', {
      method: 'POST',
      body: JSON.stringify({
        ...form,
        unit_id: form.unit_id ? Number(form.unit_id) : null,
        queue_channel_id: form.queue_channel_id ? Number(form.queue_channel_id) : null,
        facility_fee_idr: Number(form.facility_fee_idr),
        doctor_fee_idr: Number(form.doctor_fee_idr),
      }),
    });
    form.code = '';
    form.name = '';
    notice.value = 'Layanan baru ditambahkan ke Master Layanan.';
    await loadAll();
  } catch (err: any) {
    error.value = err.message;
  }
}

async function completeOrder(ord: any) {
  const result = window.prompt(`Masukkan hasil pemeriksaan / catatan untuk ${ord.service?.name}:`, ord.result_notes || 'Hasil normal');
  if (result === null) return;
  error.value = '';
  try {
    await apiFetch(`/api/encounter-services/${ord.id}/complete`, {
      method: 'POST',
      body: JSON.stringify({ result_notes: result }),
    });
    notice.value = 'Order tindakan/penunjang diselesaikan.';
    await loadAll();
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

    <form v-if="hasPermission('hris.manage')" class="card form-stack" @submit.prevent="createService">
      <h3>Tambah Master Layanan (Tindakan Medis, Konsultasi & Pemeriksaan)</h3>
      <div class="form-grid">
        <label>Kode Layanan<input v-model.trim="form.code" required placeholder="LAB-KIMIA" /></label>
        <label>Nama Layanan / Tindakan<input v-model.trim="form.name" required placeholder="Cek Gula Darah Puasa" /></label>
        <label>Kategori
          <select v-model="form.category">
            <option value="consultation">Konsultasi</option>
            <option value="procedure">Tindakan Medis</option>
            <option value="laboratory">Pemeriksaan Laboratorium</option>
            <option value="radiology">Pemeriksaan Radiologi</option>
            <option value="nursing">Tindakan Keperawatan</option>
          </select>
        </label>
        <label>Unit Pelaksana
          <select v-model="form.unit_id">
            <option value="">Umum / Semua Unit</option>
            <option v-for="u in units" :key="u.id" :value="u.id">{{ u.name }}</option>
          </select>
        </label>
        <label>Saluran Antrean Penunjang (Opsional)
          <select v-model="form.queue_channel_id">
            <option value="">Tanpa Antrean Otomatis</option>
            <option v-for="c in channels" :key="c.id" :value="c.id">[{{ c.prefix }}] {{ c.name }}</option>
          </select>
        </label>
        <label>Jasa Sarana (IDR)<input v-model.number="form.facility_fee_idr" type="number" min="0" required /></label>
        <label>Jasa Medis / Dokter (IDR)<input v-model.number="form.doctor_fee_idr" type="number" min="0" required /></label>
      </div>
      <button type="submit" class="btn-primary">Simpan Master Layanan</button>
    </form>

    <div class="card">
      <h3>Daftar Master Layanan & Tarif ({{ services.length }})</h3>
      <table class="tbl">
        <thead><tr><th>Kode & Nama</th><th>Kategori</th><th>Unit</th><th>Jasa Sarana</th><th>Jasa Medis</th><th>Tarif Total</th></tr></thead>
        <tbody>
          <tr v-for="s in services" :key="s.id">
            <td><code>{{ s.code }}</code> · <strong>{{ s.name }}</strong></td>
            <td>{{ s.category }}</td>
            <td>{{ s.unit?.name || '-' }}</td>
            <td>{{ formatIdr(s.facility_fee_idr) }}</td>
            <td>{{ formatIdr(s.doctor_fee_idr) }}</td>
            <td><strong>{{ formatIdr(s.total_price_idr) }}</strong></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h3>Worklist Order Tindakan & Penunjang (Lab / Radiologi) ({{ orders.length }})</h3>
      <table class="tbl">
        <thead><tr><th>Pasien & Kunjungan</th><th>Layanan</th><th>Antrean Penunjang</th><th>Status & Hasil</th><th>Aksi</th></tr></thead>
        <tbody>
          <tr v-for="o in orders" :key="o.id">
            <td>{{ o.encounter?.patient?.mrn }} · {{ o.encounter?.patient?.name }}<div class="sub">{{ o.encounter?.encounter_no }}</div></td>
            <td>{{ o.service?.name }} (×{{ o.qty }})<div class="sub">{{ formatIdr(o.line_total_idr) }}</div></td>
            <td>{{ o.supporting_queue?.queue_number || '-' }}</td>
            <td><code>{{ o.status }}</code><div class="sub">{{ o.result_notes || '-' }}</div></td>
            <td>
              <button v-if="o.status !== 'completed' && hasPermission('rajal.soap')" type="button" class="btn-small" @click="completeOrder(o)">
                Input Hasil & Selesai
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
