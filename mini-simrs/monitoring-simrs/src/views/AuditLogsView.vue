<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { apiFetch, formatDateTime } from '../lib/api';

const logs = ref<any[]>([]);
const error = ref('');

onMounted(async () => {
  try {
    const res = await apiFetch<{ audit_logs: any[] }>('/api/audit-logs');
    logs.value = res.audit_logs;
  } catch (err: any) {
    error.value = err.message;
  }
});
</script>

<template>
  <section class="panel-stack">
    <p v-if="error" class="alert-error">{{ error }}</p>
    <section class="surface-card">
      <div class="card-head"><h3>Audit Log Aktivitas (150 Terbaru)</h3></div>
      <table class="data-table">
        <thead>
          <tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Ringkasan</th><th>IP</th></tr>
        </thead>
        <tbody>
          <tr v-for="row in logs" :key="row.id">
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
