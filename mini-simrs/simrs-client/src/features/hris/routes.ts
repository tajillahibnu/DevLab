import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/hris',
    meta: { requiresAuth: true, permission: 'rajal.view', title: 'HRIS, Unit & Akses Staf' },
    component: () => import('./views/HrisView.vue'),
  },
];

export default routes;
