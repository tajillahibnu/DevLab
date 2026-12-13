<script setup lang="ts">
import { onUnmounted, useId, watch } from 'vue';
import { ChevronLeft, X } from 'lucide-vue-next';

const props = withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    subtitle?: string;
    wide?: boolean;
    nested?: boolean;
    showBack?: boolean;
    hideHeader?: boolean;
    flushBody?: boolean;
    closeOnBackdrop?: boolean;
    closeOnEscape?: boolean;
  }>(),
  {
    subtitle: '',
    wide: false,
    nested: false,
    showBack: false,
    hideHeader: false,
    flushBody: false,
    closeOnBackdrop: false,
    closeOnEscape: false,
  },
);

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'back'): void;
}>();

const titleId = useId();
const modalId = useId();

function onKeydown(event: KeyboardEvent) {
  if (!props.closeOnEscape || event.key !== 'Escape') return;
  const topModal = openModalStack[openModalStack.length - 1];
  if (topModal === modalId) {
    event.stopPropagation();
    emit('close');
  }
}

function registerOpen() {
  if (!openModalStack.includes(modalId)) {
    openModalStack.push(modalId);
  }
  syncBodyLock();
  if (typeof document !== 'undefined') {
    document.addEventListener('keydown', onKeydown);
  }
}

function unregisterOpen() {
  const idx = openModalStack.indexOf(modalId);
  if (idx >= 0) {
    openModalStack.splice(idx, 1);
  }
  syncBodyLock();
  if (typeof document !== 'undefined') {
    document.removeEventListener('keydown', onKeydown);
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) registerOpen();
    else unregisterOpen();
  },
  { immediate: true },
);

onUnmounted(unregisterOpen);
</script>

<script lang="ts">
const openModalStack: string[] = [];

function syncBodyLock() {
  if (typeof document === 'undefined') return;
  document.body.style.overflow = openModalStack.length > 0 ? 'hidden' : '';
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="modal-backdrop"
      :class="{ 'is-nested': nested }"
      @click.self="closeOnBackdrop && emit('close')"
    >
      <div
        class="modal-card"
        :class="{ 'print-modal-wide': wide }"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="hideHeader ? undefined : titleId"
        :aria-label="hideHeader ? title : undefined"
      >
        <div v-if="!hideHeader" class="modal-head">
          <div class="modal-head-left">
            <button
              type="button"
              class="modal-head-icon-btn modal-head-back"
              :title="showBack ? 'Kembali' : 'Tutup'"
              :aria-label="showBack ? 'Kembali' : 'Tutup dialog'"
              @click="showBack ? emit('back') : emit('close')"
            >
              <ChevronLeft :size="17" :stroke-width="2.2" />
            </button>
            <h3 :id="titleId" class="modal-head-title">{{ title }}</h3>
          </div>
          <button
            type="button"
            class="modal-head-icon-btn modal-head-close"
            title="Tutup"
            aria-label="Tutup dialog"
            @click="emit('close')"
          >
            <X :size="16" :stroke-width="2.1" />
          </button>
        </div>

        <div class="modal-body-scroll" :class="{ 'is-flush': flushBody }">
          <slot />
        </div>

        <div v-if="$slots.footer" class="modal-footer-split">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>
