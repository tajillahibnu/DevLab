import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  { path: '/inventaris', meta: { requiresAuth: true, permission: 'academic.view', title: 'Sarpras & Perpustakaan' }, component: () => import('./views/InventoryView.vue') },
];
export default routes;
