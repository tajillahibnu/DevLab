import { createRouter, createWebHistory } from 'vue-router';
import { authState, fetchMe, hasPermission, type DynamicMenuItem } from '@/lib/api';
import { componentRegistry } from './componentRegistry';
import activationsRoutes from '@/features/activations/routes';
import auditLogsRoutes from '@/features/audit-logs/routes';
import authRoutes from '@/features/auth/routes';
import clientsRoutes from '@/features/clients/routes';
import managementRoutes from '@/features/management/routes';
import ordersRoutes from '@/features/orders/routes';
import overviewRoutes from '@/features/overview/routes';
import usersRoutes from '@/features/users/routes';

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: '/overview' },
    ...authRoutes,
    ...overviewRoutes,
    ...clientsRoutes,
    ...ordersRoutes,
    ...activationsRoutes,
    ...usersRoutes,
    ...auditLogsRoutes,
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
      const user = await fetchMe();
      if (user) {
        syncDynamicRoutes(authState.menus);
        return { path: findFirstAllowedMenuPath(authState.menus) || '/overview' };
      }
    }
    return true;
  }

  const user = await fetchMe(true);
  if (!user) return { path: '/login' };

  syncDynamicRoutes(authState.menus);

  const requiredPerm = to.meta.permission as string | undefined;
  if (requiredPerm && !hasPermission(requiredPerm)) {
    const fallback = findFirstAllowedMenuPath(authState.menus) || '/overview';
    if (fallback !== to.path) return { path: fallback };
  }

  return true;
});

export default router;
