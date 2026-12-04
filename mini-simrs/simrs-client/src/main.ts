import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import './style.css';

const modules = ['Antrian', 'Rawat Jalan', 'Farmasi', 'Inventaris', 'Billing', 'HRIS'];
const routes = modules.map((name) => ({ path: `/${name.toLowerCase().replaceAll(' ', '-')}`, component: () => import('./views/ModuleView.vue'), props: { name } }));
const router = createRouter({ history: createWebHistory(), routes: [{ path: '/', redirect: '/antrian' }, ...routes] });
createApp(App).use(router).mount('#app');
