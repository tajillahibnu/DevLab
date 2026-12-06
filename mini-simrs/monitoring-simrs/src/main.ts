import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import { fetchMe, hasPermission } from './lib/api';
import './style.css';

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: '/overview' },
    { path: '/login', component: () => import('./views/LoginView.vue') },
    {
      path: '/overview',
      meta: { requiresAuth: true, permission: 'dashboard.view', title: 'Ringkasan Operasional' },
      component: () => import('./views/OverviewView.vue'),
    },
    {
      path: '/clients',
      meta: { requiresAuth: true, permission: 'installations.view', title: 'Klinik, RS & Instalasi' },
      component: () => import('./views/ClientsView.vue'),
    },
    {
      path: '/orders',
      meta: { requiresAuth: true, permission: 'orders.view', title: 'Paket & Verifikasi Order' },
      component: () => import('./views/OrdersView.vue'),
    },
    {
      path: '/activations',
      meta: { requiresAuth: true, permission: 'activations.view', title: 'Aktivasi, Saldo & Kunci' },
      component: () => import('./views/ActivationsView.vue'),
    },
    {
      path: '/users',
      meta: { requiresAuth: true, permission: 'users.view', title: 'Pengguna & Matriks RBAC' },
      component: () => import('./views/UsersView.vue'),
    },
    {
      path: '/audit-logs',
      meta: { requiresAuth: true, permission: 'audit_logs.view', title: 'Audit Log Sistem' },
      component: () => import('./views/AuditLogsView.vue'),
    },
  ],
});

router.beforeEach(async (to) => {
  if (!to.meta.requiresAuth) {
    if (to.path === '/login') {
      const user = await fetchMe();
      if (user) return { path: '/overview' };
    }
    return true;
  }

  const user = await fetchMe(true);
  if (!user) return { path: '/login' };

  const requiredPerm = to.meta.permission as string | undefined;
  if (requiredPerm && !hasPermission(requiredPerm)) {
    return { path: '/overview' };
  }

  return true;
});

createApp(App).use(router).mount('#app');
