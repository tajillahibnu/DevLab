<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
  Activity,
  BriefcaseMedical,
  CalendarClock,
  CreditCard,
  Folder,
  KeyRound,
  LayoutGrid,
  LogOut,
  Package,
  Pill,
  PrinterCheck,
  ShieldAlert,
  ShieldCheck,
  Stethoscope,
  Users,
} from 'lucide-vue-next';
import PrintSlipModal from './components/PrintSlipModal.vue';
import { clientState, logout, switchRole } from './lib/api';
import { findFirstAllowedMenuPath, syncDynamicRoutes } from './router';

const route = useRoute();
const router = useRouter();
const switchingRole = ref(false);

const iconMap: Record<string, Component> = {
  CalendarClock,
  Stethoscope,
  Activity,
  Pill,
  Package,
  CreditCard,
  Users,
  KeyRound,
  ShieldCheck,
  Folder,
  LayoutGrid,
};

function resolveIcon(name?: string | null): Component {
  return (name && iconMap[name]) || LayoutGrid;
}

const pageTitle = computed(() => (route.meta.title as string | undefined) || 'SIMRS Client');
const initials = computed(() =>
  (clientState.user?.name || 'RS')
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() || '')
    .join(''),
);

async function handleRoleChange(event: Event) {
  const roleId = Number((event.target as HTMLSelectElement).value);
  if (!roleId || roleId === clientState.user?.active_role_id) return;
  switchingRole.value = true;
  try {
    await switchRole(roleId);
    syncDynamicRoutes(clientState.menus);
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
</script>

<template>
  <RouterView v-if="$route.path === '/login'" />
  <div v-else class="shell">
    <aside>
      <div class="brand">
        <span class="brand-mark"><BriefcaseMedical :size="20" /></span>
        <div>
          <strong>SIMRS Client</strong>
          <small>MEDICA PASTEL SYSTEM</small>
        </div>
      </div>

      <p class="nav-caption">MODUL OPERASIONAL</p>
      <nav>
        <template v-for="item in clientState.menus" :key="item.id">
          <!-- Category / Section Header (e.g. Pelayanan Klinis, Farmasi & Logistik) -->
          <div v-if="item.menu_type === 'category'" class="nav-category">
            <p class="nav-category-label">{{ item.label }}</p>
            <template v-for="sub in item.children || []" :key="sub.id">
              <div v-if="sub.children && sub.children.length > 0" class="nav-group">
                <div class="nav-group-title">
                  <span class="nav-icon" :data-tone="sub.tone || 'blue'">
                    <component :is="resolveIcon(sub.icon)" :size="15" />
                  </span>
                  <span>{{ sub.label }}</span>
                </div>
                <div class="nav-group-children">
                  <RouterLink
                    v-for="leaf in sub.children"
                    :key="leaf.id"
                    :to="leaf.to"
                    class="nav-link nav-link--child"
                  >
                    <span class="nav-icon" :data-tone="leaf.tone || 'blue'">
                      <component :is="resolveIcon(leaf.icon)" :size="14" />
                    </span>
                    <span>{{ leaf.label }}</span>
                  </RouterLink>
                </div>
              </div>
              <RouterLink v-else-if="sub.to && sub.to.startsWith('/')" :to="sub.to" class="nav-link">
                <span class="nav-icon" :data-tone="sub.tone || 'blue'">
                  <component :is="resolveIcon(sub.icon)" :size="16" />
                </span>
                <span>{{ sub.label }}</span>
              </RouterLink>
            </template>
          </div>

          <!-- Folder / Group with children -->
          <div v-else-if="item.children && item.children.length > 0" class="nav-group">
            <div class="nav-group-title">
              <span class="nav-icon" :data-tone="item.tone || 'blue'">
                <component :is="resolveIcon(item.icon)" :size="15" />
              </span>
              <span>{{ item.label }}</span>
            </div>
            <div class="nav-group-children">
              <RouterLink
                v-for="child in item.children"
                :key="child.id"
                :to="child.to"
                class="nav-link nav-link--child"
              >
                <span class="nav-icon" :data-tone="child.tone || 'blue'">
                  <component :is="resolveIcon(child.icon)" :size="14" />
                </span>
                <span>{{ child.label }}</span>
              </RouterLink>
            </div>
          </div>

          <!-- Standard single menu item -->
          <RouterLink v-else-if="item.to && item.to.startsWith('/')" :to="item.to" class="nav-link">
            <span class="nav-icon" :data-tone="item.tone || 'blue'">
              <component :is="resolveIcon(item.icon)" :size="16" />
            </span>
            <span>{{ item.label }}</span>
          </RouterLink>
        </template>
      </nav>

      <div class="aside-foot">
        <div v-if="clientState.user" class="staff-box">
          <span class="avatar-circle" data-tone="lavender">{{ initials }}</span>
          <div>
            <strong>{{ clientState.user.name }}</strong>
            <small>{{ clientState.user.role_label }}</small>
          </div>
        </div>

        <div v-if="clientState.user?.assigned_roles && clientState.user.assigned_roles.length > 1" class="role-switcher">
          <label class="role-switcher-label" for="active-role-select">Ganti Peran Aktif</label>
          <select
            id="active-role-select"
            class="role-switcher-select"
            :value="clientState.user.active_role_id"
            :disabled="switchingRole"
            @change="handleRoleChange"
          >
            <option v-for="r in clientState.user.assigned_roles" :key="r.id" :value="r.id">
              {{ r.name }}
            </option>
          </select>
        </div>

        <button type="button" class="btn-logout" @click="handleLogout">
          <LogOut :size="15" /> Keluar
        </button>
      </div>
    </aside>

    <main>
      <header class="top-header">
        <div>
          <small>RUMAH SAKIT · PLATFORM KLINIS LOKAL</small>
          <h1>{{ pageTitle }}</h1>
        </div>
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
      </header>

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
