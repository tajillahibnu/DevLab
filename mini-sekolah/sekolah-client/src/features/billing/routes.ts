import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  { path: '/billing', meta: { requiresAuth: true, permission: 'billing.manage', title: 'Keuangan & SPP' }, component: () => import('./views/BillingView.vue') },
];
export default routes;
