import { createRouter, createWebHistory } from 'vue-router';
import { clientState, fetchMe, hasPermission, type DynamicMenuItem } from '@/lib/api';
import { componentRegistry } from './componentRegistry';
import antrianRoutes from '@/features/antrian/routes';
import authRoutes from '@/features/auth/routes';
import billingRoutes from '@/features/billing/routes';
import farmasiRoutes from '@/features/farmasi/routes';
import hrisRoutes from '@/features/hris/routes';
import inventarisRoutes from '@/features/inventaris/routes';
import layananRoutes from '@/features/layanan/routes';
import lisensiRoutes from '@/features/lisensi/routes';
import managementRoutes from '@/features/management/routes';
import pasienRoutes from '@/features/pasien/routes';
import rawatJalanRoutes from '@/features/rawat-jalan/routes';

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: '/antrian' },
    ...authRoutes,
    ...antrianRoutes,
    ...pasienRoutes,
    ...rawatJalanRoutes,
    ...layananRoutes,
    ...farmasiRoutes,
    ...inventarisRoutes,
    ...billingRoutes,
    ...hrisRoutes,
    ...lisensiRoutes,
    ...managementRoutes,
  ],
});

export function syncDynamicRoutes(menus: DynamicMenuItem[]) {
  const walk = (items: DynamicMenuItem[]) => {
    for (const item of items) {
      if (item.to && item.to.startsWith('/') && item.component_key && componentRegistry[item.component_key]) {
        const exists = router.getRoutes().some((r) => r.path === item.to);
        if (!exists) {
          router.addRoute({
            path: item.to,
            meta: { requiresAuth: true, title: item.label },
            component: componentRegistry[item.component_key],
          });
        }
      }
      if (item.children?.length) {
        walk(item.children);
      }
    }
  };
  walk(menus);
}

export function findFirstAllowedMenuPath(menus: DynamicMenuItem[]): string | null {
  for (const item of menus) {
    if (item.to && item.to.startsWith('/') && item.component_key) {
      return item.to;
    }
    if (item.children?.length) {
      const child = findFirstAllowedMenuPath(item.children);
      if (child) return child;
    }
  }
  return null;
}

router.beforeEach(async (to) => {
  if (!to.meta.requiresAuth) {
    if (to.path === '/login') {
      const u = await fetchMe();
      if (u) {
        syncDynamicRoutes(clientState.menus);
        return { path: findFirstAllowedMenuPath(clientState.menus) || '/antrian' };
      }
    }
    return true;
  }

  const user = await fetchMe(true);
  if (!user) return { path: '/login' };

  syncDynamicRoutes(clientState.menus);

  const requiredPerm = to.meta.permission as string | undefined;
  if (requiredPerm && !hasPermission(requiredPerm)) {
    const fallback = findFirstAllowedMenuPath(clientState.menus) || '/rawat-jalan';
    if (fallback !== to.path) return { path: fallback };
  }

  return true;
});

export default router;
