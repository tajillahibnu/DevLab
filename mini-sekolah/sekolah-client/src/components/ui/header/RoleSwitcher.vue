<script setup lang="ts">
import type { Component } from 'vue';
import { computed, ref, watch } from 'vue';
import {
  Activity,
  Building2,
  CalendarClock,
  Check,
  Code2,
  CreditCard,
  Crown,
  Package,
  Pill,
  Search,
  Shield,
  ShieldCheck,
  Stethoscope,
  UserCog,
  Users,
  Wallet,
  X,
} from 'lucide-vue-next';
import { AppModal } from '@/components/ui/modal';
import type { AssignedRole } from '@/lib/api';

const props = withDefaults(
  defineProps<{
    activeRoleId?: number | null;
    assignedRoles?: AssignedRole[];
    switching?: boolean;
  }>(),
  {
    activeRoleId: null,
    assignedRoles: () => [],
    switching: false,
  },
);

const emit = defineEmits<{
  select: [roleId: number];
}>();

const modalOpen = ref(false);
const draftRoleId = ref<number | null>(null);
const searchQuery = ref('');

const hasMultipleRoles = computed(() => props.assignedRoles.length > 1);
const showSearch = computed(() => props.assignedRoles.length > 5);

const activeRole = computed(
  () => props.assignedRoles.find((r) => r.id === props.activeRoleId) ?? props.assignedRoles[0] ?? null,
);

const draftRole = computed(
  () => props.assignedRoles.find((r) => r.id === draftRoleId.value) ?? activeRole.value,
);

const filteredRoles = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return props.assignedRoles;
  return props.assignedRoles.filter((r) => r.name.toLowerCase().includes(q));
});

const canApply = computed(
  () =>
    draftRoleId.value !== null &&
    draftRoleId.value !== props.activeRoleId &&
    !props.switching,
);

const roleIconMap: Record<string, Component> = {
  superadmin: ShieldCheck,
  owner: Crown,
  admin: UserCog,
  admin_rs: UserCog,
  dokter: Stethoscope,
  perawat: Activity,
  farmasi: Pill,
  apoteker: Pill,
  kasir: CreditCard,
  billing: CreditCard,
  finance: Wallet,
  admisi: CalendarClock,
  pendaftaran: CalendarClock,
  inventaris: Package,
  hris: Users,
  software: Code2,
  client: Building2,
};

function getRoleIcon(slug?: string): Component {
  if (!slug) return Shield;
  return roleIconMap[slug.toLowerCase()] ?? Shield;
}

function openModal() {
  draftRoleId.value = props.activeRoleId ?? props.assignedRoles[0]?.id ?? null;
  searchQuery.value = '';
  modalOpen.value = true;
}

function closeModal() {
  if (props.switching) return;
  modalOpen.value = false;
}

function applyRole() {
  if (!canApply.value || draftRoleId.value === null) return;
  emit('select', draftRoleId.value);
}

watch(
  () => props.switching,
  (isSwitching, wasSwitching) => {
    if (wasSwitching && !isSwitching) {
      modalOpen.value = false;
    }
  },
);
</script>

<template>
  <template v-if="hasMultipleRoles">
    <button
      type="button"
      class="topbar-icon-btn"
      :class="{ 'is-active': modalOpen }"
      :disabled="switching"
      aria-label="Pilih Hak Akses"
      title="Pilih Hak Akses"
      @click="openModal"
    >
      <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <circle cx="5" cy="5" r="2" />
        <circle cx="12" cy="5" r="2" />
        <circle cx="19" cy="5" r="2" />
        <circle cx="5" cy="12" r="2" />
        <circle cx="12" cy="12" r="2" />
        <circle cx="19" cy="12" r="2" />
        <circle cx="5" cy="19" r="2" />
        <circle cx="12" cy="19" r="2" />
        <circle cx="19" cy="19" r="2" />
      </svg>
    </button>

    <AppModal
      :open="modalOpen"
      title="Pilih Hak Akses"
      hide-header
      flush-body
      @close="closeModal"
    >
      <div class="role-spotlight">
        <div class="role-spotlight-top">
          <span class="role-spotlight-kicker">
            Pilih Hak Akses · {{ assignedRoles.length }} Peran
          </span>
          <button
            type="button"
            class="role-spotlight-close"
            title="Tutup"
            aria-label="Tutup dialog"
            :disabled="switching"
            @click="closeModal"
          >
            <X :size="15" />
          </button>
        </div>

        <div v-if="draftRole" class="role-spotlight-main">
          <div class="role-spotlight-icon">
            <component :is="getRoleIcon(draftRole.slug)" :size="22" />
          </div>
          <div class="role-spotlight-info">
            <div class="role-spotlight-title-row">
              <h3 class="role-spotlight-title">{{ draftRole.name }}</h3>
              <span
                class="role-spotlight-pill"
                :class="draftRole.id === activeRoleId ? 'is-active' : 'is-preview'"
              >
                {{ draftRole.id === activeRoleId ? 'Sedang Aktif' : 'Siap Diterapkan' }}
              </span>
              <span v-if="draftRole.is_primary" class="role-spotlight-pill is-primary">
                Utama
              </span>
            </div>
            <p class="role-spotlight-desc">
              Menu dan kewenangan klinis akan menyesuaikan peran terpilih.
            </p>
          </div>
        </div>
      </div>

      <div class="role-launchpad">
        <div v-if="showSearch" class="role-launchpad-search">
          <Search :size="14" class="role-launchpad-search-icon" />
          <input
            v-model="searchQuery"
            type="text"
            class="role-launchpad-search-input"
            :placeholder="`Cari dari ${assignedRoles.length} peran...`"
            aria-label="Cari peran hak akses"
          />
          <button
            v-if="searchQuery"
            type="button"
            class="role-launchpad-search-clear"
            aria-label="Hapus pencarian"
            @click="searchQuery = ''"
          >
            <X :size="13" />
          </button>
        </div>

        <div
          v-if="filteredRoles.length"
          class="role-launchpad-grid"
          :class="{ 'is-compact': assignedRoles.length <= 3 }"
          role="radiogroup"
          aria-label="Daftar peran hak akses"
        >
          <button
            v-for="r in filteredRoles"
            :key="r.id"
            type="button"
            role="radio"
            :aria-checked="r.id === draftRoleId"
            class="role-launchpad-tile"
            :class="{
              'is-selected': r.id === draftRoleId,
              'is-current': r.id === activeRoleId,
            }"
            :disabled="switching"
            @click="draftRoleId = r.id"
          >
            <span class="role-launchpad-icon-wrap">
              <span class="role-launchpad-icon">
                <component :is="getRoleIcon(r.slug)" :size="20" />
              </span>
              <span v-if="r.id === draftRoleId" class="role-launchpad-check" aria-hidden="true">
                <Check :size="10" :stroke-width="3" />
              </span>
            </span>
            <span class="role-launchpad-name">{{ r.name }}</span>
            <span
              class="role-launchpad-status"
              :class="{
                'is-active': r.id === activeRoleId,
                'is-selected': r.id !== activeRoleId && r.id === draftRoleId,
              }"
            >
              {{ r.id === activeRoleId ? 'Aktif' : r.id === draftRoleId ? 'Dipilih' : '\u00A0' }}
            </span>
          </button>
        </div>

        <div v-else class="role-launchpad-empty">
          Peran "{{ searchQuery }}" tidak ditemukan.
        </div>
      </div>

      <template #footer>
        <div class="role-modal-footer-hint">
          <template v-if="canApply && activeRole && draftRole">
            <span>{{ activeRole.name }}</span>
            <span class="role-modal-footer-arrow">→</span>
            <strong>{{ draftRole.name }}</strong>
          </template>
          <template v-else-if="activeRole">
            <span>Aktif:</span>
            <strong>{{ activeRole.name }}</strong>
          </template>
        </div>
        <div class="role-modal-footer-actions">
          <button
            type="button"
            class="btn-secondary"
            :disabled="switching"
            @click="closeModal"
          >
            Batal
          </button>
          <button
            type="button"
            class="btn-primary"
            :disabled="!canApply"
            @click="applyRole"
          >
            {{ switching ? 'Menerapkan...' : 'Terapkan' }}
          </button>
        </div>
      </template>
    </AppModal>
  </template>
</template>
