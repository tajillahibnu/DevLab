import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/overview',
    meta: { requiresAuth: true, permission: 'dashboard.view', title: 'Ringkasan Operasional' },
    component: () => import('./views/OverviewView.vue'),
  },
];

export default routes;
