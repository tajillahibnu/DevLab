import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/layanan',
    meta: { requiresAuth: true, permission: 'rajal.view', title: 'Master Layanan & Penunjang' },
    component: () => import('./views/ServicesView.vue'),
  },
];

export default routes;
