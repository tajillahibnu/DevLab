import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/rawat-jalan',
    meta: { requiresAuth: true, permission: 'rajal.view', title: 'Rawat Jalan & Rekam Medis (SOAP)' },
    component: () => import('./views/RajalView.vue'),
  },
];

export default routes;
