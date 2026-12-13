import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/pasien',
    component: () => import('./views/PatientsView.vue'),
    meta: { requiresAuth: true, permission: 'rajal.view', title: 'Data Pasien & RM' },
  },
];

export default routes;
