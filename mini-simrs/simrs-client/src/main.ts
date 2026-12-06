import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import { fetchMe, hasPermission } from './lib/api';
import './style.css';

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: '/antrian' },
    { path: '/login', component: () => import('./views/LoginView.vue') },
    { path: '/antrian', meta: { requiresAuth: true, permission: 'queue.manage', title: 'Antrian Layanan' }, component: () => import('./views/QueueView.vue') },
    { path: '/rawat-jalan', meta: { requiresAuth: true, permission: 'rajal.view', title: 'Rawat Jalan & Rekam Medis (SOAP)' }, component: () => import('./views/RajalView.vue') },
    { path: '/layanan', meta: { requiresAuth: true, permission: 'rajal.view', title: 'Master Layanan & Penunjang' }, component: () => import('./views/ServicesView.vue') },
    { path: '/farmasi', meta: { requiresAuth: true, permission: 'rajal.view', title: 'Farmasi & Penyerahan Resep' }, component: () => import('./views/PharmacyView.vue') },
    { path: '/inventaris', meta: { requiresAuth: true, permission: 'rajal.view', title: 'Inventaris & Stok Obat' }, component: () => import('./views/InventoryView.vue') },
    { path: '/billing', meta: { requiresAuth: true, permission: 'billing.manage', title: 'Billing & Kasir' }, component: () => import('./views/BillingView.vue') },
    { path: '/hris', meta: { requiresAuth: true, permission: 'rajal.view', title: 'HRIS, Unit & Akses Staf' }, component: () => import('./views/HrisView.vue') },
    { path: '/lisensi', meta: { requiresAuth: true, permission: 'license.manage', title: 'Aktivasi, Lisensi & Print Gate' }, component: () => import('./views/LicenseView.vue') },
  ],
});

router.beforeEach(async (to) => {
  if (!to.meta.requiresAuth) {
    if (to.path === '/login') {
      const u = await fetchMe();
      if (u) return { path: '/antrian' };
    }
    return true;
  }

  const user = await fetchMe(true);
  if (!user) return { path: '/login' };

  const requiredPerm = to.meta.permission as string | undefined;
  if (requiredPerm && !hasPermission(requiredPerm)) {
    const fallback = ['/rawat-jalan', '/antrian', '/farmasi', '/inventaris', '/billing', '/hris', '/lisensi']
      .find((path) => {
        const route = router.getRoutes().find((r) => r.path === path);
        const p = route?.meta?.permission as string | undefined;
        return !p || hasPermission(p);
      });
    if (fallback && fallback !== to.path) return { path: fallback };
  }

  return true;
});

createApp(App).use(router).mount('#app');
