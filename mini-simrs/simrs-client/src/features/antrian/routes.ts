import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/antrian',
    meta: { requiresAuth: true, permission: 'queue.manage', title: 'Antrian Layanan' },
    component: () => import('./views/QueueView.vue'),
  },
];

export default routes;
