import type { RouteComponent } from 'vue-router';

/**
 * Whitelisted frontend feature registry mapped by backend `menus.component_key`.
 */
export const componentRegistry: Record<string, () => Promise<RouteComponent>> = {
  antrian: () => import('@/features/antrian/views/QueueView.vue'),
  siswa: () => import('@/features/siswa/views/StudentsView.vue'),
  akademik: () => import('@/features/akademik/views/AcademicView.vue'),
  ujian: () => import('@/features/ujian/views/ExamManagementView.vue'),
  layanan: () => import('@/features/layanan/views/ServicesView.vue'),
  inventaris: () => import('@/features/inventaris/views/InventoryView.vue'),
  billing: () => import('@/features/billing/views/BillingView.vue'),
  hris: () => import('@/features/hris/views/HrisView.vue'),
  lisensi: () => import('@/features/lisensi/views/LicenseView.vue'),
  management: () => import('@/features/management/views/RbacManagementView.vue'),
};
