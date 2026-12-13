<script setup lang="ts">
import type { Component } from 'vue';
import { onMounted, onUnmounted } from 'vue';
import { Layers, X } from 'lucide-vue-next';

const props = withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    subtitle?: string;
    icon?: Component;
    wide?: boolean;
    nested?: boolean;
    flushBody?: boolean;
    closeOnBackdrop?: boolean;
  }>(),
  {
    subtitle: '',
    icon: Layers,
    wide: false,
    nested: false,
    flushBody: true,
    closeOnBackdrop: true,
  },
);

const emit = defineEmits<{
  close: [];
}>();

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
    <div
      v-if="open"
      class="widget-drawer-backdrop"
      :class="{ 'is-nested': nested }"
      @click.self="closeOnBackdrop && emit('close')"
    >
      <div
        class="widget-drawer-panel"
        :class="{ 'is-wide': wide }"
        role="dialog"
        aria-modal="true"
        :aria-label="title"
      >
        <div class="widget-drawer-head">
          <div class="widget-drawer-title">
            <span class="widget-drawer-ico">
              <component :is="icon" :size="15" />
            </span>
            <div>
              <strong>{{ title }}</strong>
              <small v-if="subtitle">{{ subtitle }}</small>
            </div>
          </div>
          <button
            type="button"
            class="modal-head-icon-btn modal-head-close"
            title="Tutup panel"
            aria-label="Tutup panel"
            @click="emit('close')"
          >
            <X :size="16" :stroke-width="2.1" />
          </button>
        </div>

        <div class="widget-drawer-body" :class="{ 'widget-w3-body': flushBody }">
          <slot />
        </div>

        <div v-if="$slots.footer" class="widget-drawer-foot">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>
