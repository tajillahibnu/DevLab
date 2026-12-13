<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterView, useRoute, useRouter } from 'vue-router';
import { LogOut } from 'lucide-vue-next';
import PrintSlipModal from './components/PrintSlipModal.vue';
import { AppHeader, PageHeader, SidebarNav, type HeaderNotification } from './components/ui';
import { clientState, logout, switchRole } from './lib/api';
import { findFirstAllowedMenuPath, syncDynamicRoutes } from './router';

declare const __APP_VERSION__: string;
const appVersion = typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '0.1.0';
const SIDEBAR_STORAGE_KEY = 'sekolah_client_sidebar_collapsed';

const route = useRoute();
const router = useRouter();
const switchingRole = ref(false);
const mobileMenuOpen = ref(false);
const sidebarCollapsed = ref(
  typeof window !== 'undefined' && window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1',
);
const readNotifIds = ref<string[]>([]);

watch(
  () => route.path,
  () => {
    mobileMenuOpen.value = false;
  },
);

const initials = computed(() =>
  (clientState.user?.name || 'SC')
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() || '')
    .join(''),
);

const licenseSummary = computed(() => {
  const elig = clientState.printEligibility;
  if (!elig) return 'Lisensi ES256';
  if (!elig.allowed) return 'Cetak Terkunci';
  return elig.plan_type === 'balance'
    ? `Aktif · Kuota ${elig.local_balance}`
    : 'Aktif · Kontrak';
});

const headerNotifications = computed<HeaderNotification[]>(() => {
  const list: HeaderNotification[] = [];
  if (clientState.printEligibility && !clientState.printEligibility.allowed) {
    list.push({
      id: 'print-lock',
      title: 'Print Gate Terkunci',
      message: clientState.printEligibility.reason || 'Aktivasi lisensi dibutuhkan untuk mencetak dokumen sekolah.',
      time: 'Aktif',
      tone: 'danger',
      read: readNotifIds.value.includes('print-lock'),
    });
  } else if (clientState.printEligibility?.plan_type === 'balance' && clientState.printEligibility.local_balance <= 10) {
    list.push({
      id: 'low-balance',
      title: 'Kuota Dokumen Menipis',
      message: `Tersisa ${clientState.printEligibility.local_balance} kuota finalisasi rapor aktif.`,
      time: 'Sekarang',
      tone: 'warning',
      read: readNotifIds.value.includes('low-balance'),
    });
  }
  if (clientState.user) {
    list.push({
      id: `role-${clientState.user.role}`,
      title: `Peran Aktif: ${clientState.user.role_label}`,
      message: 'Hak akses menu dan modul sekolah disesuaikan dengan peran aktif saat ini.',
      time: 'Sesi ini',
      tone: 'info',
      read: readNotifIds.value.includes(`role-${clientState.user.role}`),
    });
  }
  return list;
});

function markAllRead() {
  readNotifIds.value = headerNotifications.value.map((n) => n.id);
}

function handleNotificationClick(item: HeaderNotification) {
  if (!readNotifIds.value.includes(item.id)) {
    readNotifIds.value.push(item.id);
  }
  if (item.id === 'print-lock' || item.id === 'low-balance') {
    router.push('/lisensi');
  }
}

function handleToggleSidebar() {
  if (typeof window !== 'undefined' && window.innerWidth <= 960) {
    mobileMenuOpen.value = !mobileMenuOpen.value;
    return;
  }
  sidebarCollapsed.value = !sidebarCollapsed.value;
  if (typeof window !== 'undefined') {
    window.localStorage.setItem(SIDEBAR_STORAGE_KEY, sidebarCollapsed.value ? '1' : '0');
  }
}

async function handleSelectRole(roleId: number) {
  if (!roleId || roleId === clientState.user?.active_role_id || switchingRole.value) return;
  switchingRole.value = true;
  try {
    await switchRole(roleId);
    syncDynamicRoutes(clientState.menus);
    const currentAllowed = clientState.menus.some(
      (m) => m.to === route.path || m.children?.some((c) => c.to === route.path),
    );
    if (!currentAllowed) {
      const target = findFirstAllowedMenuPath(clientState.menus) || '/akademik';
      await router.push(target);
    }
  } finally {
    switchingRole.value = false;
  }
}

async function handleLogout() {
  await logout();
  await router.push('/login');
}
</script>

<template>
  <RouterView v-if="$route.path === '/login'" />
  <div
    v-else
    class="shell"
    :class="{
      'is-collapsed': sidebarCollapsed,
      'mobile-drawer-open': mobileMenuOpen,
    }"
  >
    <div v-if="mobileMenuOpen" class="mobile-drawer-backdrop" @click="mobileMenuOpen = false" />

    <AppHeader
      app-name="Sekolah Client"
      :app-version="appVersion"
      :menus="clientState.menus"
      :role-label="clientState.user?.role_label || ''"
      :license-summary="licenseSummary"
      :active-role-id="clientState.user?.active_role_id ?? null"
      :assigned-roles="clientState.user?.assigned_roles || []"
      :switching-role="switchingRole"
      :sidebar-collapsed="sidebarCollapsed"
      :print-locked="Boolean(clientState.printEligibility && !clientState.printEligibility.allowed)"
      :print-lock-reason="clientState.printEligibility?.reason || ''"
      :notifications="headerNotifications"
      @mark-all-read="markAllRead"
      @click-notification="handleNotificationClick"
      @toggle-sidebar="handleToggleSidebar"
      @select-role="handleSelectRole"
      @open-license="router.push('/lisensi')"
    />

    <aside>
      <div v-if="clientState.user" class="aside-account">
        <div class="aside-account-info">
          <span class="avatar-circle avatar-circle--sm" data-tone="lavender">{{ initials }}</span>
          <div class="aside-account-text">
            <strong>{{ clientState.user.name }}</strong>
            <small>{{ clientState.user.role_label }}</small>
          </div>
        </div>
      </div>

      <SidebarNav :menus="clientState.menus" :collapsed="sidebarCollapsed" aria-label="Menu Sekolah Client" />

      <div class="brand">
        <button type="button" class="aside-logout-row" title="Keluar dari Sesi" @click="handleLogout">
          <span class="nav-icon-bare"><LogOut :size="15" /></span>
          <span class="brand-text">Keluar dari Sesi</span>
        </button>
      </div>
    </aside>

    <main>
      <PageHeader />

      <RouterView />

      <PrintSlipModal
        v-if="clientState.printModalDoc"
        :document-type="clientState.printModalDoc.type"
        :facility="clientState.printModalDoc.facility"
        :doc="clientState.printModalDoc.payload"
        @close="clientState.printModalDoc = null"
      />
    </main>
  </div>
</template>
