<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { Bell, CheckCheck, CircleHelp, Lock, PanelLeft, Search, SlidersHorizontal, X } from 'lucide-vue-next';
import type { AssignedRole, DynamicMenuItem } from '@/lib/api';
import { activeHeaderCreateActions } from '@/lib/headerActions';
import { activeHeaderSearch, clearHeaderAdvancedValues } from '@/lib/headerSearch';
import { activeHeaderWidgets, closeWidgetDrawer, widgetDrawerOpen } from '@/lib/headerWidgets';
import { flattenNavigableMenus } from '@/lib/menuIcons';
import AboutAppModal from './AboutAppModal.vue';
import HeaderCreateMenu from './HeaderCreateMenu.vue';
import RightWidgetDrawer from './RightWidgetDrawer.vue';
import RoleSwitcher from './RoleSwitcher.vue';

export interface HeaderNotification {
  id: string;
  title: string;
  message: string;
  time?: string;
  tone?: 'info' | 'warning' | 'danger' | 'success';
  read?: boolean;
}

const props = withDefaults(
  defineProps<{
    appName?: string;
    appVersion?: string;
    menus?: DynamicMenuItem[];
    roleLabel?: string;
    licenseSummary?: string;
    activeRoleId?: number | null;
    assignedRoles?: AssignedRole[];
    switchingRole?: boolean;
    sidebarCollapsed?: boolean;
    printLocked?: boolean;
    printLockReason?: string;
    notifications?: HeaderNotification[];
  }>(),
  {
    appName: 'Sekolah Client',
    appVersion: '0.1.0',
    menus: () => [],
    roleLabel: '',
    licenseSummary: 'Lisensi ES256',
    activeRoleId: null,
    assignedRoles: () => [],
    switchingRole: false,
    sidebarCollapsed: false,
    printLocked: false,
    printLockReason: '',
    notifications: () => [],
  },
);

const emit = defineEmits<{
  markAllRead: [];
  clickNotification: [item: HeaderNotification];
  toggleSidebar: [];
  selectRole: [roleId: number];
  openLicense: [];
}>();

const route = useRoute();
const mobileSearchOpen = ref(false);
const advanceOpen = ref(false);
const searchBoxRef = ref<HTMLElement | null>(null);
const searchInputRef = ref<HTMLInputElement | null>(null);
const mobileSearchBtnRef = ref<HTMLElement | null>(null);
const notifOpen = ref(false);
const notifMenuRef = ref<HTMLElement | null>(null);
const aboutOpen = ref(false);

const createActions = computed(() => activeHeaderCreateActions.value);
const widgets = computed(() => activeHeaderWidgets.value);
const activePageTitle = computed(
  () =>
    flattenNavigableMenus(props.menus).find((item) => item.to === route.path)?.label ||
    (route.meta.title as string | undefined) ||
    props.appName,
);
const hasTableSearch = computed(
  () => activeHeaderSearch.value !== null && activeHeaderSearch.value.enabled.value,
);
const tableSearchPlaceholder = computed(
  () => activeHeaderSearch.value?.placeholder.value || 'Cari data pada tabel...',
);
const tableSearchQuery = computed({
  get: () => activeHeaderSearch.value?.query.value ?? '',
  set: (val: string) => {
    if (activeHeaderSearch.value) {
      activeHeaderSearch.value.query.value = val;
    }
  },
});
const advancedFields = computed(() => activeHeaderSearch.value?.advancedFields.value ?? []);
const hasAdvancedSearch = computed(() => advancedFields.value.length > 0);
const advancedValues = computed(() => activeHeaderSearch.value?.advancedValues ?? {});
const activeAdvanceCount = computed(() =>
  advancedFields.value.reduce((count, field) => {
    const val = advancedValues.value[field.key];
    return String(val ?? '').trim() ? count + 1 : count;
  }, 0),
);
const advanceMatchCount = computed(() => activeHeaderSearch.value?.advancedMatchCount.value ?? null);

const unreadCount = computed(() => props.notifications.filter((n) => !n.read).length);

watch(
  () => route.path,
  () => {
    closeAllPopovers();
  },
);

function closeAllPopovers(except?: 'search' | 'notif' | 'widgets') {
  if (except !== 'search') {
    mobileSearchOpen.value = false;
    advanceOpen.value = false;
  }
  if (except !== 'notif') notifOpen.value = false;
  if (except !== 'widgets') closeWidgetDrawer();
}

function toggleMobileSearch() {
  if (!hasTableSearch.value) return;
  mobileSearchOpen.value = !mobileSearchOpen.value;
  if (mobileSearchOpen.value) {
    closeAllPopovers('search');
    nextTick(() => searchInputRef.value?.focus());
  } else {
    advanceOpen.value = false;
  }
}

function toggleAdvancePopover() {
  if (!hasAdvancedSearch.value) return;
  advanceOpen.value = !advanceOpen.value;
  if (advanceOpen.value) {
    closeAllPopovers('search');
  }
}

function resetAdvanceFilters() {
  clearHeaderAdvancedValues(activeHeaderSearch.value?.advancedValues);
}

function clearTableSearch() {
  tableSearchQuery.value = '';
  searchInputRef.value?.focus();
}

function toggleNotifMenu() {
  notifOpen.value = !notifOpen.value;
  if (notifOpen.value) closeAllPopovers('notif');
}

function openAboutModal() {
  closeAllPopovers();
  aboutOpen.value = true;
}

function handleNotifClick(item: HeaderNotification) {
  emit('clickNotification', item);
  notifOpen.value = false;
}

function handleDocumentClick(event: MouseEvent) {
  const target = event.target as Node;
  if (notifOpen.value && notifMenuRef.value && !notifMenuRef.value.contains(target)) {
    notifOpen.value = false;
  }
  if (
    (mobileSearchOpen.value || advanceOpen.value) &&
    searchBoxRef.value &&
    !searchBoxRef.value.contains(target) &&
    !(mobileSearchBtnRef.value && mobileSearchBtnRef.value.contains(target))
  ) {
    mobileSearchOpen.value = false;
    advanceOpen.value = false;
  }
}

function handleGlobalKeydown(event: KeyboardEvent) {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && hasTableSearch.value) {
    event.preventDefault();
    mobileSearchOpen.value = true;
    closeAllPopovers('search');
    nextTick(() => searchInputRef.value?.focus());
  }
}

onMounted(() => {
  document.addEventListener('mousedown', handleDocumentClick);
  document.addEventListener('keydown', handleGlobalKeydown);
});
onUnmounted(() => {
  document.removeEventListener('mousedown', handleDocumentClick);
  document.removeEventListener('keydown', handleGlobalKeydown);
});
</script>

<template>
  <header class="app-topbar">
    <div class="app-topbar-left">
      <button
        type="button"
        class="topbar-icon-btn"
        :aria-pressed="sidebarCollapsed"
        aria-label="Perkecil atau perluas sidebar"
        :title="sidebarCollapsed ? 'Tampilkan sidebar penuh' : 'Perkecil sidebar'"
        @click="emit('toggleSidebar')"
      >
        <PanelLeft :size="17" />
      </button>

      <RoleSwitcher
        :active-role-id="activeRoleId"
        :assigned-roles="assignedRoles"
        :switching="switchingRole"
        @select="emit('selectRole', $event)"
      />

      <span class="topbar-divider" aria-hidden="true" />

      <router-link to="/rawat-jalan" class="app-topbar-brand" :title="appName" :aria-label="appName">
        <span class="app-topbar-title">{{ appName }}</span>
      </router-link>

      <button
        v-if="hasTableSearch"
        ref="mobileSearchBtnRef"
        type="button"
        class="topbar-icon-btn mobile-search-btn"
        :class="{ 'is-active': mobileSearchOpen || Boolean(tableSearchQuery) || activeAdvanceCount > 0 }"
        :aria-expanded="mobileSearchOpen"
        aria-label="Cari data tabel"
        title="Cari data tabel"
        @click="toggleMobileSearch"
      >
        <Search :size="16" />
      </button>
    </div>

    <div class="app-topbar-center">
      <template v-if="hasTableSearch">
        <div
          ref="searchBoxRef"
          class="app-topbar-search"
          :class="{ 'is-mobile-open': mobileSearchOpen }"
          @keydown.esc="advanceOpen ? (advanceOpen = false) : undefined"
        >
          <div class="app-search-input-wrap" :class="{ 'is-open': mobileSearchOpen || advanceOpen, 'has-adv': hasAdvancedSearch }">
            <Search :size="14" class="app-search-icon" />
            <input
              ref="searchInputRef"
              v-model="tableSearchQuery"
              type="text"
              :placeholder="tableSearchPlaceholder"
              :aria-label="tableSearchPlaceholder"
              @keydown.esc="tableSearchQuery ? clearTableSearch() : (advanceOpen ? (advanceOpen = false) : (mobileSearchOpen = false))"
            />
            <button
              v-if="tableSearchQuery"
              type="button"
              class="app-search-clear"
              aria-label="Hapus pencarian"
              @click="clearTableSearch"
            >
              <X :size="13" />
            </button>
            <kbd v-else class="app-search-kbd">Ctrl K</kbd>
            <button
              v-if="hasAdvancedSearch"
              type="button"
              class="app-search-adv-btn"
              :class="{ 'is-open': advanceOpen, 'is-active': activeAdvanceCount > 0 }"
              :aria-expanded="advanceOpen"
              aria-label="Pencarian lanjutan (Mode Advance)"
              :title="activeAdvanceCount > 0 ? `Mode Advance (${activeAdvanceCount} filter aktif)` : 'Pencarian lanjutan (Mode Advance)'"
              @click="toggleAdvancePopover"
            >
              <SlidersHorizontal :size="15" />
              <span v-if="activeAdvanceCount > 0" class="app-search-adv-count">{{ activeAdvanceCount }}</span>
            </button>
          </div>

          <div
            v-if="hasAdvancedSearch && advanceOpen"
            class="app-search-adv-popover"
            role="dialog"
            aria-label="Pencarian Lanjutan"
          >
            <div class="app-search-adv-head">
              <div>
                <strong>{{ activeHeaderSearch?.advancedTitle }}</strong>
                <p>{{ activeHeaderSearch?.advancedSubtitle }}</p>
              </div>
              <button
                type="button"
                class="app-search-adv-close"
                aria-label="Tutup mode advance"
                @click="advanceOpen = false"
              >
                <X :size="14" />
              </button>
            </div>

            <div class="app-search-adv-grid">
              <div v-for="field in advancedFields" :key="field.key" class="app-search-adv-field">
                <label class="app-search-adv-field-label" :for="`hdr-adv-${field.key}`">
                  {{ field.label }}
                </label>

                <div v-if="field.type === 'select' && field.options" class="app-search-adv-chips">
                  <button
                    v-for="opt in field.options"
                    :key="opt.value"
                    type="button"
                    class="app-search-adv-chip"
                    :class="{ 'is-active': (advancedValues[field.key] ?? '') === opt.value }"
                    @click="advancedValues[field.key] = opt.value"
                  >
                    {{ opt.label }}
                  </button>
                </div>

                <div v-else class="app-search-adv-input-box">
                  <input
                    :id="`hdr-adv-${field.key}`"
                    v-model="advancedValues[field.key]"
                    type="text"
                    class="app-search-adv-input"
                    autocomplete="off"
                    :placeholder="field.placeholder || `Ketik ${field.label.toLowerCase()}...`"
                  />
                  <button
                    v-if="advancedValues[field.key]"
                    type="button"
                    class="app-search-adv-field-clear"
                    tabindex="-1"
                    aria-label="Hapus field"
                    @click="advancedValues[field.key] = ''"
                  >
                    <X :size="11" />
                  </button>
                </div>
              </div>
            </div>

            <div class="app-search-adv-foot">
              <span class="app-search-adv-status">
                <template v-if="advanceMatchCount !== null">
                  <strong>{{ advanceMatchCount }}</strong> data cocok
                </template>
                <template v-else>
                  Filter otomatis diterapkan ke tabel
                </template>
              </span>
              <div class="app-search-adv-actions">
                <button
                  v-if="activeAdvanceCount > 0"
                  type="button"
                  class="app-search-adv-reset"
                  @click="resetAdvanceFilters"
                >
                  Reset Filter
                </button>
                <button
                  type="button"
                  class="app-search-adv-done"
                  @click="advanceOpen = false"
                >
                  Terapkan
                </button>
              </div>
            </div>
          </div>
        </div>

        <HeaderCreateMenu :actions="createActions" @open="closeAllPopovers()" />
      </template>
    </div>

    <div class="app-topbar-right">
      <slot name="extra" />

      <template v-if="!hasTableSearch && createActions.length > 0">
        <HeaderCreateMenu :actions="createActions" @open="closeAllPopovers()" />
        <span class="topbar-divider" aria-hidden="true" />
      </template>

      <span v-if="roleLabel" class="topbar-role-chip" :title="`Peran aktif: ${roleLabel}`">
        <span class="topbar-role-dot" aria-hidden="true" />
        <span class="topbar-role-text">{{ roleLabel }}</span>
      </span>

      <button
        v-if="printLocked"
        type="button"
        class="notion-icon-btn"
        style="color:#be123c;background:#fff1f2;border-color:#fecdd3"
        :aria-label="`Print Lock Aktif: ${printLockReason}`"
        :title="`Print Lock Aktif: ${printLockReason}`"
        @click="emit('openLicense')"
      >
        <Lock :size="16" />
      </button>

      <div ref="notifMenuRef" class="notif-menu">
        <button
          type="button"
          class="notion-icon-btn"
          :aria-expanded="notifOpen"
          aria-label="Notifikasi"
          title="Notifikasi"
          @click="toggleNotifMenu"
        >
          <Bell :size="16" />
          <span v-if="unreadCount > 0" class="notif-badge">{{ unreadCount > 9 ? '9+' : unreadCount }}</span>
        </button>

        <div v-if="notifOpen" class="notif-popover" @keydown.esc="notifOpen = false">
          <div class="notif-popover-head">
            <div class="notif-head-title">
              <strong>Notifikasi</strong>
              <span v-if="unreadCount > 0" class="notif-count-pill">{{ unreadCount }} baru</span>
            </div>
            <button
              v-if="unreadCount > 0"
              type="button"
              class="notif-mark-btn"
              @click="emit('markAllRead')"
            >
              <CheckCheck :size="13" /> Tandai dibaca
            </button>
          </div>

          <div v-if="notifications.length === 0" class="notif-empty">
            Belum ada notifikasi baru.
          </div>

          <div v-else class="notif-list">
            <button
              v-for="item in notifications"
              :key="item.id"
              type="button"
              class="notif-item"
              :class="{ 'is-unread': !item.read }"
              @click="handleNotifClick(item)"
            >
              <span class="notif-dot" :data-tone="item.tone || 'info'" />
              <div class="notif-item-body">
                <div class="notif-item-top">
                  <strong>{{ item.title }}</strong>
                  <small v-if="item.time">{{ item.time }}</small>
                </div>
                <p>{{ item.message }}</p>
              </div>
            </button>
          </div>
        </div>
      </div>

      <button
        type="button"
        class="notion-icon-btn"
        :class="{ 'is-active': aboutOpen }"
        aria-label="Tentang Aplikasi"
        title="Tentang Aplikasi"
        @click="openAboutModal"
      >
        <CircleHelp :size="16" />
      </button>
    </div>

    <RightWidgetDrawer
      :open="widgetDrawerOpen"
      :page-title="activePageTitle"
      :widgets="widgets"
      @close="closeWidgetDrawer"
    />

    <AboutAppModal
      :open="aboutOpen"
      :app-name="appName"
      :app-version="appVersion"
      :role-label="roleLabel"
      :license-summary="licenseSummary"
      @close="aboutOpen = false"
    />
  </header>
</template>
