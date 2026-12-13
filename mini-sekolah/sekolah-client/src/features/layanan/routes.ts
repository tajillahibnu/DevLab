import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  { path: '/layanan', meta: { requiresAuth: true, permission: 'academic.view', title: 'Layanan Surat & Eskul' }, component: () => import('./views/ServicesView.vue') },
];
export default routes;
