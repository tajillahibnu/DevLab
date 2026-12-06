<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
  Activity,
  BriefcaseMedical,
  CalendarClock,
  CreditCard,
  KeyRound,
  LogOut,
  Package,
  Pill,
  PrinterCheck,
  ShieldAlert,
  Stethoscope,
  Users,
} from 'lucide-vue-next';
import PrintSlipModal from './components/PrintSlipModal.vue';
import { clientState, hasPermission, logout } from './lib/api';

const route = useRoute();
const router = useRouter();

const navItems = [
  { to: '/antrian', label: 'Antrian & Reservasi', permission: 'queue.manage', icon: CalendarClock, tone: 'yellow' },
  { to: '/rawat-jalan', label: 'Rawat Jalan & SOAP', permission: 'rajal.view', icon: Stethoscope, tone: 'blue' },
  { to: '/layanan', label: 'Master Layanan', permission: 'rajal.view', icon: Activity, tone: 'peach' },
  { to: '/farmasi', label: 'Farmasi & Telaah', permission: 'rajal.view', icon: Pill, tone: 'mint' },
  { to: '/inventaris', label: 'Inventaris & Batch', permission: 'rajal.view', icon: Package, tone: 'mint' },
  { to: '/billing', label: 'Billing & Asuransi', permission: 'billing.manage', icon: CreditCard, tone: 'peach' },
  { to: '/hris', label: 'HRIS & Penjadwalan', permission: 'rajal.view', icon: Users, tone: 'lavender' },
  { to: '/lisensi', label: 'Aktivasi & Lisensi', permission: 'license.manage', icon: KeyRound, tone: 'pink' },
];

const visibleNav = computed(() => navItems.filter((item) => hasPermission(item.permission)));
const pageTitle = computed(() => (route.meta.title as string | undefined) || 'SIMRS Client');
const initials = computed(() =>
  (clientState.user?.name || 'RS')
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() || '')
    .join(''),
);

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
        <RouterLink v-for="item in visibleNav" :key="item.to" :to="item.to" class="nav-link">
          <span class="nav-icon" :data-tone="item.tone">
            <component :is="item.icon" :size="16" />
          </span>
          <span>{{ item.label }}</span>
        </RouterLink>
      </nav>

      <div class="aside-foot">
        <div v-if="clientState.user" class="staff-box">
          <span class="avatar-circle" data-tone="lavender">{{ initials }}</span>
          <div>
            <strong>{{ clientState.user.name }}</strong>
            <small>{{ clientState.user.role_label }}</small>
          </div>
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
