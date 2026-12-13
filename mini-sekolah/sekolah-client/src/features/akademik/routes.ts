import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  { path: '/akademik', meta: { requiresAuth: true, permission: 'academic.view', title: 'KBM, Nilai & Rapor' }, component: () => import('./views/AcademicView.vue') },
];
export default routes;
