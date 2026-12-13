<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue';
import { BarChart3, X } from 'lucide-vue-next';
import type { HeaderWidgetItem } from '@/lib/headerWidgets';

const props = withDefaults(
  defineProps<{
    open: boolean;
    pageTitle?: string;
    widgets: HeaderWidgetItem[];
  }>(),
  {
    pageTitle: 'Ringkasan Halaman',
  },
);

const emit = defineEmits<{
  close: [];
}>();

const ratioWidgets = computed(() =>
  props.widgets.filter((w) => typeof w.progressPercent === 'number'),
);

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && props.open) {
    emit('close');
  }
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="widget-drawer-backdrop" @click.self="emit('close')">
      <div
        class="widget-drawer-panel"
        role="dialog"
        aria-modal="true"
        aria-label="Ringkasan Data Halaman"
      >
        <div class="widget-drawer-head">
          <div class="widget-drawer-title">
            <span class="widget-drawer-ico">
              <BarChart3 :size="15" />
            </span>
            <div>
              <strong>Ringkasan Data</strong>
              <small>{{ pageTitle }}</small>
            </div>
          </div>
          <button
            type="button"
            class="modal-head-icon-btn modal-head-close"
            title="Tutup panel"
            aria-label="Tutup ringkasan data"
            @click="emit('close')"
          >
            <X :size="16" :stroke-width="2.1" />
          </button>
        </div>

        <div class="widget-drawer-body widget-w3-body">
          <div v-if="widgets.length === 0" class="widget-drawer-empty">
            Tidak ada ringkasan widget untuk halaman ini.
          </div>

          <template v-else>
            <div class="widget-w3-band is-first">Statistik Utama Halaman</div>
            <div class="widget-w3-list">
              <div v-for="item in widgets" :key="item.id" class="widget-w3-row">
                <div class="widget-w3-left">
                  <span v-if="item.icon" class="widget-w3-ico">
                    <component :is="item.icon" :size="15" />
                  </span>
                  <div class="widget-w3-text">
                    <strong>{{ item.label }}</strong>
                    <small v-if="item.meta">{{ item.meta }}</small>
                  </div>
                </div>
                <span
                  class="widget-w3-val"
                  :class="{ 'mono-num': item.mono, 'is-compact': String(item.value).length > 8 }"
                >
                  {{ item.value }}
                </span>
              </div>
            </div>

            <template v-if="ratioWidgets.length > 0">
              <div class="widget-w3-band">Rasio &amp; Indikator</div>
              <div class="widget-w3-ratios">
                <div v-for="rw in ratioWidgets" :key="`ratio-${rw.id}`" class="widget-w3-ratio-row">
                  <div class="widget-w3-ratio-head">
                    <span>{{ rw.label }}</span>
                    <span class="mono-num">{{ rw.progressLabel || `${rw.progressPercent}%` }}</span>
                  </div>
                  <div class="widget-w3-ratio-track">
                    <div
                      class="widget-w3-ratio-fill"
                      :style="{ width: `${Math.max(0, Math.min(100, rw.progressPercent || 0))}%` }"
                    />
                  </div>
                </div>
              </div>
            </template>
          </template>
        </div>

        <div class="widget-drawer-foot">
          <span>Menampilkan {{ widgets.length }} metrik</span>
          <button type="button" class="btn-secondary btn-sm" @click="emit('close')">
            Tutup
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
