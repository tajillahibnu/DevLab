<script setup lang="ts">
import { Check, ChevronsUpDown, Search, X } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, useId, useSlots, watch } from 'vue';

export interface AppSelectOption {
  value: string | number;
  label: string;
  subtitle?: string;
  keywords?: string;
  searchText?: string;
  disabled?: boolean;
  raw?: any;
}

export interface AppSelectProps {
  id?: string;
  options?: Array<any>;
  itemTitle?: string | ((item: any) => string);
  itemSubtitle?: string | ((item: any) => string);
  itemKeywords?: string | ((item: any) => string);
  itemValue?: string | ((item: any) => any);
  variant?: 'boxed' | 'inset' | 'line' | 'outlined' | 'underline' | 'filter';
  size?: 'sm' | 'md';
  label?: string;
  prefixLabel?: string;
  placeholder?: string;
  searchPlaceholder?: string;
  clearable?: boolean;
  searchable?: boolean;
  inlineSearch?: boolean;
  loading?: boolean;
  disabled?: boolean;
  guideText?: string;
  errorText?: string;
}

const modelValue = defineModel<any>();

const props = withDefaults(defineProps<AppSelectProps>(), {
  id: () => useId(),
  options: () => [],
  itemTitle: 'label',
  itemValue: 'value',
  variant: 'inset',
  size: 'md',
  searchPlaceholder: 'Cari pilihan...',
  clearable: false,
  searchable: false,
  inlineSearch: false,
  loading: false,
});

const emit = defineEmits<{
  select: [option: AppSelectOption];
  clear: [];
  search: [query: string];
}>();

const slots = useSlots();
const triggerRef = ref<HTMLElement | null>(null);
const menuRef = ref<HTMLElement | null>(null);
const searchInputRef = ref<HTMLInputElement | null>(null);
const inlineInputRef = ref<HTMLInputElement | null>(null);
const isOpen = ref(false);
const isFocused = ref(false);
const searchQuery = ref('');
const inlineText = ref('');
const isTypingInline = ref(false);
const activeOptionIndex = ref(-1);
const menuStyle = ref<Record<string, string>>({});

function resolveField(item: any, accessor: string | ((x: any) => any) | undefined, fallbackKey: string) {
  if (item === null || item === undefined) return '';
  if (typeof item !== 'object') return item;
  if (typeof accessor === 'function') return accessor(item);
  if (accessor && item[accessor] !== undefined) return item[accessor];
  return item[fallbackKey] ?? '';
}

const normalizedOptions = computed<AppSelectOption[]>(() =>
  (props.options ?? []).map((item) => {
    if (typeof item !== 'object' || item === null) {
      return { value: item, label: String(item), raw: item };
    }
    const label = String(resolveField(item, props.itemTitle, 'title') || resolveField(item, 'label', 'nama') || '');
    const value = resolveField(item, props.itemValue, 'id');
    const subtitleRaw = props.itemSubtitle ? resolveField(item, props.itemSubtitle, 'subtitle') : item.subtitle;
    const keywordsRaw = props.itemKeywords ? resolveField(item, props.itemKeywords, 'keywords') : item.keywords;
    return {
      value,
      label,
      subtitle: subtitleRaw ? String(subtitleRaw) : undefined,
      keywords: keywordsRaw ? String(keywordsRaw) : undefined,
      searchText: item.searchText !== undefined ? String(item.searchText) : undefined,
      disabled: Boolean(item.disabled),
      raw: item,
    };
  }),
);

const selectedOption = computed(() =>
  normalizedOptions.value.find((opt) => String(opt.value) === String(modelValue.value ?? '')),
);

const hasValue = computed(() =>
  modelValue.value !== null && modelValue.value !== undefined && String(modelValue.value) !== '',
);

const displayLabel = computed(() => {
  if (selectedOption.value) return selectedOption.value.label;
  if (hasValue.value) return String(modelValue.value);
  return '';
});

const isError = computed(() => Boolean(props.errorText?.trim()));
const isFloated = computed(() => isFocused.value || isOpen.value || hasValue.value || (props.inlineSearch && Boolean(inlineText.value)));
const showSearch = computed(() => !props.inlineSearch && (props.searchable || normalizedOptions.value.length > 7));

watch(
  [selectedOption, () => props.inlineSearch],
  ([opt, inline]) => {
    if (!inline) return;
    if (!isTypingInline.value) {
      inlineText.value = opt ? opt.label : '';
    }
  },
  { immediate: true },
);

const filteredOptions = computed(() => {
  const tokens = searchQuery.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
  if (!tokens.length) return normalizedOptions.value;
  return normalizedOptions.value.filter((opt) => {
    const haystack = (
      opt.searchText !== undefined
        ? opt.searchText
        : `${opt.label} ${opt.subtitle || ''} ${opt.keywords || ''}`
    ).toLowerCase();
    return tokens.every((token) => haystack.includes(token));
  });
});

function updatePosition() {
  const el = triggerRef.value;
  if (!el) return;
  const rect = el.getBoundingClientRect();
  const spaceBelow = window.innerHeight - rect.bottom;
  const openAbove = spaceBelow < 230 && rect.top > spaceBelow;
  menuStyle.value = {
    left: `${Math.max(8, rect.left)}px`,
    width: `${Math.max(rect.width, 200)}px`,
    ...(openAbove
      ? { bottom: `${window.innerHeight - rect.top + 6}px` }
      : { top: `${rect.bottom + 6}px` }),
  };
}

async function openMenu() {
  if (props.disabled) return;
  isOpen.value = true;
  if (!props.inlineSearch) {
    searchQuery.value = '';
  }
  await nextTick();
  updatePosition();
  if (showSearch.value) {
    nextTick(() => searchInputRef.value?.focus());
  }
}

function closeMenu() {
  isOpen.value = false;
  searchQuery.value = '';
  isTypingInline.value = false;
  activeOptionIndex.value = -1;
  if (props.inlineSearch) {
    inlineText.value = selectedOption.value ? selectedOption.value.label : '';
  }
}

watch(searchQuery, (q) => {
  if (isOpen.value) {
    emit('search', q);
  }
});

function toggleMenu() {
  if (props.inlineSearch) {
    if (!props.disabled) {
      inlineInputRef.value?.focus();
      if (!isOpen.value) void openMenu();
    }
    return;
  }
  if (isOpen.value) closeMenu();
  else void openMenu();
}

function handleInlineFocus() {
  if (props.disabled) return;
  isFocused.value = true;
  if (!isTypingInline.value && inlineText.value) {
    nextTick(() => inlineInputRef.value?.select());
  }
  if (!isOpen.value) {
    searchQuery.value = '';
    void openMenu();
  }
}

function handleInlineInput() {
  isTypingInline.value = true;
  searchQuery.value = inlineText.value;
  activeOptionIndex.value = 0;
  if (!isOpen.value) {
    void openMenu();
  }
  if (!inlineText.value.trim() && hasValue.value) {
    modelValue.value = '';
    emit('clear');
  }
}

function handleInlineKeydown(e: KeyboardEvent) {
  if (props.disabled) return;
  if (e.key === 'ArrowDown') {
    e.preventDefault();
    if (!isOpen.value) {
      void openMenu();
    }
    const list = filteredOptions.value;
    if (!list.length) return;
    let next = activeOptionIndex.value + 1;
    while (next < list.length && list[next]?.disabled) next += 1;
    if (next < list.length) activeOptionIndex.value = next;
    return;
  }
  if (e.key === 'ArrowUp') {
    e.preventDefault();
    const list = filteredOptions.value;
    if (!list.length) return;
    let prev = activeOptionIndex.value - 1;
    while (prev >= 0 && list[prev]?.disabled) prev -= 1;
    if (prev >= 0) activeOptionIndex.value = prev;
    return;
  }
  if (e.key === 'Enter' && isOpen.value) {
    const list = filteredOptions.value;
    const candidate =
      (activeOptionIndex.value >= 0 ? list[activeOptionIndex.value] : null) ||
      list.find((opt) => !opt.disabled);
    if (candidate && !candidate.disabled) {
      e.preventDefault();
      chooseOption(candidate);
    }
    return;
  }
  if (e.key === 'Escape') {
    e.preventDefault();
    closeMenu();
    return;
  }
  if (e.key === 'Tab') {
    closeMenu();
  }
}

function chooseOption(opt: AppSelectOption) {
  if (opt.disabled) return;
  modelValue.value = opt.value;
  isTypingInline.value = false;
  if (props.inlineSearch) {
    inlineText.value = opt.label;
  }
  emit('select', opt);
  closeMenu();
}

function handleClear(e: Event) {
  e.stopPropagation();
  if (props.disabled) return;
  modelValue.value = '';
  inlineText.value = '';
  searchQuery.value = '';
  isTypingInline.value = false;
  emit('clear');
  if (props.inlineSearch) {
    void openMenu();
    nextTick(() => inlineInputRef.value?.focus());
    return;
  }
  closeMenu();
}

function handleDocumentClick(e: MouseEvent) {
  if (!isOpen.value) return;
  const target = e.target as Node;
  if (triggerRef.value?.contains(target) || menuRef.value?.contains(target)) return;
  closeMenu();
}

function handleViewportChange() {
  if (isOpen.value) updatePosition();
}

onMounted(() => {
  document.addEventListener('mousedown', handleDocumentClick);
  window.addEventListener('scroll', handleViewportChange, true);
  window.addEventListener('resize', handleViewportChange);
});

onUnmounted(() => {
  document.removeEventListener('mousedown', handleDocumentClick);
  window.removeEventListener('scroll', handleViewportChange, true);
  window.removeEventListener('resize', handleViewportChange);
});
</script>

<template>
  <div
    class="his-field"
    :class="[
      variant === 'underline' ? 'his-field--underline' : '',
      variant === 'outlined' ? 'his-field--outlined' : '',
      variant === 'filter' ? 'his-field--filter' : '',
      isFocused || isOpen ? 'his-field--focused' : '',
      isError ? 'his-field--error' : '',
    ]"
  >
    <label
      v-if="(variant === 'boxed' || variant === 'line') && label"
      :for="id"
      class="his-field-label"
      :class="{
        'is-focused': isFocused || isOpen,
        'is-error': isError,
      }"
    >
      {{ label }}
    </label>

    <label
      v-else-if="variant === 'underline' && label"
      :for="id"
      class="his-label-float"
      :class="{
        floated: isFloated,
        error: isError,
        'with-prepend': Boolean(slots['prepend-inner']),
      }"
    >
      {{ label }}
    </label>

    <div
      v-if="variant === 'filter'"
      :id="id"
      ref="triggerRef"
      role="combobox"
      :aria-expanded="isOpen"
      :aria-disabled="disabled"
      :tabindex="disabled ? -1 : 0"
      class="his-filter-trigger"
      :class="{
        'is-open': isOpen,
        'is-active': hasValue,
        'is-disabled': disabled,
      }"
      @click="toggleMenu"
      @focus="!inlineSearch && (isFocused = true)"
      @blur="!inlineSearch && (isFocused = false)"
      @keydown.enter.prevent="!inlineSearch && toggleMenu()"
      @keydown.space.prevent="!inlineSearch && toggleMenu()"
      @keydown.esc.prevent="closeMenu"
    >
      <span v-if="prefixLabel" class="his-filter-prefix">{{ prefixLabel }}:</span>
      <span class="his-filter-val">{{ displayLabel || placeholder || 'Semua' }}</span>
      <button
        v-if="clearable && hasValue && !disabled"
        type="button"
        class="his-filter-clear"
        tabindex="-1"
        title="Hapus filter"
        aria-label="Hapus filter"
        @click="handleClear"
      >
        <X :size="11" :stroke-width="2.4" />
      </button>
      <ChevronsUpDown :size="13" class="his-filter-chevron" :class="{ 'is-open': isOpen }" />
    </div>

    <div
      v-else
      :id="inlineSearch ? undefined : id"
      ref="triggerRef"
      role="combobox"
      :aria-expanded="isOpen"
      :tabindex="disabled || inlineSearch ? -1 : 0"
      class="his-select-trigger"
      :class="
        variant === 'boxed'
          ? [
              'his-box',
              size === 'sm' ? 'his-box--sm' : '',
              isFocused || isOpen ? 'his-box--focused' : '',
              isError ? 'his-box--error' : '',
              disabled ? 'his-box--disabled' : '',
            ]
          : variant === 'inset'
            ? [
                'his-inset',
                size === 'sm' ? 'his-inset--sm' : '',
                isFocused || isOpen ? 'his-inset--focused' : '',
                isError ? 'his-inset--error' : '',
                disabled ? 'his-inset--disabled' : '',
              ]
            : variant === 'outlined'
              ? [
                  'his-outlined',
                  size === 'sm' ? 'his-outlined--sm' : '',
                  isFocused || isOpen ? 'his-outlined--focused' : '',
                  isError ? 'his-outlined--error' : '',
                  disabled ? 'his-outlined--disabled' : '',
                ]
              : variant === 'line'
                ? ['his-line-row', size === 'sm' ? 'his-line-row--sm' : '', disabled ? 'his-line-row--disabled' : '']
                : 'his-control-row'
      "
      @click="toggleMenu"
      @focus="!inlineSearch && (isFocused = true)"
      @blur="!inlineSearch && (isFocused = false)"
      @keydown.enter.prevent="!inlineSearch && toggleMenu()"
      @keydown.space.prevent="!inlineSearch && toggleMenu()"
      @keydown.esc.prevent="closeMenu"
    >
      <label
        v-if="variant === 'outlined' && label"
        class="his-outlined-label floated"
        :class="{
          focused: isFocused || isOpen,
          error: isError,
        }"
      >
        {{ label }}
      </label>

      <span v-if="slots['prepend-inner']" class="his-prepend">
        <slot name="prepend-inner" />
      </span>

      <div class="his-box-body">
        <span
          v-if="variant === 'inset' && label"
          class="his-inset-label"
          :class="{
            focused: isFocused || isOpen,
            error: isError,
          }"
        >
          {{ label }}
        </span>
        <input
          v-if="inlineSearch"
          :id="id"
          ref="inlineInputRef"
          v-model="inlineText"
          type="text"
          class="his-raw-input his-select-inline-input"
          autocomplete="off"
          :placeholder="searchPlaceholder || placeholder || 'Ketik untuk mencari...'"
          :disabled="disabled"
          @click.stop="handleInlineFocus"
          @focus="handleInlineFocus"
          @blur="isFocused = false"
          @input="handleInlineInput"
          @keydown="handleInlineKeydown"
        />
        <div v-else class="his-select-value">
          <span v-if="displayLabel">{{ displayLabel }}</span>
          <span v-else-if="placeholder && (variant !== 'underline' || !label || isOpen)" class="his-select-placeholder">
            {{ placeholder }}
          </span>
          <span v-else-if="variant === 'outlined' || variant === 'inset'" class="his-select-placeholder">
            Pilih opsi...
          </span>
          <span v-else class="his-select-placeholder">&nbsp;</span>
        </div>
      </div>

      <div class="his-actions">
        <button
          v-if="clearable && (hasValue || (inlineSearch && inlineText)) && !disabled"
          type="button"
          class="his-icon-btn"
          tabindex="-1"
          title="Bersihkan pilihan"
          @click="handleClear"
        >
          <X :size="14" :stroke-width="2.5" />
        </button>
        <ChevronsUpDown :size="15" class="his-chevron" :class="{ 'his-chevron--open': isOpen }" />
      </div>

      <span v-if="variant === 'underline' || variant === 'line'" class="his-underline" />
    </div>

    <div v-if="guideText && (isFocused || isOpen || isError)" class="his-helper" :class="isError ? 'his-helper--error' : 'his-helper--guide'">
      {{ guideText }}
    </div>
    <div v-if="errorText && isError" class="his-helper his-helper--error">
      {{ errorText }}
    </div>

    <Teleport to="body">
      <div v-if="isOpen" ref="menuRef" class="his-select-menu" :style="menuStyle" @keydown.esc="closeMenu">
        <div v-if="showSearch" class="his-select-search">
          <Search :size="14" style="color:var(--his-label-rest);flex:0 0 auto" />
          <input ref="searchInputRef" v-model="searchQuery" type="text" :placeholder="searchPlaceholder" />
        </div>
        <div class="his-select-list">
          <button
            v-for="(opt, idx) in filteredOptions"
            :key="String(opt.value)"
            type="button"
            class="his-select-option"
            :class="{
              selected: String(opt.value) === String(modelValue ?? ''),
              'is-highlighted': idx === activeOptionIndex,
            }"
            :disabled="opt.disabled"
            @mousedown.prevent="chooseOption(opt)"
          >
            <div>
              <span class="his-opt-title">{{ opt.label }}</span>
              <span v-if="opt.subtitle" class="his-opt-sub">{{ opt.subtitle }}</span>
            </div>
            <Check v-if="String(opt.value) === String(modelValue ?? '')" :size="15" style="color:#475569;flex:0 0 auto" />
          </button>
          <div v-if="loading && filteredOptions.length === 0" class="his-select-empty">
            Mencari data...
          </div>
          <div v-else-if="filteredOptions.length === 0" class="his-select-empty">
            Tidak ada pilihan yang cocok.
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
