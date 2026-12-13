<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Check, Copy } from 'lucide-vue-next';
import AppModal from './AppModal.vue';

export type DetailModalVariant = 'D3' | 'D1' | 'D4';
export type DetailBadgeTone = 'teal' | 'neutral' | 'amber' | 'rose' | 'blue';

export interface DetailProfile {
  avatarText?: string;
  name: string;
  code?: string;
  subtitle?: string;
  badge?: string;
  badgeTone?: DetailBadgeTone;
}

export interface DetailRowItem {
  key?: string;
  label: string;
  value?: string | number | null;
  mono?: boolean;
  copyable?: boolean;
  copyValue?: string;
  badge?: string;
  badgeTone?: DetailBadgeTone;
}

export interface DetailSection {
  key: string;
  title: string;
  tabLabel?: string;
  rows: DetailRowItem[];
}

const props = withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    subtitle?: string;
    variant?: DetailModalVariant;
    profile?: DetailProfile | null;
    sections: DetailSection[];
    initialTab?: string;
    wide?: boolean;
    nested?: boolean;
    showBack?: boolean;
    closeLabel?: string;
    actionLabel?: string;
    showAction?: boolean;
  }>(),
  {
    subtitle: '',
    variant: 'D3',
    profile: null,
    initialTab: '',
    wide: false,
    nested: false,
    showBack: false,
    closeLabel: 'Tutup',
    actionLabel: '',
    showAction: false,
  },
);

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'back'): void;
  (e: 'action'): void;
}>();

const activeTabKey = ref('');
const copiedId = ref('');
let copiedTimer: ReturnType<typeof setTimeout> | null = null;

function resolveInitialTab() {
  if (!props.sections.length) {
    activeTabKey.value = '';
    return;
  }
  if (props.initialTab && props.sections.some((section) => section.key === props.initialTab)) {
    activeTabKey.value = props.initialTab;
    return;
  }
  activeTabKey.value = props.sections[0]?.key || '';
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      resolveInitialTab();
      copiedId.value = '';
    }
  },
  { immediate: true },
);

watch(
  () => props.sections,
  (list) => {
    if (!list.length) {
      activeTabKey.value = '';
      return;
    }
    if (!list.some((section) => section.key === activeTabKey.value)) {
      resolveInitialTab();
    }
  },
  { deep: false },
);

onBeforeUnmount(() => {
  if (copiedTimer) {
    clearTimeout(copiedTimer);
    copiedTimer = null;
  }
});

const activeSection = computed(() => {
  return props.sections.find((section) => section.key === activeTabKey.value) || props.sections[0] || null;
});

const visibleSections = computed(() => {
  if (props.variant === 'D3') {
    return activeSection.value ? [activeSection.value] : [];
  }
  return props.sections;
});

const rowStyleClass = computed(() => (props.variant === 'D1' ? 'is-d1' : 'is-d4'));

const avatarDisplay = computed(() => {
  const raw = props.profile?.avatarText?.trim();
  if (raw) return raw;
  const words = String(props.profile?.name || '')
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (!words.length) return '?';
  if (words.length === 1) return words[0].slice(0, 2).toUpperCase();
  return `${words[0][0] || ''}${words[1][0] || ''}`.toUpperCase();
});

function formatValue(val: DetailRowItem['value']): string {
  if (val === null || val === undefined) return '-';
  const str = String(val).trim();
  return str === '' ? '-' : str;
}

function canCopyRow(row: DetailRowItem): boolean {
  if (!row.copyable) return false;
  const target = formatValue(row.copyValue ?? row.value);
  return target !== '-';
}

async function copyRowValue(row: DetailRowItem, rowId: string) {
  const target = formatValue(row.copyValue ?? row.value);
  if (target === '-') return;
  try {
    await navigator.clipboard?.writeText(target);
  } catch {
    // Abaikan jika clipboard API diblokir di environment non-HTTPS.
  }
  copiedId.value = rowId;
  if (copiedTimer) clearTimeout(copiedTimer);
  copiedTimer = setTimeout(() => {
    if (copiedId.value === rowId) copiedId.value = '';
  }, 1200);
}
</script>

<template>
  <AppModal
    :open="open"
    :title="title"
    :subtitle="subtitle"
    :wide="wide"
    :nested="nested"
    :show-back="showBack"
    :flush-body="true"
    @close="emit('close')"
    @back="emit('back')"
  >
    <div v-if="profile" class="his-detail-banner" :class="{ 'is-with-tabs': variant === 'D3' && sections.length > 0 }">
      <div class="his-detail-hero">
        <div class="his-detail-hero-left">
          <div class="his-detail-avatar">{{ avatarDisplay }}</div>
          <div class="his-detail-hero-meta">
            <div class="his-detail-name">{{ profile.name }}</div>
            <div v-if="profile.code || profile.subtitle" class="his-detail-sub">
              <span v-if="profile.code" class="his-detail-code-pill mono-num">{{ profile.code }}</span>
              <span v-if="profile.subtitle">{{ profile.subtitle }}</span>
            </div>
          </div>
        </div>
        <span
          v-if="profile.badge"
          class="his-detail-badge"
          :class="`is-${profile.badgeTone || 'teal'}`"
        >
          {{ profile.badge }}
        </span>
      </div>

      <slot name="banner-extra" />

      <div v-if="variant === 'D3' && sections.length > 0" class="his-detail-tabs" role="tablist">
        <button
          v-for="section in sections"
          :key="section.key"
          type="button"
          role="tab"
          :aria-selected="activeSection?.key === section.key"
          class="his-detail-tab"
          :class="{ 'is-active': activeSection?.key === section.key }"
          @click="activeTabKey = section.key"
        >
          {{ section.tabLabel || section.title }}
        </button>
      </div>
    </div>

    <div
      v-if="variant === 'D3' && !profile && sections.length > 1"
      class="his-detail-tabs-standalone"
      role="tablist"
    >
      <button
        v-for="section in sections"
        :key="section.key"
        type="button"
        role="tab"
        :aria-selected="activeSection?.key === section.key"
        class="his-detail-tab"
        :class="{ 'is-active': activeSection?.key === section.key }"
        @click="activeTabKey = section.key"
      >
        {{ section.tabLabel || section.title }}
      </button>
    </div>

    <div
      v-for="section in visibleSections"
      :key="section.key"
      :class="variant !== 'D3' ? 'his-l3-section is-open' : ''"
    >
      <div v-if="variant !== 'D3'" class="his-l3-band is-static">
        <span class="his-l3-band-title">{{ section.title }}</span>
      </div>
      <div class="his-detail-rows" :class="rowStyleClass">
        <div
          v-for="(row, idx) in section.rows"
          :key="row.key || `${section.key}-${idx}`"
          class="his-detail-row"
          :class="rowStyleClass"
        >
          <span class="his-detail-key">{{ row.label }}</span>
          <div class="his-detail-val-wrap">
            <span class="his-detail-val" :class="{ 'mono-num': row.mono }">{{ formatValue(row.value) }}</span>
            <span
              v-if="row.badge"
              class="his-detail-badge is-sm"
              :class="`is-${row.badgeTone || 'neutral'}`"
            >
              {{ row.badge }}
            </span>
            <button
              v-if="canCopyRow(row)"
              type="button"
              class="his-detail-copy-btn"
              :class="{ 'is-copied': copiedId === `${section.key}-${idx}` }"
              @click="copyRowValue(row, `${section.key}-${idx}`)"
            >
              <Check v-if="copiedId === `${section.key}-${idx}`" :size="11" />
              <Copy v-else :size="11" />
              <span>{{ copiedId === `${section.key}-${idx}` ? 'Disalin!' : 'Salin' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <slot name="after-body" />

    <template #footer>
      <slot name="footer">
        <button type="button" class="btn-secondary" @click="emit('close')">
          {{ closeLabel }}
        </button>
        <button
          v-if="showAction && actionLabel"
          type="button"
          class="btn-save"
          @click="emit('action')"
        >
          {{ actionLabel }}
        </button>
      </slot>
    </template>
  </AppModal>
</template>
