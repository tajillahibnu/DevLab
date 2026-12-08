import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/inventaris',
    meta: { requiresAuth: true, permission: 'rajal.view', title: 'Inventaris & Stok Obat' },
    component: () => import('./views/InventoryView.vue'),
  },
];

export default routes;
