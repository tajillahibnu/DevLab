<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { ChevronRight } from 'lucide-vue-next';
import { AppFormModal, AppCheckbox, AppGroupField, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  role: any | null;
  menus: any[];
  permissions: any[];
}>();

const emit = defineEmits<{
  close: [];
  saved: [message: string];
}>();

const submitting = ref(false);
const error = ref('');
const groupPopup = ref<'identity' | 'access' | null>(null);

const form = reactive({
  name: '',
  slug: '',
  description: '',
  is_active: true,
  menu_ids: [] as number[],
  permission_ids: [] as number[],
});

const editingId = computed<number | null>(() => props.role?.id ?? null);

const permissionsByMenuId = computed(() => {
  const map = new Map<number | null, any[]>();
  for (const p of props.permissions) {
    const key = p.menu_id ?? null;
    if (!map.has(key)) map.set(key, []);
    map.get(key)!.push(p);
  }
  return map;
});

const menuHierarchy = computed(() => {
  const sorted = [...props.menus].sort((a, b) => (a.order_num ?? 0) - (b.order_num ?? 0) || a.id - b.id);
  const byId = new Map<number, any>();
  for (const m of sorted) {
    byId.set(m.id, { ...m, children: [] });
  }
  const roots: any[] = [];
  for (const m of sorted) {
    const node = byId.get(m.id)!;
    if (m.parent_id && byId.has(m.parent_id)) {
      byId.get(m.parent_id)!.children.push(node);
    } else {
      roots.push(node);
    }
  }
  return roots;
});

const orphanPermissions = computed(() => permissionsByMenuId.value.get(null) || []);

watch(
  () => [props.open, props.role] as const,
  ([isOpen, role]) => {
    if (!isOpen) {
      groupPopup.value = null;
      return;
    }
    error.value = '';
    groupPopup.value = null;
    if (role) {
      form.name = role.name;
      form.slug = role.slug;
      form.description = role.description || '';
      form.is_active = Boolean(role.is_active);
      form.menu_ids = [...(role.menu_ids || [])];
      form.permission_ids = [...(role.permission_ids || [])];
    } else {
      form.name = '';
      form.slug = '';
      form.description = '';
      form.is_active = true;
      form.menu_ids = [];
      form.permission_ids = [];
    }
  },
  { immediate: true },
);

function toggleId(list: number[], id: number) {
  const idx = list.indexOf(id);
  if (idx >= 0) list.splice(idx, 1);
  else list.push(id);
}

function toggleAllMenusAndPerms() {
  const allSelected =
    form.menu_ids.length === props.menus.length &&
    form.permission_ids.length === props.permissions.length;
  if (allSelected) {
    form.menu_ids = [];
    form.permission_ids = [];
  } else {
    form.menu_ids = props.menus.map((m) => m.id);
    form.permission_ids = props.permissions.map((p) => p.id);
  }
}

async function submit() {
  error.value = '';
  submitting.value = true;
  try {
    if (editingId.value) {
      await apiFetch(`/api/management/roles/${editingId.value}`, {
        method: 'PATCH',
        body: JSON.stringify(form),
      });
      emit('saved', 'Role & hak akses diperbarui.');
    } else {
      await apiFetch('/api/management/roles', {
        method: 'POST',
        body: JSON.stringify(form),
      });
      emit('saved', 'Role baru berhasil dibuat.');
    }
    groupPopup.value = null;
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
    :title="editingId ? `Konfigurasi Hak Akses: ${form.name}` : 'Buat Role Akses Baru'"
    subtitle="Klik masing-masing bagian untuk mengisi identitas peran atau mengatur akses menu & permission."
    :submit-label="editingId ? 'Simpan Perubahan Otoritas' : 'Simpan & Aktifkan Role'"
    :loading="submitting"
    :error="error"
    @close="groupPopup = null; emit('close')"
    @submit="submit"
  >
    <AppGroupField
      title="1. Identitas Peran"
      badge="Wajib"
      :has-data="Boolean(form.name)"
      :items="[
        { label: 'Nama Role', value: form.name || '-' },
        { label: 'Slug', value: form.slug || '(otomatis)' },
        { label: 'Deskripsi', value: form.description || '-' },
        { label: 'Status', value: form.is_active ? 'Aktif' : 'Nonaktif' },
      ]"
      @open="groupPopup = 'identity'"
    />

    <AppGroupField
      title="2. Struktur Navigasi & Permission Aksi"
      :badge="`${form.menu_ids.length} menu · ${form.permission_ids.length} izin`"
      :has-data="form.menu_ids.length > 0 || form.permission_ids.length > 0"
      :items="[
        { label: 'Menu Diizinkan', value: `${form.menu_ids.length} dari ${menus.length} menu` },
        { label: 'Permission Aksi', value: `${form.permission_ids.length} dari ${permissions.length} izin` },
      ]"
      @open="groupPopup = 'access'"
    />
  </AppFormModal>

  <AppFormModal
    :open="Boolean(groupPopup)"
    nested
    show-back
    :wide="groupPopup === 'access'"
    :title="groupPopup === 'identity' ? '1. Identitas Peran' : '2. Struktur Navigasi & Permission Aksi'"
    submit-label="Simpan Bagian"
    cancel-label="Kembali"
    @back="groupPopup = null"
    @close="groupPopup = null"
    @submit="groupPopup = null"
  >
    <div v-if="groupPopup === 'identity'" class="form-stack">
      <AppTextField v-model.trim="form.name" label="Nama Role *" placeholder="Contoh: Kepala Poli" required />
      <AppTextField v-if="!editingId" v-model.trim="form.slug" label="Slug Role (Opsional)" placeholder="mis: kepala_poli" />
      <AppTextField v-model.trim="form.description" label="Deskripsi" placeholder="Ringkasan tanggung jawab role" />
      <AppCheckbox v-model="form.is_active" label="Role Aktif" />
    </div>

    <div v-else-if="groupPopup === 'access'" class="checkbox-grid">
      <div class="checkbox-grid-head">
        <span class="checkbox-grid-title">Ceklis Menu &amp; Permission per Modul</span>
        <div class="checkbox-grid-meta">
          <span class="checkbox-grid-count">{{ form.menu_ids.length }}/{{ menus.length }} menu</span>
          <button type="button" class="checkbox-grid-toggle" @click="toggleAllMenusAndPerms">
            {{
              form.menu_ids.length === menus.length && form.permission_ids.length === permissions.length
                ? 'Kosongkan Semua'
                : 'Pilih Semua'
            }}
          </button>
        </div>
      </div>

      <div class="role-access-tree">
        <div v-for="root in menuHierarchy" :key="root.id" class="role-access-group">
          <label class="role-access-head">
            <input
              type="checkbox"
              :checked="form.menu_ids.includes(root.id)"
              @change="toggleId(form.menu_ids, root.id)"
            />
            <strong>{{ root.label }}</strong>
            <code>{{ root.to }}</code>
          </label>

          <div v-if="(permissionsByMenuId.get(root.id) || []).length > 0" class="role-access-perms">
            <label
              v-for="perm in permissionsByMenuId.get(root.id) || []"
              :key="perm.id"
              class="role-perm-pill"
              :title="perm.description"
            >
              <input
                type="checkbox"
                :checked="form.permission_ids.includes(perm.id)"
                @change="toggleId(form.permission_ids, perm.id)"
              />
              <span class="mono">{{ perm.slug }}</span>
            </label>
          </div>

          <div v-if="root.children.length > 0" class="role-access-children">
            <div v-for="child in root.children" :key="child.id" class="role-access-child">
              <label class="role-access-child-head">
                <input
                  type="checkbox"
                  :checked="form.menu_ids.includes(child.id)"
                  @change="toggleId(form.menu_ids, child.id)"
                />
                <ChevronRight :size="13" style="color:var(--ink-muted)" />
                <span>{{ child.label }}</span>
                <code>{{ child.to }}</code>
              </label>

              <div v-if="(permissionsByMenuId.get(child.id) || []).length > 0" class="role-access-perms">
                <label
                  v-for="sPerm in permissionsByMenuId.get(child.id) || []"
                  :key="sPerm.id"
                  class="role-perm-pill"
                  :title="sPerm.description"
                >
                  <input
                    type="checkbox"
                    :checked="form.permission_ids.includes(sPerm.id)"
                    @change="toggleId(form.permission_ids, sPerm.id)"
                  />
                  <span class="mono">{{ sPerm.slug }}</span>
                </label>
              </div>
            </div>
          </div>
        </div>

        <div v-if="orphanPermissions.length > 0" class="role-access-group">
          <div class="role-access-head">
            <strong>Permission Umum Sistem</strong>
          </div>
          <div class="role-access-perms">
            <label
              v-for="perm in orphanPermissions"
              :key="perm.id"
              class="role-perm-pill"
              :title="perm.description"
            >
              <input
                type="checkbox"
                :checked="form.permission_ids.includes(perm.id)"
                @change="toggleId(form.permission_ids, perm.id)"
              />
              <span class="mono">{{ perm.slug }}</span>
            </label>
          </div>
        </div>
      </div>
    </div>
  </AppFormModal>
</template>
