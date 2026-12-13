import type { RouteComponent } from 'vue-router';

/**
 * Whitelisted frontend feature registry mapped by backend `menus.component_key`.
 * Ensures Vite can statically analyze and code-split all feature views safely.
 */
export const componentRegistry: Record<string, () => Promise<RouteComponent>> = {
  antrian: () => import('@/features/antrian/views/QueueView.vue'),
  pasien: () => import('@/features/pasien/views/PatientsView.vue'),
  'rawat-jalan': () => import('@/features/rawat-jalan/views/RajalView.vue'),
  layanan: () => import('@/features/layanan/views/ServicesView.vue'),
  farmasi: () => import('@/features/farmasi/views/PharmacyView.vue'),
  inventaris: () => import('@/features/inventaris/views/InventoryView.vue'),
  billing: () => import('@/features/billing/views/BillingView.vue'),
  hris: () => import('@/features/hris/views/HrisView.vue'),
  lisensi: () => import('@/features/lisensi/views/LicenseView.vue'),
  management: () => import('@/features/management/views/RbacManagementView.vue'),
};
