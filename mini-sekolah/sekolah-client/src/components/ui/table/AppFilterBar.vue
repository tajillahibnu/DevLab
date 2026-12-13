<script setup lang="ts">
import { Filter, RefreshCw, RotateCcw } from 'lucide-vue-next';
import AppTableWidgetMenu from './AppTableWidgetMenu.vue';

withDefaults(
  defineProps<{
    label?: string;
    hasActive?: boolean;
    loading?: boolean;
    showReload?: boolean;
    reloadLabel?: string;
    resetLabel?: string;
  }>(),
  {
    label: 'Filter',
    hasActive: false,
    loading: false,
    showReload: true,
    reloadLabel: 'Muat Ulang',
    resetLabel: 'Reset',
  },
);

const emit = defineEmits<{
  reset: [];
  reload: [];
}>();
</script>

<template>
  <div class="tbl-filter-bar">
    <div v-if="Boolean($slots.default) || hasActive" class="tbl-filter-controls">
      <span class="tbl-filter-label">
        <Filter :size="12" />
        <span>{{ label }}</span>
      </span>

      <slot />

      <button
        v-if="hasActive"
        type="button"
        class="tbl-filter-reset"
        @click="emit('reset')"
      >
        <RotateCcw :size="12" />
        <span>{{ resetLabel }}</span>
      </button>
    </div>

    <div class="tbl-filter-right">
      <slot name="right" />
      <button
        v-if="showReload"
        type="button"
        class="tbl-reload-btn"
        :disabled="loading"
        title="Muat ulang data"
        @click="emit('reload')"
      >
        <RefreshCw :size="13" :class="{ 'spin-icon': loading }" />
        <span>{{ reloadLabel }}</span>
      </button>
      <AppTableWidgetMenu />
    </div>
  </div>
</template>
