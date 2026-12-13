<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Plus, Search, Star, X } from 'lucide-vue-next';
import { AppFormModal, AppFormSection, AppQuickPresets, type QuickPresetItem } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  user: any | null;
  roles: any[];
}>();

const emit = defineEmits<{
  close: [];
  saved: [message: string];
}>();

const submitting = ref(false);
const error = ref('');
const searchQuery = ref('');

const form = reactive({
  role_ids: [] as number[],
  primary_role_id: null as number | null,
});

watch(
  () => [props.open, props.user] as const,
  ([isOpen, user]) => {
    if (!isOpen || !user) return;
    error.value = '';
    searchQuery.value = '';
    form.role_ids = [...(user.role_ids || [])];
    form.primary_role_id = user.primary_role_id ?? user.role_ids?.[0] ?? null;
  },
  { immediate: true },
);

const PRESET_DEFS = [
  { id: 'mgmt-dokter', label: 'Manajemen + Dokter', groups: [['super_admin', 'super admin'], ['admin', 'manajemen'], ['dokter']] },
  { id: 'front-office', label: 'Front Office + Kasir', groups: [['pendaftaran', 'admisi'], ['kasir', 'billing'], ['rekam', 'rm']] },
  { id: 'klinis', label: 'Klinis Rawat Jalan', groups: [['dokter'], ['perawat'], ['rekam', 'rm']] },
  { id: 'farmasi', label: 'Farmasi & Gudang', groups: [['farmasi', 'apotek'], ['gudang', 'inventaris']] },
];

const resolvedPresets = computed(() => {
  const list: Array<{ id: string; label: string; roleIds: number[]; primaryId: number }> = [];
  for (const def of PRESET_DEFS) {
    const matched: number[] = [];
    for (const keywords of def.groups) {
      const found = props.roles.find((r) => {
        const hay = `${r.slug || ''} ${r.name || ''}`.toLowerCase();
        return !matched.includes(r.id) && keywords.some((kw) => hay.includes(kw));
      });
      if (found) matched.push(found.id);
    }
    if (matched.length >= 2) {
      list.push({ id: def.id, label: def.label, roleIds: matched, primaryId: matched[0] });
    }
  }
  return list;
});

const quickPresetItems = computed<QuickPresetItem[]>(() =>
  resolvedPresets.value.map((p) => ({ id: p.id, label: p.label })),
);

const activePresetId = computed(() => {
  const current = [...form.role_ids].sort((a, b) => a - b).join(',');
  const hit = resolvedPresets.value.find((p) => [...p.roleIds].sort((a, b) => a - b).join(',') === current);
  return hit?.id || '';
});

const remainingCount = computed(() => props.roles.filter((r) => !form.role_ids.includes(r.id)).length);

const availableRoles = computed(() => {
  const needle = searchQuery.value.trim().toLowerCase();
  return props.roles.filter((r) => {
    if (form.role_ids.includes(r.id)) return false;
    if (!needle) return true;
    return `${r.name || ''} ${r.slug || ''}`.toLowerCase().includes(needle);
  });
});

const ownedRoles = computed(() => props.roles.filter((r) => form.role_ids.includes(r.id)));

function syncPrimaryIfInvalid() {
  if (form.role_ids.length === 0) {
    form.primary_role_id = null;
    return;
  }
  if (!form.role_ids.some((rid) => rid === Number(form.primary_role_id))) {
    form.primary_role_id = form.role_ids[0];
  }
}

function addRole(id: number) {
  if (!form.role_ids.includes(id)) form.role_ids.push(id);
  syncPrimaryIfInvalid();
}

function removeRole(id: number) {
  form.role_ids = form.role_ids.filter((rid) => rid !== id);
  syncPrimaryIfInvalid();
}

function setPrimaryRole(id: number) {
  if (!form.role_ids.includes(id)) form.role_ids.push(id);
  form.primary_role_id = id;
}

function addAllRoles() {
  form.role_ids = props.roles.map((r) => r.id);
  syncPrimaryIfInvalid();
}

function clearAllRoles() {
  form.role_ids = [];
  form.primary_role_id = null;
}

function applyQuickPreset(item: QuickPresetItem) {
  const preset = resolvedPresets.value.find((p) => p.id === item.id);
  if (!preset) return;
  form.role_ids = [...preset.roleIds];
  form.primary_role_id = preset.primaryId;
}

async function submit() {
  if (!props.user) return;
  error.value = '';
  submitting.value = true;
  try {
    await apiFetch(`/api/management/users/${props.user.id}/roles`, {
      method: 'POST',
      body: JSON.stringify(form),
    });
    emit('saved', `Multi-role untuk ${props.user.name} diperbarui.`);
    emit('close');
  } catch (err: any) {
    error.value = err.message;
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <AppFormModal
    :open="open"
    :title="`Multi-Role: ${user?.name || ''}`"
    subtitle="Pilih kombinasi role staf dari panel kiri dan tentukan role utama login di panel kanan."
    submit-label="Simpan Multi-Role"
    :wide="true"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppQuickPresets
      v-if="quickPresetItems.length > 0"
      label="Isi Cepat Kombinasi RS:"
      :items="quickPresetItems"
      :active-id="activePresetId"
      @select="applyQuickPreset"
    />

    <AppFormSection
      title="Hak Akses Role & Role Utama Default"
      mode="static"
    >
      <div class="role-split-panes">
        <div class="role-split-pane is-left">
          <div class="role-split-head">
            <span class="role-split-title">Role Tersedia ({{ remainingCount }})</span>
            <button
              v-if="remainingCount > 0"
              type="button"
              class="role-split-action"
              @click="addAllRoles"
            >
              + Tambah Semua
            </button>
          </div>

          <div class="role-split-search">
            <Search :size="14" class="role-split-search-ico" />
            <input
              v-model="searchQuery"
              type="text"
              class="his-raw-input"
              placeholder="Filter nama role..."
              aria-label="Filter role tersedia"
            />
            <button
              v-if="searchQuery"
              type="button"
              class="role-split-search-clear"
              aria-label="Hapus filter"
              @click="searchQuery = ''"
            >
              <X :size="13" />
            </button>
          </div>

          <div class="role-split-list">
            <button
              v-for="r in availableRoles"
              :key="r.id"
              type="button"
              class="role-split-item is-avail"
              @click="addRole(r.id)"
            >
              <span class="role-split-name">{{ r.name }}</span>
              <span class="role-split-add" aria-hidden="true">
                <Plus :size="14" />
              </span>
            </button>
            <p v-if="availableRoles.length === 0" class="role-split-empty">
              {{ remainingCount === 0 ? 'Semua role sudah dimiliki staf ini.' : 'Role tidak ditemukan.' }}
            </p>
          </div>
        </div>

        <div class="role-split-pane is-right">
          <div class="role-split-head">
            <span class="role-split-title">Dimiliki Staf ({{ ownedRoles.length }})</span>
            <button
              v-if="ownedRoles.length > 0"
              type="button"
              class="role-split-clear"
              @click="clearAllRoles"
            >
              Kosongkan
            </button>
          </div>

          <div class="role-split-list">
            <div
              v-for="r in ownedRoles"
              :key="r.id"
              class="role-split-item is-owned"
              :class="{ 'is-primary': Number(form.primary_role_id) === r.id }"
            >
              <span class="role-split-name">{{ r.name }}</span>
              <span class="role-split-actions">
                <button
                  type="button"
                  class="role-primary-btn"
                  :class="{ 'is-active': Number(form.primary_role_id) === r.id }"
                  @click="setPrimaryRole(r.id)"
                >
                  <Star :size="11" :fill="Number(form.primary_role_id) === r.id ? 'currentColor' : 'none'" />
                  <span>{{ Number(form.primary_role_id) === r.id ? 'Utama' : 'Set Utama' }}</span>
                </button>
                <button
                  type="button"
                  class="role-remove-btn"
                  :title="`Lepas ${r.name}`"
                  :aria-label="`Lepas role ${r.name}`"
                  @click="removeRole(r.id)"
                >
                  <X :size="13" />
                </button>
              </span>
            </div>
            <p v-if="ownedRoles.length === 0" class="role-split-empty">
              Klik role di panel kiri atau gunakan preset di atas.
            </p>
          </div>
        </div>
      </div>
    </AppFormSection>
  </AppFormModal>
</template>
