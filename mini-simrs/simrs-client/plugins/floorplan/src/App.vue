<script setup lang="ts">
import { onMounted, ref } from 'vue';

const units = ref<any[]>([]);

onMounted(async () => {
  try {
    const res = await fetch('/api/public/board', { headers: { Accept: 'application/json' } });
    if (res.ok) {
      const data = await res.json();
      units.value = data.units || [];
    }
  } catch {
    // Fallback empty state
  }
});
</script>

<template>
  <main>
    <span>SIMRS · PLUGIN</span>
    <h1>Floorplan</h1>
    <p>Pemetaan unit layanan aktif berdasarkan konfigurasi HRIS/Unit pada server SIMRS.</p>
    <section>
      <b v-if="!units.length">Belum ada unit layanan aktif</b>
      <div v-else style="display:grid;gap:10px">
        <div v-for="u in units" :key="u.id">
          <b>{{ u.name }} ({{ u.code }})</b>
          <small>{{ u.floor_label }} · Prefix Antrean {{ u.queue_prefix }}</small>
        </div>
      </div>
    </section>
  </main>
</template>
