<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { CreditCard, KeyRound, RefreshCw, School, Server } from 'lucide-vue-next';
import { PageHeader } from '@/components/ui';
import { apiFetch, formatDateTime } from '@/lib/api';

const loading = ref(true);
const error = ref('');
const data = ref<{
  summary: {
    organizations_total: number;
    installations_total: number;
    installations_active: number;
    installations_online: number;
    installations_offline: number;
    orders_pending: number;
    activations_total: number;
  };
  recent_activations: any[];
  recent_balance_resets: any[];
} | null>(null);

async function loadOverview() {
  loading.value = true;
  error.value = '';
  try {
    data.value = await apiFetch('/api/dashboard/overview');
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

onMounted(loadOverview);
</script>

<template>
  <section class="stack">
    <PageHeader />

    <div class="hero-banner">
      <div>
        <span class="hero-eyebrow">CONTROL PLANE &amp; PEMANTAUAN LISENSI</span>
        <h2>Ringkasan Operasional Sistem Sekolah</h2>
        <p>Pantau kesehatan instalasi Sekolah Client, antrean verifikasi order, penerbitan aktivasi bertanda tangan ES256, dan audit penyelesaian saldo.</p>
      </div>
      <div class="hero-actions">
        <button type="button" class="btn-pastel" :disabled="loading" @click="loadOverview">
          <RefreshCw :size="15" /> {{ loading ? 'Memuat...' : 'Segarkan Data' }}
        </button>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>
    <p v-else-if="loading" class="muted-note">Memuat ringkasan sistem...</p>

    <template v-else-if="data">
      <div class="kpi-grid">
        <article class="kpi-card">
          <span class="kpi-squircle" data-tone="blue"><School :size="20" /></span>
          <div>
            <small>SEKOLAH &amp; YAYASAN</small>
            <strong>{{ data.summary.organizations_total }}</strong>
            <p>Sekolah terdaftar di sistem</p>
          </div>
        </article>
        <article class="kpi-card">
          <span class="kpi-squircle" data-tone="mint"><Server :size="20" /></span>
          <div>
            <small>INSTALASI AKTIF</small>
            <strong>{{ data.summary.installations_active }}<span>/{{ data.summary.installations_total }}</span></strong>
            <p>Online: {{ data.summary.installations_online }} · Offline: {{ data.summary.installations_offline }}</p>
          </div>
        </article>
        <article class="kpi-card">
          <span class="kpi-squircle" data-tone="yellow"><CreditCard :size="20" /></span>
          <div>
            <small>ORDER MENUNGGU</small>
            <strong>{{ data.summary.orders_pending }}</strong>
            <p>Perlu verifikasi pembayaran</p>
          </div>
        </article>
        <article class="kpi-card">
          <span class="kpi-squircle" data-tone="lavender"><KeyRound :size="20" /></span>
          <div>
            <small>AKTIVASI DITERBITKAN</small>
            <strong>{{ data.summary.activations_total }}</strong>
            <p>Secret offline &amp; link online</p>
          </div>
        </article>
      </div>

      <div class="two-col">
        <section class="card">
          <div class="card-head">
            <h3>Aktivasi Terbaru</h3>
            <span class="pill-badge" data-tone="blue">ES256 SIGNED</span>
          </div>
          <p v-if="!data.recent_activations.length" class="muted-note">Belum ada aktivasi diterbitkan.</p>
          <table v-else class="data-table">
            <thead><tr><th>Kode</th><th>Sekolah / Instalasi</th><th>Jalur</th><th>Status</th></tr></thead>
            <tbody>
              <tr v-for="act in data.recent_activations" :key="act.id">
                <td><code>{{ act.activation_code }}</code></td>
                <td>{{ act.installation?.organization?.name }} · {{ act.installation?.name }}</td>
                <td>{{ act.channel }}</td>
                <td><span class="status-badge" :data-status="act.status">{{ act.status }}</span></td>
              </tr>
            </tbody>
          </table>
        </section>

        <section class="card">
          <div class="card-head">
            <h3>Riwayat Reset Saldo Sisa</h3>
            <span class="pill-badge" data-tone="lavender">AUDIT FINANCE</span>
          </div>
          <p v-if="!data.recent_balance_resets.length" class="muted-note">Belum ada catatan penghapusan saldo sisa.</p>
          <table v-else class="data-table">
            <thead><tr><th>Instalasi</th><th>Saldo Sebelum</th><th>Catatan Penanganan</th><th>Waktu</th></tr></thead>
            <tbody>
              <tr v-for="row in data.recent_balance_resets" :key="row.id">
                <td>{{ row.installation?.name }}</td>
                <td>{{ row.balance_before }} → 0</td>
                <td>{{ row.handling_note }}</td>
                <td>{{ formatDateTime(row.created_at) }}</td>
              </tr>
            </tbody>
          </table>
        </section>
      </div>
    </template>
  </section>
</template>
