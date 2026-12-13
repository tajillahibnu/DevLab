import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/clients',
    meta: { requiresAuth: true, permission: 'installations.view', title: 'Sekolah & Instalasi' },
    component: () => import('./views/ClientsView.vue'),
  },
];

export default routes;
