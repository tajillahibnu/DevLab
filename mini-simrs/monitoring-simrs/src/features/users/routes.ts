import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/users',
    meta: { requiresAuth: true, permission: 'users.view', title: 'Pengguna & Matriks RBAC' },
    component: () => import('./views/UsersView.vue'),
  },
];

export default routes;
