import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/orders',
    meta: { requiresAuth: true, permission: 'orders.view', title: 'Paket & Verifikasi Order' },
    component: () => import('./views/OrdersView.vue'),
  },
];

export default routes;
