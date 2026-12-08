import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/farmasi',
    meta: { requiresAuth: true, permission: 'rajal.view', title: 'Farmasi & Penyerahan Resep' },
    component: () => import('./views/PharmacyView.vue'),
  },
];

export default routes;
