<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
  Activity,
  Building2,
  CreditCard,
  FileSearch,
  KeyRound,
  LogOut,
  ShieldCheck,
  Users,
} from 'lucide-vue-next';
import { authState, hasPermission, logout } from './lib/api';

const route = useRoute();
const router = useRouter();

const navItems = [
  { to: '/overview', label: 'Overview', permission: 'dashboard.view', icon: Activity, tone: 'blue' },
  { to: '/clients', label: 'Klien & Instalasi', permission: 'installations.view', icon: Building2, tone: 'mint' },
  { to: '/orders', label: 'Paket & Order', permission: 'orders.view', icon: CreditCard, tone: 'peach' },
  { to: '/activations', label: 'Aktivasi & Saldo', permission: 'activations.view', icon: KeyRound, tone: 'yellow' },
  { to: '/users', label: 'Pengguna & RBAC', permission: 'users.view', icon: Users, tone: 'lavender' },
  { to: '/audit-logs', label: 'Audit Log', permission: 'audit_logs.view', icon: FileSearch, tone: 'pink' },
];

const visibleNav = computed(() => navItems.filter((item) => hasPermission(item.permission)));
const pageTitle = computed(() => (route.meta.title as string | undefined) || 'Operational watch');
const todayLabel = new Date().toLocaleDateString('en-GB', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
}).toUpperCase();

async function handleLogout() {
  await logout();
  await router.push('/login');
}
</script>

<template>
  <RouterView v-if="$route.path === '/login'" />
  <div v-else class="monitor-shell">
    <aside>
      <div class="brand-row">
        <div class="mark"><ShieldCheck :size="18" /></div>
        <div>
          <p class="label">MONITORING<br />SIMRS</p>
        </div>
      </div>

      <nav class="side-nav" aria-label="Menu Monitoring">
        <RouterLink v-for="item in visibleNav" :key="item.to" :to="item.to" class="side-link">
          <span class="nav-squircle" :data-tone="item.tone">
            <component :is="item.icon" :size="15" />
          </span>
          <span>{{ item.label }}</span>
        </RouterLink>
      </nav>

      <div class="aside-bottom">
        <div v-if="authState.user" class="user-card">
          <strong>{{ authState.user.name }}</strong>
          <small>{{ authState.user.role_label }}</small>
          <small v-if="authState.user.organization">{{ authState.user.organization.name }}</small>
        </div>
        <button class="logout-btn" type="button" @click="handleLogout">
          <LogOut :size="14" /> Keluar
        </button>
      </div>
    </aside>

    <main>
      <header>
        <div>
          <small>SIMRS / CONTROL PLANE</small>
          <h1>{{ pageTitle }}</h1>
        </div>
        <time>{{ todayLabel }} · RBAC ACTIVE</time>
      </header>
      <RouterView />
    </main>
  </div>
</template>
