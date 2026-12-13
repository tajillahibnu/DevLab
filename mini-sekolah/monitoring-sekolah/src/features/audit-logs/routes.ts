import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/audit-logs',
    meta: { requiresAuth: true, permission: 'audit_logs.view', title: 'Audit Log Sistem' },
    component: () => import('./views/AuditLogsView.vue'),
  },
];

export default routes;
