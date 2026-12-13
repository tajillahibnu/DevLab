import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  { path: '/siswa', meta: { requiresAuth: true, permission: 'academic.view', title: 'Data Siswa & NISN' }, component: () => import('./views/StudentsView.vue') },
];
export default routes;
