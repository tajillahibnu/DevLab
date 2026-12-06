<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import PrintSlipModal from './components/PrintSlipModal.vue';
import { clientState, hasPermission, logout } from './lib/api';

const route = useRoute();
const router = useRouter();

const navItems = [
  { to: '/antrian', label: 'Antrian', permission: 'queue.manage' },
  { to: '/rawat-jalan', label: 'Rawat Jalan', permission: 'rajal.view' },
  { to: '/layanan', label: 'Master Layanan', permission: 'rajal.view' },
  { to: '/farmasi', label: 'Farmasi', permission: 'rajal.view' },
  { to: '/inventaris', label: 'Inventaris', permission: 'rajal.view' },
  { to: '/billing', label: 'Billing', permission: 'billing.manage' },
  { to: '/hris', label: 'HRIS', permission: 'rajal.view' },
  { to: '/lisensi', label: 'Aktivasi & Lisensi', permission: 'license.manage' },
];

const visibleNav = computed(() => navItems.filter((item) => hasPermission(item.permission)));
const pageTitle = computed(() => (route.meta.title as string | undefined) || 'SIMRS Client');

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
        <span class="brand-mark">S</span>
        <div><strong>SIMRS</strong><small>PLATFORM KLINIS</small></div>
      </div>
      <p class="nav-caption">MODUL OPERASIONAL</p>
      <nav>
        <RouterLink v-for="item in visibleNav" :key="item.to" :to="item.to">{{ item.label }}</RouterLink>
      </nav>
      <div class="aside-foot">
        <div v-if="clientState.user" class="staff-box">
          <strong>{{ clientState.user.name }}</strong>
          <small>{{ clientState.user.role_label }}</small>
        </div>
        <button type="button" class="btn-logout" @click="handleLogout">Keluar</button>
      </div>
    </aside>

    <main>
      <header>
        <div>
          <small>RUMAH SAKIT · OPERASIONAL LOKAL</small>
          <h1>{{ pageTitle }}</h1>
        </div>
        <div class="header-status">
          <span
            v-if="clientState.printEligibility"
            class="badge"
            :class="clientState.printEligibility.allowed ? 'ok' : 'locked'"
          >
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
        <strong>Print Lock Aktif:</strong> {{ clientState.printEligibility.reason }}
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
