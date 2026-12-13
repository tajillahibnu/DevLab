<script setup lang="ts">
import { computed } from 'vue';
import { BarChart3 } from 'lucide-vue-next';
import { activeHeaderWidgets, openWidgetDrawer } from '@/lib/headerWidgets';
import AppRowMenu, { type AppRowMenuItem } from './AppRowMenu.vue';

const items = computed<AppRowMenuItem[]>(() =>
  activeHeaderWidgets.value.length > 0
    ? [
        {
          id: 'widget-summary',
          label: `Ringkasan Data (${activeHeaderWidgets.value.length})`,
          icon: BarChart3,
          onClick: openWidgetDrawer,
        },
      ]
    : [],
);
</script>

<template>
  <AppRowMenu
    v-if="items.length > 0"
    :items="items"
    title="Opsi Informasi"
    aria-label="Opsi ringkasan data"
  />
</template>
