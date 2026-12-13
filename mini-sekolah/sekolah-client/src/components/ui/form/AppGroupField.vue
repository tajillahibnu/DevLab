<script setup lang="ts">
import { computed, ref, useSlots, watch } from 'vue';
import { ChevronDown, ChevronUp, Pencil } from 'lucide-vue-next';

export interface HisSummaryRow {
  label: string;
  value?: string | number | null;
}

const props = withDefaults(
  defineProps<{
    title: string;
    hasData?: boolean;
    items?: HisSummaryRow[];
    editLabel?: string;
    badge?: string;
    defaultExpanded?: boolean;
    initialMode?: 'view' | 'edit';
    readOnly?: boolean;
    editHint?: string;
  }>(),
  {
    hasData: true,
    items: () => [],
    editLabel: 'Edit Detail',
    defaultExpanded: true,
    initialMode: 'view',
    readOnly: false,
    editHint: 'Klik area ini untuk mengubah data',
  },
);

const emit = defineEmits<{
  (e: 'open'): void;
  (e: 'mode-change', mode: 'collapsed' | 'view' | 'edit'): void;
}>();

const slots = useSlots();
const hasInlineSlot = computed(() => Boolean(slots.default));

const isExpanded = ref(props.defaultExpanded);
const isEditing = ref(
  hasInlineSlot.value && props.defaultExpanded && props.initialMode === 'edit' && !props.readOnly,
);

watch(
  () => props.initialMode,
  (mode) => {
    if (hasInlineSlot.value && isExpanded.value && !props.readOnly) {
      isEditing.value = mode === 'edit';
    }
  },
);

function toggleHeader() {
  if (hasInlineSlot.value && isExpanded.value && isEditing.value) {
    isEditing.value = false;
    emit('mode-change', 'view');
    return;
  }

  if (isExpanded.value) {
    isExpanded.value = false;
    isEditing.value = false;
    emit('mode-change', 'collapsed');
    return;
  }

  isExpanded.value = true;
  if (hasInlineSlot.value) {
    isEditing.value = !props.readOnly && props.items.length === 0;
    emit('mode-change', isEditing.value ? 'edit' : 'view');
  } else {
    emit('mode-change', 'view');
  }
}

function handleViewAreaClick() {
  if (props.readOnly) return;
  if (hasInlineSlot.value) {
    isExpanded.value = true;
    isEditing.value = true;
    emit('mode-change', 'edit');
  } else {
    emit('open');
  }
}
</script>

<template>
  <section class="his-group-section">
    <button type="button" class="his-group-head" :aria-expanded="isExpanded" @click="toggleHeader">
      <span class="his-group-head-left">
        <span class="his-group-title">{{ title }}</span>
        <span v-if="badge" class="pill-badge" data-tone="blue">{{ badge }}</span>
      </span>
      <span class="his-group-head-right">
        <span v-if="isExpanded && !readOnly" class="his-group-mode-tag" :class="isEditing ? 'is-edit' : 'is-view'">
          {{ isEditing ? 'Edit' : 'View' }}
        </span>
        <ChevronUp v-if="isExpanded" :size="16" class="his-group-chevron is-open" />
        <ChevronDown v-else :size="16" class="his-group-chevron" />
      </span>
    </button>

    <div v-if="isExpanded" class="his-group-content">
      <div
        v-if="!isEditing"
        class="his-group-view-box"
        :class="{ 'is-clickable': !readOnly }"
        :role="readOnly ? undefined : 'button'"
        :tabindex="readOnly ? undefined : 0"
        :title="readOnly ? undefined : editHint"
        @click="handleViewAreaClick"
        @keydown.enter.prevent="handleViewAreaClick"
        @keydown.space.prevent="handleViewAreaClick"
      >
        <slot name="summary">
          <div class="his-group-view-list">
            <div v-for="(row, idx) in items" :key="idx" class="his-group-view-row">
              <span class="his-group-view-label">{{ row.label }}</span>
              <strong class="his-group-view-value">
                {{ row.value !== undefined && row.value !== null && String(row.value).trim() !== '' ? row.value : '-' }}
              </strong>
            </div>
          </div>
        </slot>

        <div v-if="!readOnly" class="his-group-view-hint">
          <span>{{ editHint }}</span>
          <Pencil :size="13" />
        </div>
      </div>

      <div v-else class="his-group-edit-body">
        <slot />
      </div>
    </div>
  </section>
</template>
