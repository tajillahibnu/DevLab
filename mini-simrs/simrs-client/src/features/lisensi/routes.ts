import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/lisensi',
    meta: { requiresAuth: true, permission: 'license.manage', title: 'Aktivasi, Lisensi & Print Gate' },
    component: () => import('./views/LicenseView.vue'),
  },
];

export default routes;
