<script setup lang="ts">
import { GraduationCap, X } from 'lucide-vue-next';
import { AppModal } from '@/components/ui/modal';

withDefaults(
  defineProps<{
    open: boolean;
    appName?: string;
    appVersion?: string;
    roleLabel?: string;
  }>(),
  {
    appName: 'Sekolah Client',
    appVersion: '0.1.0',
    roleLabel: '',
  },
);

const emit = defineEmits<{ close: [] }>();
</script>

<template>
  <AppModal :open="open" :title="`Tentang ${appName}`" hide-header flush-body @close="emit('close')">
    <div class="role-spotlight">
      <div class="role-spotlight-top">
        <span class="role-spotlight-kicker">Informasi Aplikasi</span>
        <button type="button" class="role-spotlight-close" title="Tutup" @click="emit('close')">
          <X :size="15" />
        </button>
      </div>
      <div class="role-spotlight-main">
        <div class="role-spotlight-icon"><GraduationCap :size="22" /></div>
        <div class="role-spotlight-info">
          <div class="role-spotlight-title-row">
            <h3 class="role-spotlight-title">{{ appName }}</h3>
            <span class="role-spotlight-pill is-preview">v{{ appVersion }}</span>
          </div>
          <p class="role-spotlight-desc">Sistem Manajemen Sekolah Terpadu (Akademik, HRIS, Sarpras, SPP &amp; Print Gate).</p>
        </div>
      </div>
    </div>
    <div class="about-modal-body">
      <div class="about-spec-grid">
        <div class="about-spec-item"><span class="about-spec-label">Nama Aplikasi</span><strong class="about-spec-value">{{ appName }}</strong></div>
        <div class="about-spec-item"><span class="about-spec-label">Versi Rilis</span><strong class="about-spec-value mono">v{{ appVersion }}</strong></div>
        <div class="about-spec-item"><span class="about-spec-label">Peran Aktif</span><strong class="about-spec-value">{{ roleLabel || 'Staf Sekolah' }}</strong></div>
        <div class="about-spec-item"><span class="about-spec-label">Keamanan Lisensi</span><strong class="about-spec-value">ECDSA ES256 · Print Gate</strong></div>
      </div>
    </div>
    <template #footer>
      <span class="about-footer-copy">{{ appName }} · Workstation Sekolah</span>
      <button type="button" class="btn-primary" @click="emit('close')">Tutup</button>
    </template>
  </AppModal>
</template>
