import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  { path: '/hris', meta: { requiresAuth: true, permission: 'academic.view', title: 'HRIS Guru & Jadwal' }, component: () => import('./views/HrisView.vue') },
];
export default routes;
