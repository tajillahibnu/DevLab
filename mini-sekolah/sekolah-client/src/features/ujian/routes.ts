import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/ujian',
    meta: { requiresAuth: true, permission: 'academic.view', title: 'Ujian Online & Bank Soal' },
    component: () => import('./views/ExamManagementView.vue'),
  },
];

export default routes;
