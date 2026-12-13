<script setup lang="ts">
import type { Component } from 'vue';

export interface AppTabItem {
  value: string;
  label: string;
  icon?: Component;
  count?: number | null;
  disabled?: boolean;
}

const modelValue = defineModel<string>({ required: true });

withDefaults(
  defineProps<{
    items: AppTabItem[];
    ariaLabel?: string;
  }>(),
  {
    ariaLabel: 'Navigasi Tab',
  },
);

function selectTab(item: AppTabItem) {
  if (item.disabled) return;
  modelValue.value = item.value;
}
</script>

<template>
  <div class="app-tabs-bar" role="tablist" :aria-label="ariaLabel">
    <button
      v-for="item in items"
      :key="item.value"
      type="button"
      role="tab"
      :aria-selected="modelValue === item.value"
      :disabled="item.disabled"
      class="app-tab-btn"
      :class="{ active: modelValue === item.value }"
      @click="selectTab(item)"
    >
      <component :is="item.icon" v-if="item.icon" :size="14" class="app-tab-icon" />
      <span>{{ item.label }}</span>
      <span
        v-if="item.count !== undefined && item.count !== null"
        class="app-tab-count"
      >
        {{ item.count }}
      </span>
    </button>
  </div>
</template>
