import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/billing',
    meta: { requiresAuth: true, permission: 'billing.manage', title: 'Billing & Kasir' },
    component: () => import('./views/BillingView.vue'),
  },
];

export default routes;
