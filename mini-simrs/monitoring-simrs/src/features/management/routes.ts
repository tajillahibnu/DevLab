import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/manajemen-akses',
    meta: { requiresAuth: true, permission: 'rbac.manage', title: 'Manajemen Menu, Role & Hak Akses' },
    component: () => import('./views/RbacManagementView.vue'),
  },
];

export default routes;
