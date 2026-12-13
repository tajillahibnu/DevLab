import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/activations',
    meta: { requiresAuth: true, permission: 'activations.view', title: 'Aktivasi, Saldo & Kunci' },
    component: () => import('./views/ActivationsView.vue'),
  },
];

export default routes;
