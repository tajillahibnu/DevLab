<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RefreshCw, ScrollText } from 'lucide-vue-next';
import { PageHeader } from '@/components/ui';
import { apiFetch, formatDateTime } from '@/lib/api';
import { useHeaderSearch } from '@/lib/headerSearch';

const logs = ref<any[]>([]);
const loading = ref(false);
const error = ref('');

async function loadLogs() {
  loading.value = true;
  error.value = '';
  try {
    const res = await apiFetch<{ audit_logs: any[] }>('/api/audit-logs');
    logs.value = res.audit_logs;
  } catch (err: any) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

const searchQuery = useHeaderSearch('Cari aktor, aksi, ringkasan, atau IP...');

const filteredLogs = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return logs.value;
  return logs.value.filter((row) =>
    [row.user?.name, row.user_role, row.action, row.summary, row.ip_address]
      .filter(Boolean)
      .some((v) => String(v).toLowerCase().includes(q)),
  );
});

onMounted(loadLogs);
</script>

<template>
  <section class="stack">
    <PageHeader />

    <div class="hero-banner">
      <div>
        <span class="hero-eyebrow">JEJAK AUDIT &amp; KEPATUHAN OPERASIONAL</span>
        <h2>Audit Log Aktivitas Sistem</h2>
        <p>Rekam jejak autentikasi, pergantian peran, verifikasi order, penerbitan dan pencabutan lisensi ES256, serta aktivitas API mesin klien.</p>
      </div>
      <div class="hero-actions">
        <button type="button" class="btn-pastel" :disabled="loading" @click="loadLogs">
          <RefreshCw :size="15" /> {{ loading ? 'Memuat...' : 'Segarkan Log' }}
        </button>
      </div>
    </div>

    <p v-if="error" class="alert-err">{{ error }}</p>

    <section class="card">
      <div class="card-head">
        <h3>Audit Log Aktivitas (150 Terbaru)</h3>
        <span class="pill-badge" data-tone="pink"><ScrollText :size="12" /> {{ filteredLogs.length }} ENTRI</span>
      </div>
      <table class="data-table">
        <thead>
          <tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Ringkasan</th><th>IP</th></tr>
        </thead>
        <tbody>
          <tr v-for="row in filteredLogs" :key="row.id">
            <td>{{ formatDateTime(row.created_at) }}</td>
            <td>{{ row.user?.name || 'System / Client API' }}<div class="sub-text">{{ row.user_role || '-' }}</div></td>
            <td><code>{{ row.action }}</code></td>
            <td>{{ row.summary }}</td>
            <td><code>{{ row.ip_address || '-' }}</code></td>
          </tr>
        </tbody>
      </table>
    </section>
  </section>
</template>
