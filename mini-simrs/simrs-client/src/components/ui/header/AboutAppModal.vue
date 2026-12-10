<script setup lang="ts">
import { BriefcaseMedical, X } from 'lucide-vue-next';
import { AppModal } from '@/components/ui/modal';

withDefaults(
  defineProps<{
    open: boolean;
    appName?: string;
    appVersion?: string;
    roleLabel?: string;
    licenseSummary?: string;
  }>(),
  {
    appName: 'SIMRS Client',
    appVersion: '0.1.0',
    roleLabel: '',
    licenseSummary: 'Lisensi ES256',
  },
);

const emit = defineEmits<{
  close: [];
}>();
</script>

<template>
  <AppModal
    :open="open"
    :title="`Tentang ${appName}`"
    hide-header
    flush-body
    @close="emit('close')"
  >
    <div class="role-spotlight">
      <div class="role-spotlight-top">
        <span class="role-spotlight-kicker">Informasi Aplikasi</span>
        <button
          type="button"
          class="role-spotlight-close"
          title="Tutup"
          aria-label="Tutup dialog"
          @click="emit('close')"
        >
          <X :size="15" />
        </button>
      </div>

      <div class="role-spotlight-main">
        <div class="role-spotlight-icon">
          <BriefcaseMedical :size="22" />
        </div>
        <div class="role-spotlight-info">
          <div class="role-spotlight-title-row">
            <h3 class="role-spotlight-title">{{ appName }}</h3>
            <span class="role-spotlight-pill is-preview">v{{ appVersion }}</span>
          </div>
          <p class="role-spotlight-desc">
            Sistem Informasi Manajemen Klinik &amp; Rumah Sakit terintegrasi dengan verifikasi lisensi ES256.
          </p>
        </div>
      </div>
    </div>

    <div class="about-modal-body">
      <div class="about-spec-grid">
        <div class="about-spec-item">
          <span class="about-spec-label">Nama Aplikasi</span>
          <strong class="about-spec-value">{{ appName }}</strong>
        </div>
        <div class="about-spec-item">
          <span class="about-spec-label">Versi Rilis</span>
          <strong class="about-spec-value mono">v{{ appVersion }}</strong>
        </div>
        <div class="about-spec-item">
          <span class="about-spec-label">Peran Aktif</span>
          <strong class="about-spec-value">{{ roleLabel || 'Operator' }}</strong>
        </div>
        <div class="about-spec-item">
          <span class="about-spec-label">Status Cetak / Lisensi</span>
          <strong class="about-spec-value">{{ licenseSummary }}</strong>
        </div>
      </div>

      <div class="about-desc-box">
        <p class="about-desc-title">Tentang Sistem</p>
        <p class="about-desc-text">
          Platform operasional harian klinik &amp; rumah sakit mencakup antrian, pendaftaran &amp; rawat jalan, farmasi,
          billing, inventaris, layanan, HRIS, serta kontrol cetak berbasis lisensi kriptografi ES256.
        </p>
      </div>

      <div class="about-shortcuts">
        <span class="about-shortcut-item"><kbd>Ctrl K</kbd> Cari data tabel</span>
        <span class="about-shortcut-item"><kbd>Esc</kbd> Tutup dialog / reset pencarian</span>
      </div>
    </div>

    <template #footer>
      <span class="about-footer-copy">{{ appName }} · Klinik &amp; RS</span>
      <button type="button" class="btn-primary" @click="emit('close')">
        Tutup
      </button>
    </template>
  </AppModal>
</template>
