<script setup lang="ts">
import { onMounted, ref } from 'vue';

const schoolName = ref('Sekolah');
const rooms = ref<any[]>([]);

onMounted(async () => {
  try {
    const res = await fetch('/api/public/board', { headers: { Accept: 'application/json' } });
    if (res.ok) {
      const data = await res.json();
      schoolName.value = data.school?.name || 'Sekolah';
      rooms.value = data.rooms || [];
    }
  } catch {
    // Fallback empty state
  }
});
</script>

<template>
  <main>
    <span>{{ schoolName }} · DENAH GEDUNG &amp; KELAS</span>
    <h1>Floorplan Sekolah</h1>
    <p>Pemetaan ruang kelas, laboratorium, dan kantor layanan aktif berdasarkan data HRIS Sekolah.</p>
    <section>
      <b v-if="!rooms.length">Belum ada ruangan aktif</b>
      <div v-else style="display:grid;gap:10px">
        <div v-for="r in rooms" :key="r.id">
          <b>{{ r.name }} ({{ r.code }})</b>
          <small>{{ r.floor_label }} · {{ r.room_type }} · Kapasitas {{ r.capacity }} siswa</small>
        </div>
      </div>
    </section>
  </main>
</template>
