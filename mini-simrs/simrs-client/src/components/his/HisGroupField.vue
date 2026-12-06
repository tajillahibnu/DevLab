<script setup lang="ts">
import { ChevronDown, ChevronRight, Pencil } from 'lucide-vue-next';
import { ref } from 'vue';

export interface HisSummaryRow {
  label: string;
  value?: string | number | null;
}

const props = withDefaults(
  defineProps<{
    title: string;
    hasData: boolean;
    items?: HisSummaryRow[];
    editLabel?: string;
    badge?: string;
    defaultExpanded?: boolean;
  }>(),
  {
    items: () => [],
    editLabel: 'Edit Detail',
    defaultExpanded: true,
  },
);

const emit = defineEmits<{
  (e: 'open'): void;
}>();

const isExpanded = ref(props.defaultExpanded);
</script>

<template>
  <div v-if="hasData" class="his-summary-card">
    <button type="button" class="his-summary-head" @click="isExpanded = !isExpanded">
      <span class="his-summary-title">
        <span>{{ title }}</span>
        <span v-if="badge" class="pill-badge" data-tone="blue">{{ badge }}</span>
      </span>
      <ChevronDown :size="17" class="his-chevron" :class="{ 'his-chevron--open': isExpanded }" />
    </button>

    <div v-if="isExpanded" class="his-summary-body">
      <button type="button" class="his-summary-edit" @click="emit('open')">
        <Pencil :size="11" />
        <span>{{ editLabel }}</span>
      </button>

      <slot name="summary">
        <div class="his-summary-list">
          <div v-for="(row, idx) in items" :key="idx" class="his-summary-item">
            <small>{{ row.label }}</small>
            <strong>{{ row.value !== undefined && row.value !== null && String(row.value).trim() !== '' ? row.value : '-' }}</strong>
          </div>
        </div>
      </slot>
    </div>
  </div>

  <button v-else type="button" class="his-group-trigger" @click="emit('open')">
    <span class="his-group-trigger-label">{{ title }}</span>
    <span class="his-group-trigger-right">
      <span v-if="badge" class="pill-badge" data-tone="blue">{{ badge }}</span>
      <ChevronRight :size="16" />
    </span>
  </button>
</template>
