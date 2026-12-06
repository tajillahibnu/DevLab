import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import './style.css';

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: '/login' },
    { path: '/login', component: () => import('./views/LoginView.vue') },
    { path: '/overview', meta: { requiresAuth: true }, component: () => import('./views/OverviewView.vue') },
  ],
});

router.beforeEach(async (to) => {
  if (!to.meta.requiresAuth) return true;

  try {
    const response = await fetch('/api/me', { credentials: 'include', headers: { Accept: 'application/json' } });
    return response.ok ? true : { path: '/login' };
  } catch {
    return { path: '/login' };
  }
});

createApp(App).use(router).mount('#app');
