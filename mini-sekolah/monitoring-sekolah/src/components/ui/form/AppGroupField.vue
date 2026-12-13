<script setup lang="ts">
import { ref, watch } from 'vue';
import { ChevronDown, ChevronUp, Pencil } from 'lucide-vue-next';

export interface HisSummaryRow {
  label: string;
  value?: string | number | null;
}

const props = withDefaults(
  defineProps<{
    title: string;
    items?: HisSummaryRow[];
    badge?: string;
    defaultExpanded?: boolean;
    initialMode?: 'view' | 'edit';
    readOnly?: boolean;
    editHint?: string;
  }>(),
  {
    items: () => [],
    defaultExpanded: true,
    initialMode: 'view',
    readOnly: false,
    editHint: 'Klik area ini untuk mengubah data',
  },
);

const emit = defineEmits<{
  (e: 'mode-change', mode: 'collapsed' | 'view' | 'edit'): void;
}>();

const isExpanded = ref(props.defaultExpanded);
const isEditing = ref(props.defaultExpanded && props.initialMode === 'edit' && !props.readOnly);

watch(
  () => props.initialMode,
  (mode) => {
    if (isExpanded.value && !props.readOnly) {
      isEditing.value = mode === 'edit';
    }
  },
);

function toggleHeader() {
  if (isExpanded.value && isEditing.value) {
    // Mode Edit -> klik panah 1x -> kembali ke Mode View (tetap terbuka)
    isEditing.value = false;
    emit('mode-change', 'view');
    return;
  }

  if (isExpanded.value) {
    // Mode View -> klik panah -> Collapsed
    isExpanded.value = false;
    isEditing.value = false;
    emit('mode-change', 'collapsed');
    return;
  }

  // Collapsed -> klik panah -> Expand ke Mode View (atau Edit jika tidak ada items preview)
  isExpanded.value = true;
  isEditing.value = !props.readOnly && props.items.length === 0;
  emit('mode-change', isEditing.value ? 'edit' : 'view');
}

function enterEditMode() {
  if (props.readOnly) return;
  isExpanded.value = true;
  isEditing.value = true;
  emit('mode-change', 'edit');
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
      <!-- MODE VIEW: 1-Column Clickable Summary (PRIMA 3-State Pattern) -->
      <div
        v-if="!isEditing"
        class="his-group-view-box"
        :class="{ 'is-clickable': !readOnly }"
        :role="readOnly ? undefined : 'button'"
        :tabindex="readOnly ? undefined : 0"
        :title="readOnly ? undefined : editHint"
        @click="enterEditMode"
        @keydown.enter.prevent="enterEditMode"
        @keydown.space.prevent="enterEditMode"
      >
        <div class="his-group-view-list">
          <div v-for="(row, idx) in items" :key="idx" class="his-group-view-row">
            <span class="his-group-view-label">{{ row.label }}</span>
            <strong class="his-group-view-value">
              {{ row.value !== undefined && row.value !== null && String(row.value).trim() !== '' ? row.value : '-' }}
            </strong>
          </div>
        </div>

        <div v-if="!readOnly" class="his-group-view-hint">
          <span>{{ editHint }}</span>
          <Pencil :size="13" />
        </div>
      </div>

      <!-- MODE EDIT: 1-Column Inline Form Inputs -->
      <div v-else class="his-group-edit-body">
        <slot />
      </div>
    </div>
  </section>
</template>
