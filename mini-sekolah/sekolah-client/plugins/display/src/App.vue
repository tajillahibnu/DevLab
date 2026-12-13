<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';

const schoolName = ref('Sekolah');
const queues = ref<any[]>([]);
const schedulesToday = ref<any[]>([]);
let timer: number | undefined;

const activeCall = computed(() => queues.value.find((q) => q.status === 'called') || queues.value[0] || null);
const waitingCount = computed(() => queues.value.filter((q) => q.status === 'waiting').length);

async function refreshBoard() {
  try {
    const res = await fetch('/api/public/board', { headers: { Accept: 'application/json' } });
    if (!res.ok) return;
    const data = await res.json();
    schoolName.value = data.school?.name || 'Sekolah';
    queues.value = data.queues || [];
    schedulesToday.value = data.schedules_today || [];
  } catch {
    // Keep last state when LAN server restarts
  }
}

onMounted(() => {
  refreshBoard();
  timer = window.setInterval(refreshBoard, 5000);
});

onUnmounted(() => {
  if (timer) window.clearInterval(timer);
});
</script>

<template>
  <main>
    <header>
      <span>{{ schoolName }} · PAPAN INFORMASI</span>
      <span>MENUNGGU: {{ waitingCount }}</span>
    </header>
    <section>
      <small>ANTRIAN TU / PPDB DIPANGGIL</small>
      <h1>{{ activeCall ? activeCall.queue_number : '---' }}</h1>
      <p>{{ activeCall ? `${activeCall.visitor_name || 'Pemohon'} · Silakan menuju ${activeCall.channel?.name || 'Loket TU'}` : 'Belum ada pemanggilan aktif' }}</p>
      <div v-if="schedulesToday.length" style="margin-top:24px;text-align:left;max-width:680px;margin-inline:auto">
        <small>JADWAL KBM AKTIF HARI INI</small>
        <div v-for="s in schedulesToday" :key="s.id" style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.15)">
          <span>{{ s.start_time }} - {{ s.end_time }} · <strong>{{ s.subject_name }}</strong></span>
          <span>{{ s.room?.name || '-' }} ({{ s.staff?.name || '-' }})</span>
        </div>
      </div>
    </section>
    <footer>Sistem Informasi Sekolah Terpadu · Mode Display Ruang Tunggu</footer>
  </main>
</template>
