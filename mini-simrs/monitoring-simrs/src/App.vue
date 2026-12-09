<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { RouterView, useRoute, useRouter } from 'vue-router';
import { ArrowLeftRight, Check, LogOut, ShieldCheck } from 'lucide-vue-next';
import { AppHeader, SidebarNav, type HeaderNotification } from './components/ui';
import { authState, logout, switchRole } from './lib/api';
import { findFirstAllowedMenuPath, syncDynamicRoutes } from './router';

declare const __APP_VERSION__: string;
const appVersion = typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '0.1.0';

const route = useRoute();
const router = useRouter();
const switchingRole = ref(false);
const roleMenuOpen = ref(false);
const mobileMenuOpen = ref(false);
const roleMenuRef = ref<HTMLElement | null>(null);
const readNotifIds = ref<string[]>([]);

watch(
  () => route.path,
  () => {
    mobileMenuOpen.value = false;
  },
);

const pageTitle = computed(() => (route.meta.title as string | undefined) || 'Operational watch');
const activeMenuMeta = computed(() => {
  for (const m of authState.menus) {
    if (m.to === route.path) return { category: '', icon: m.icon || null };
    if (m.children?.length) {
      for (const c of m.children) {
        if (c.to === route.path) return { category: m.label, icon: c.icon || null };
        const leaf = c.children?.find((l) => l.to === route.path);
        if (leaf) return { category: `${m.label} / ${c.label}`, icon: leaf.icon || null };
      }
    }
  }
  return { category: '', icon: null };
});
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
      message: 'Akses control plane & menu disesuaikan dengan peran aktif saat ini.',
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

async function handleSelectRole(roleId: number) {
  if (!roleId || roleId === authState.user?.active_role_id || switchingRole.value) return;
  switchingRole.value = true;
  try {
    await switchRole(roleId);
    syncDynamicRoutes(authState.menus);
    roleMenuOpen.value = false;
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

function handleDocumentClick(event: MouseEvent) {
  if (!roleMenuOpen.value) return;
  if (roleMenuRef.value && !roleMenuRef.value.contains(event.target as Node)) {
    roleMenuOpen.value = false;
  }
}

onMounted(() => document.addEventListener('mousedown', handleDocumentClick));
onUnmounted(() => document.removeEventListener('mousedown', handleDocumentClick));
</script>

<template>
  <RouterView v-if="$route.path === '/login'" />
  <div v-else class="monitor-shell" :class="{ 'mobile-drawer-open': mobileMenuOpen }">
    <div v-if="mobileMenuOpen" class="mobile-drawer-backdrop" @click="mobileMenuOpen = false" />
    <aside>
      <div v-if="authState.user" class="aside-account">
        <div class="aside-account-info">
          <span class="avatar-badge">{{ initials }}</span>
          <div class="aside-account-text">
            <strong>{{ authState.user.name }}</strong>
            <small>{{ authState.user.role_label }}</small>
          </div>
        </div>
        <button type="button" class="aside-logout-btn" title="Keluar dari Sesi" @click="handleLogout">
          <LogOut :size="15" />
        </button>
      </div>

      <SidebarNav
        :menus="authState.menus"
        nav-class="side-nav"
        link-class="side-link"
        child-link-class="side-link--child"
        aria-label="Menu Monitoring"
      />

      <div class="brand-row">
        <div class="mark"><ShieldCheck :size="17" /></div>
        <div class="brand-text">
          <strong>Monitoring</strong>
          <small>CONTROL PLANE · v{{ appVersion }}</small>
        </div>
        <div
          v-if="authState.user?.assigned_roles && authState.user.assigned_roles.length > 1"
          ref="roleMenuRef"
          class="role-menu"
        >
          <button
            type="button"
            class="sidebar-toggle-btn"
            :aria-expanded="roleMenuOpen"
            :disabled="switchingRole"
            title="Ganti Peran Aktif"
            @click="roleMenuOpen = !roleMenuOpen"
          >
            <ArrowLeftRight :size="15" />
          </button>

          <div v-if="roleMenuOpen" class="role-popover role-popover--up" @keydown.esc="roleMenuOpen = false">
            <p class="account-section-title">Ganti Peran Aktif</p>
            <button
              v-for="r in authState.user.assigned_roles"
              :key="r.id"
              type="button"
              class="account-role-item"
              :class="{ active: r.id === authState.user.active_role_id }"
              :disabled="switchingRole"
              @click="handleSelectRole(r.id)"
            >
              <span>{{ r.name }}</span>
              <Check v-if="r.id === authState.user.active_role_id" :size="14" />
            </button>
          </div>
        </div>
      </div>
    </aside>

    <main>
      <AppHeader
        :category="activeMenuMeta.category"
        :icon="activeMenuMeta.icon"
        :title="pageTitle"
        :notifications="headerNotifications"
        @mark-all-read="markAllRead"
        @click-notification="handleNotificationClick"
        @toggle-mobile-menu="mobileMenuOpen = !mobileMenuOpen"
      />
      <RouterView />
    </main>
  </div>
</template>
