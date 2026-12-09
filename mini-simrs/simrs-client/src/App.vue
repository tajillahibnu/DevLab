<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { RouterView, useRoute, useRouter } from 'vue-router';
import { ArrowLeftRight, BriefcaseMedical, Check, LogOut, PrinterCheck, ShieldAlert } from 'lucide-vue-next';
import PrintSlipModal from './components/PrintSlipModal.vue';
import { AppHeader, SidebarNav, type HeaderNotification } from './components/ui';
import { clientState, logout, switchRole } from './lib/api';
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

const pageTitle = computed(() => (route.meta.title as string | undefined) || 'SIMRS Client');
const activeMenuMeta = computed(() => {
  for (const m of clientState.menus) {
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
  (clientState.user?.name || 'RS')
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() || '')
    .join(''),
);

const headerNotifications = computed<HeaderNotification[]>(() => {
  const list: HeaderNotification[] = [];
  if (clientState.printEligibility && !clientState.printEligibility.allowed) {
    list.push({
      id: 'print-lock',
      title: 'Print Gate Terkunci',
      message: clientState.printEligibility.reason || 'Aktivasi lisensi dibutuhkan untuk mencetak dokumen.',
      time: 'Aktif',
      tone: 'danger',
      read: readNotifIds.value.includes('print-lock'),
    });
  } else if (clientState.printEligibility?.plan_type === 'balance' && clientState.printEligibility.local_balance <= 10) {
    list.push({
      id: 'low-balance',
      title: 'Saldo Kunjungan Menipis',
      message: `Tersisa ${clientState.printEligibility.local_balance} saldo kunjungan aktif.`,
      time: 'Sekarang',
      tone: 'warning',
      read: readNotifIds.value.includes('low-balance'),
    });
  }
  if (clientState.user) {
    list.push({
      id: `role-${clientState.user.role}`,
      title: `Peran Aktif: ${clientState.user.role_label}`,
      message: 'Hak akses menu dan aksi klinis disesuaikan dengan peran aktif saat ini.',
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

async function handleSelectRole(roleId: number) {
  if (!roleId || roleId === clientState.user?.active_role_id || switchingRole.value) return;
  switchingRole.value = true;
  try {
    await switchRole(roleId);
    syncDynamicRoutes(clientState.menus);
    roleMenuOpen.value = false;
    const currentAllowed = clientState.menus.some(
      (m) => m.to === route.path || m.children?.some((c) => c.to === route.path),
    );
    if (!currentAllowed) {
      const target = findFirstAllowedMenuPath(clientState.menus) || '/rawat-jalan';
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
  <div v-else class="shell" :class="{ 'mobile-drawer-open': mobileMenuOpen }">
    <div v-if="mobileMenuOpen" class="mobile-drawer-backdrop" @click="mobileMenuOpen = false" />
    <aside>
      <div v-if="clientState.user" class="aside-account">
        <div class="aside-account-info">
          <span class="avatar-circle avatar-circle--sm" data-tone="lavender">{{ initials }}</span>
          <div class="aside-account-text">
            <strong>{{ clientState.user.name }}</strong>
            <small>{{ clientState.user.role_label }}</small>
          </div>
        </div>
        <button type="button" class="aside-logout-btn" title="Keluar dari Sesi" @click="handleLogout">
          <LogOut :size="15" />
        </button>
      </div>

      <SidebarNav :menus="clientState.menus" />

      <div class="brand">
        <span class="brand-mark"><BriefcaseMedical :size="17" /></span>
        <div class="brand-text">
          <strong>SIMRS Client</strong>
          <small>KLINIK &amp; RS · v{{ appVersion }}</small>
        </div>
        <div
          v-if="clientState.user?.assigned_roles && clientState.user.assigned_roles.length > 1"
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
              v-for="r in clientState.user.assigned_roles"
              :key="r.id"
              type="button"
              class="account-role-item"
              :class="{ active: r.id === clientState.user.active_role_id }"
              :disabled="switchingRole"
              @click="handleSelectRole(r.id)"
            >
              <span>{{ r.name }}</span>
              <Check v-if="r.id === clientState.user.active_role_id" :size="14" />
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
      >
        <template #extra>
          <div v-if="clientState.printEligibility">
            <span class="pill-badge" :data-tone="clientState.printEligibility.allowed ? 'mint' : 'pink'">
              <PrinterCheck :size="14" />
              {{
                clientState.printEligibility.allowed
                  ? (clientState.printEligibility.plan_type === 'balance'
                      ? `CETAK AKTIF · SALDO ${clientState.printEligibility.local_balance}`
                      : 'CETAK AKTIF · KONTRAK')
                  : 'CETAK TERKUNCI'
              }}
            </span>
          </div>
        </template>
      </AppHeader>

      <div v-if="clientState.printEligibility && !clientState.printEligibility.allowed" class="print-lock-banner">
        <ShieldAlert :size="18" />
        <div><strong>Print Lock Aktif:</strong> {{ clientState.printEligibility.reason }}</div>
      </div>

      <RouterView />

      <PrintSlipModal
        v-if="clientState.printModalDoc"
        :document-type="clientState.printModalDoc.type"
        :doc="clientState.printModalDoc.payload"
        @close="clientState.printModalDoc = null"
      />
    </main>
  </div>
</template>
