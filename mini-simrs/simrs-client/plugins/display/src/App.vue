<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';

const activeCall = ref<any>(null);
const waitingCount = ref(0);
let timer: number | undefined;

async function refreshBoard() {
  try {
    const res = await fetch('/api/public/board', { headers: { Accept: 'application/json' } });
    if (!res.ok) return;
    const data = await res.json();
    activeCall.value = data.active_calls?.[0] || null;
    waitingCount.value = data.waiting_count || 0;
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
      <span>SIMRS · DISPLAY</span>
      <span>MENUNGGU: {{ waitingCount }}</span>
    </header>
    <section>
      <small>NOMOR DIPANGGIL</small>
      <h1>{{ activeCall ? activeCall.queue_number : '---' }}</h1>
      <p>{{ activeCall ? `Silakan menuju ${activeCall.unit?.name}` : 'Belum ada pemanggilan aktif' }}</p>
    </section>
    <footer>Terima kasih atas kunjungan Anda</footer>
  </main>
</template>
