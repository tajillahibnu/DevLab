<script setup lang="ts">
import { ChevronLeft, X } from 'lucide-vue-next';

withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    wide?: boolean;
    nested?: boolean;
    showBack?: boolean;
  }>(),
  {
    wide: false,
    nested: false,
    showBack: false,
  },
);

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'back'): void;
}>();
</script>

<template>
  <div v-if="open" class="modal-backdrop" :class="{ 'is-nested': nested }" @click.self="emit('close')">
    <div class="modal-card" :class="{ 'print-modal-wide': wide }">
      <div class="modal-head">
        <div class="modal-head-left">
          <button v-if="showBack" type="button" class="his-icon-btn" title="Kembali" @click="emit('back')">
            <ChevronLeft :size="18" />
          </button>
          <h3>{{ title }}</h3>
        </div>
        <button type="button" class="his-icon-btn" title="Tutup" @click="emit('close')">
          <X :size="16" />
        </button>
      </div>
      <div class="modal-body-scroll">
        <slot />
      </div>
      <div v-if="$slots.footer" class="modal-footer-split">
        <slot name="footer" />
      </div>
    </div>
  </div>
</template>
