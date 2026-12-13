import type { RouteComponent } from 'vue-router';

export const componentRegistry: Record<string, () => Promise<RouteComponent>> = {
  overview: () => import('@/features/overview/views/OverviewView.vue'),
  clients: () => import('@/features/clients/views/ClientsView.vue'),
  orders: () => import('@/features/orders/views/OrdersView.vue'),
  activations: () => import('@/features/activations/views/ActivationsView.vue'),
  users: () => import('@/features/users/views/UsersView.vue'),
  'audit-logs': () => import('@/features/audit-logs/views/AuditLogsView.vue'),
  management: () => import('@/features/management/views/RbacManagementView.vue'),
};
