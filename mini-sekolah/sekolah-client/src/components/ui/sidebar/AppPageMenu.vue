<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch, type Component } from 'vue';
import { ArrowLeft, Search, X } from 'lucide-vue-next';

export interface AppPageMenuItem {
  value: string;
  label: string;
  icon?: Component;
  count?: number | null;
  category?: string;
  disabled?: boolean;
}

const props = withDefaults(
  defineProps<{
    modelValue: string;
    open?: boolean;
    items: AppPageMenuItem[];
    title?: string;
    subtitle?: string;
    avatarText?: string;
    categoryLabel?: string;
    searchPlaceholder?: string;
    searchable?: boolean;
    backLabel?: string;
    ariaLabel?: string;
  }>(),
  {
    open: false,
    title: 'Menu Halaman',
    subtitle: '',
    avatarText: '',
    categoryLabel: 'Navigasi Halaman',
    searchPlaceholder: 'Cari menu halaman...',
    searchable: true,
    backLabel: '',
    ariaLabel: 'Menu Halaman',
  },
);

const emit = defineEmits<{
  'update:modelValue': [value: string];
  'update:open': [value: boolean];
  select: [item: AppPageMenuItem];
  back: [];
}>();

const searchQuery = ref('');

const resolvedInitials = computed(() => {
  if (props.avatarText.trim()) return props.avatarText.trim().slice(0, 4);
  const words = props.title.trim().split(/\s+/).filter(Boolean);
  if (words.length >= 2) return `${words[0][0]}${words[1][0]}`.toUpperCase();
  return (words[0] || 'MN').slice(0, 2).toUpperCase();
});

const filteredItems = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return props.items;
  return props.items.filter(
    (item) =>
      item.label.toLowerCase().includes(q) ||
      (item.category ? item.category.toLowerCase().includes(q) : false),
  );
});

const groupedItems = computed(() => {
  const groups: Array<{ label: string; items: AppPageMenuItem[] }> = [];
  const indexByLabel = new Map<string, number>();

  for (const item of filteredItems.value) {
    const label = item.category || props.categoryLabel;
    const existingIdx = indexByLabel.get(label);
    if (existingIdx !== undefined) {
      groups[existingIdx].items.push(item);
    } else {
      indexByLabel.set(label, groups.length);
      groups.push({ label, items: [item] });
    }
  }
  return groups;
});

function closeDrawer() {
  emit('update:open', false);
}

function selectItem(item: AppPageMenuItem) {
  if (item.disabled) return;
  emit('update:modelValue', item.value);
  emit('select', item);
  closeDrawer();
}

function handleBack() {
  closeDrawer();
  emit('back');
}

function clearSearch() {
  searchQuery.value = '';
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && props.open) {
    closeDrawer();
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) searchQuery.value = '';
  },
);

onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
  <!-- DESKTOP STICKY PAGE SIDEBAR -->
  <div class="app-page-menu-card" role="navigation" :aria-label="ariaLabel">
    <div v-if="searchable" class="sidebar-menu-search">
      <Search :size="13" class="sidebar-menu-search-icon" />
      <input
        v-model="searchQuery"
        type="text"
        class="sidebar-menu-search-input"
        :placeholder="searchPlaceholder"
        :aria-label="searchPlaceholder"
        @keydown.esc="clearSearch"
      />
      <button
        v-if="searchQuery"
        type="button"
        class="sidebar-menu-search-clear"
        aria-label="Hapus pencarian menu"
        @click="clearSearch"
      >
        <X :size="12" />
      </button>
    </div>

    <nav class="app-page-menu-nav" :aria-label="ariaLabel">
      <p v-if="searchQuery.trim() && filteredItems.length === 0" class="sidebar-menu-empty">
        Menu tidak ditemukan.
      </p>

      <div v-for="group in groupedItems" :key="group.label" class="nav-category">
        <p class="nav-category-label">{{ group.label }}</p>
        <button
          v-for="item in group.items"
          :key="item.value"
          type="button"
          class="nav-link app-page-menu-btn"
          :class="{ 'is-active': modelValue === item.value }"
          :disabled="item.disabled"
          @click="selectItem(item)"
        >
          <span class="app-page-menu-item-left">
            <span v-if="item.icon" class="nav-icon-bare">
              <component :is="item.icon" :size="16" />
            </span>
            <span>{{ item.label }}</span>
          </span>
          <span v-if="item.count !== undefined && item.count !== null" class="app-page-menu-count mono">
            {{ item.count }}
          </span>
        </button>
      </div>
    </nav>
  </div>

  <!-- MOBILE / COMPACT RIGHT SIDEBAR DRAWER (IDENTICAL DESIGN TO GLOBAL SIDEBAR, ANCHORED RIGHT) -->
  <Teleport to="body">
    <Transition name="app-page-menu-fade">
      <div
        v-if="open"
        class="app-page-menu-backdrop"
        @click.self="closeDrawer"
      >
        <div
          class="app-page-menu-drawer"
          role="dialog"
          aria-modal="true"
          :aria-label="title"
        >
          <div class="aside-account">
            <div class="aside-account-info">
              <span class="avatar-circle avatar-circle--sm" data-tone="blue">{{ resolvedInitials }}</span>
              <div class="aside-account-text">
                <strong>{{ title }}</strong>
                <small v-if="subtitle">{{ subtitle }}</small>
              </div>
            </div>
            <button
              type="button"
              class="app-page-menu-close"
              title="Tutup menu"
              aria-label="Tutup menu"
              @click="closeDrawer"
            >
              <X :size="15" />
            </button>
          </div>

          <div v-if="searchable" class="sidebar-menu-search">
            <Search :size="13" class="sidebar-menu-search-icon" />
            <input
              v-model="searchQuery"
              type="text"
              class="sidebar-menu-search-input"
              :placeholder="searchPlaceholder"
              :aria-label="searchPlaceholder"
              @keydown.esc="clearSearch"
            />
            <button
              v-if="searchQuery"
              type="button"
              class="sidebar-menu-search-clear"
              aria-label="Hapus pencarian menu"
              @click="clearSearch"
            >
              <X :size="12" />
            </button>
          </div>

          <nav class="app-page-menu-nav" :aria-label="ariaLabel">
            <p v-if="searchQuery.trim() && filteredItems.length === 0" class="sidebar-menu-empty">
              Menu tidak ditemukan.
            </p>

            <div v-for="group in groupedItems" :key="`drw-${group.label}`" class="nav-category">
              <p class="nav-category-label">{{ group.label }}</p>
              <button
                v-for="item in group.items"
                :key="`drw-${item.value}`"
                type="button"
                class="nav-link app-page-menu-btn"
                :class="{ 'is-active': modelValue === item.value }"
                :disabled="item.disabled"
                @click="selectItem(item)"
              >
                <span class="app-page-menu-item-left">
                  <span v-if="item.icon" class="nav-icon-bare">
                    <component :is="item.icon" :size="16" />
                  </span>
                  <span>{{ item.label }}</span>
                </span>
                <span v-if="item.count !== undefined && item.count !== null" class="app-page-menu-count mono">
                  {{ item.count }}
                </span>
              </button>
            </div>
          </nav>

          <div v-if="backLabel || $slots.footer" class="brand">
            <slot name="footer">
              <button type="button" class="aside-logout-row app-page-menu-back" @click="handleBack">
                <span class="nav-icon-bare"><ArrowLeft :size="15" /></span>
                <span>{{ backLabel }}</span>
              </button>
            </slot>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.app-page-menu-card {
  background: rgba(250, 253, 255, 0.94);
  backdrop-filter: blur(10px);
  border: 1px solid var(--border-soft);
  border-radius: 6px;
  padding: 12px 10px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  position: sticky;
  top: 78px;
}

.app-page-menu-nav {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-height: 0;
  overflow-y: auto;
}

.app-page-menu-btn {
  width: 100%;
  border: 0;
  background: transparent;
  cursor: pointer;
  justify-content: space-between;
  text-align: left;
  font-family: inherit;
}

.app-page-menu-btn.is-active {
  background: #e6f2fc;
  color: #15466b;
  font-weight: 700;
}

.app-page-menu-btn.is-active .nav-icon-bare {
  color: var(--brand-accent);
}

.app-page-menu-item-left {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.app-page-menu-count {
  padding: 1px 6px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 700;
  background: #edf3f8;
  color: var(--ink-muted);
  flex-shrink: 0;
}

.app-page-menu-btn.is-active .app-page-menu-count {
  background: rgba(21, 70, 107, 0.12);
  color: #15466b;
}

.app-page-menu-backdrop {
  position: fixed;
  inset: 0;
  z-index: 95;
  background: rgba(15, 23, 42, 0.42);
  display: flex;
  justify-content: flex-end;
}

.app-page-menu-drawer {
  width: min(286px, 84vw);
  height: 100dvh;
  background: rgba(250, 253, 255, 0.97);
  backdrop-filter: blur(10px);
  border-left: 1px solid var(--border-soft);
  border-radius: 16px 0 0 16px;
  padding: 18px 14px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  box-shadow: -12px 0 32px rgba(15, 23, 42, 0.16);
}

.app-page-menu-drawer .aside-account {
  padding-bottom: 12px;
}

.app-page-menu-close {
  width: 30px;
  height: 30px;
  border: 1px solid var(--border-soft);
  border-radius: 8px;
  background: var(--bg-surface);
  color: var(--ink-secondary);
  display: grid;
  place-items: center;
  cursor: pointer;
  flex-shrink: 0;
}

.app-page-menu-close:hover {
  background: var(--bg-subtle);
  color: var(--ink-primary);
}

.app-page-menu-back {
  color: var(--ink-secondary);
}

.app-page-menu-back:hover {
  background: var(--bg-subtle);
  color: var(--ink-primary);
}

.app-page-menu-fade-enter-active,
.app-page-menu-fade-leave-active {
  transition: opacity 0.2s ease;
}

.app-page-menu-fade-enter-active .app-page-menu-drawer,
.app-page-menu-fade-leave-active .app-page-menu-drawer {
  transition: transform 0.22s cubic-bezier(0.4, 0, 0.2, 1);
}

.app-page-menu-fade-enter-from,
.app-page-menu-fade-leave-to {
  opacity: 0;
}

.app-page-menu-fade-enter-from .app-page-menu-drawer,
.app-page-menu-fade-leave-to .app-page-menu-drawer {
  transform: translateX(100%);
}

@media (max-width: 1100px) {
  .app-page-menu-card {
    display: none;
  }
}
</style>
