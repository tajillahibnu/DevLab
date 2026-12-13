<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterView, useRoute, useRouter } from 'vue-router';
import { LogOut } from 'lucide-vue-next';
import { AppHeader, SidebarNav, type HeaderNotification } from './components/ui';
import { authState, logout, switchRole } from './lib/api';
import { findFirstAllowedMenuPath, syncDynamicRoutes } from './router';

declare const __APP_VERSION__: string;
const appVersion = typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '0.1.0';
const SIDEBAR_STORAGE_KEY = 'monitoring_sekolah_sidebar_collapsed';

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
  (authState.user?.name || 'OP')
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() || '')
    .join(''),
);

const headerNotifications = computed<HeaderNotification[]>(() => {
  if (!authState.user) return [];
  const id = `role-${authState.user.role}`;
  return [
    {
      id,
      title: `Peran Aktif: ${authState.user.role_label}`,
      message: 'Akses control plane sekolah & menu disesuaikan dengan peran aktif saat ini.',
      time: 'Sesi ini',
      tone: 'info',
      read: readNotifIds.value.includes(id),
    },
  ];
});

function markAllRead() {
  readNotifIds.value = headerNotifications.value.map((n) => n.id);
}

function handleNotificationClick(item: HeaderNotification) {
  if (!readNotifIds.value.includes(item.id)) {
    readNotifIds.value.push(item.id);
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
  if (!roleId || roleId === authState.user?.active_role_id || switchingRole.value) return;
  switchingRole.value = true;
  try {
    await switchRole(roleId);
    syncDynamicRoutes(authState.menus);
    const currentAllowed = authState.menus.some(
      (m) => m.to === route.path || m.children?.some((c) => c.to === route.path),
    );
    if (!currentAllowed) {
      const target = findFirstAllowedMenuPath(authState.menus) || '/overview';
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
      app-name="Monitoring Sekolah"
      :app-version="appVersion"
      :menus="authState.menus"
      :role-label="authState.user?.role_label || ''"
      :active-role-id="authState.user?.active_role_id ?? null"
      :assigned-roles="authState.user?.assigned_roles || []"
      :switching-role="switchingRole"
      :sidebar-collapsed="sidebarCollapsed"
      :notifications="headerNotifications"
      @mark-all-read="markAllRead"
      @click-notification="handleNotificationClick"
      @toggle-sidebar="handleToggleSidebar"
      @select-role="handleSelectRole"
    />

    <aside>
      <div v-if="authState.user" class="aside-account">
        <div class="aside-account-info">
          <span class="avatar-circle avatar-circle--sm" data-tone="lavender">{{ initials }}</span>
          <div class="aside-account-text">
            <strong>{{ authState.user.name }}</strong>
            <small>{{ authState.user.role_label }}</small>
          </div>
        </div>
      </div>

      <SidebarNav :menus="authState.menus" :collapsed="sidebarCollapsed" aria-label="Menu Monitoring Sekolah" />

      <div class="brand">
        <button type="button" class="aside-logout-row" title="Keluar dari Sesi" @click="handleLogout">
          <span class="nav-icon-bare"><LogOut :size="15" /></span>
          <span class="brand-text">Keluar dari Sesi</span>
        </button>
      </div>
    </aside>

    <main>
      <RouterView />
    </main>
  </div>
</template>
