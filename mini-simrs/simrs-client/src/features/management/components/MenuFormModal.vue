<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { AppFormModal, AppCheckbox, AppGroupField, AppSelect, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  menu: any | null;
  presetParentId?: number | null;
  menus: any[];
  roles: any[];
  componentKeys: string[];
  icons: string[];
  tones: string[];
}>();

const emit = defineEmits<{
  close: [];
  saved: [message: string];
}>();

const submitting = ref(false);
const error = ref('');
const groupPopup = ref<'identity' | 'routing' | 'appearance' | 'roles' | null>(null);

const form = reactive({
  label: '',
  menu_type: 'item' as 'category' | 'folder' | 'item',
  subtitle: '',
  icon: 'Folder',
  tone: 'blue',
  to: '/',
  parent_id: null as number | null,
  order_num: 10,
  component_key: '' as string | null,
  is_active: true,
  role_ids: [] as number[],
});

const editingId = computed<number | null>(() => props.menu?.id ?? null);

const parentOptions = computed(() =>
  props.menus
    .filter((m) => m.id !== editingId.value)
    .map((m) => ({ value: m.id, label: `${m.label} (${m.to})` })),
);

const menuTypeOptions = [
  { value: 'item', label: 'Item Menu Halaman' },
  { value: 'category', label: 'Kategori / Section Header' },
  { value: 'folder', label: 'Folder / Sub-menu' },
];

const componentOptions = computed(() => [
  { value: '', label: '— Folder / Kategori (Tanpa Halaman) —' },
  ...props.componentKeys.map((k) => ({ value: k, label: k })),
]);

const iconOptions = computed(() => props.icons.map((i) => ({ value: i, label: i })));
const toneOptions = computed(() => props.tones.map((t) => ({ value: t, label: t })));

const parentLabel = computed(
  () => props.menus.find((m) => m.id === form.parent_id)?.label || 'Root (Menu Utama)',
);

const selectedRoleNames = computed(() => {
  if (form.role_ids.length === 0) return 'Belum dipilih';
  if (props.roles.length > 0 && form.role_ids.length === props.roles.length) {
    return `Semua Role (${props.roles.length})`;
  }
  const names = props.roles.filter((r) => form.role_ids.includes(r.id)).map((r) => r.name);
  return names.length <= 2 ? names.join(', ') : `${names.slice(0, 2).join(', ')} (+${names.length - 2})`;
});

const popupTitle = computed(() => {
  if (groupPopup.value === 'identity') return '1. Identitas & Tipe Menu';
  if (groupPopup.value === 'routing') return '2. Routing & Struktur Direktori';
  if (groupPopup.value === 'appearance') return '3. Tampilan Sidebar';
  return '4. Hak Akses Role';
});

watch(
  () => [props.open, props.menu, props.presetParentId] as const,
  ([isOpen, menu, presetParentId]) => {
    if (!isOpen) {
      groupPopup.value = null;
      return;
    }
    error.value = '';
    groupPopup.value = null;
    if (menu) {
      form.label = menu.label;
      form.menu_type = menu.menu_type || 'item';
      form.subtitle = menu.subtitle || '';
      form.icon = menu.icon || 'Folder';
      form.tone = menu.tone || 'blue';
      form.to = menu.to;
      form.parent_id = menu.parent_id ?? null;
      form.order_num = menu.order_num ?? 0;
      form.component_key = menu.component_key || '';
      form.is_active = Boolean(menu.is_active);
      form.role_ids = [...(menu.role_ids || [])];
    } else {
      form.label = '';
      form.menu_type = 'item';
      form.subtitle = '';
      form.icon = 'Folder';
      form.tone = 'blue';
      form.to = '/';
      form.parent_id = presetParentId ?? null;
      form.order_num = (props.menus.length + 1) * 10;
      form.component_key = '';
      form.is_active = true;
      form.role_ids = [];
    }
  },
  { immediate: true },
);

function toggleRoleId(id: number) {
  const idx = form.role_ids.indexOf(id);
  if (idx >= 0) form.role_ids.splice(idx, 1);
  else form.role_ids.push(id);
}

function toggleAllRoles() {
  if (form.role_ids.length === props.roles.length) {
    form.role_ids = [];
  } else {
    form.role_ids = props.roles.map((r) => r.id);
  }
}

async function submit() {
  error.value = '';
  submitting.value = true;
  const payload = { ...form, component_key: form.component_key || null };
  try {
    if (editingId.value) {
      await apiFetch(`/api/management/menus/${editingId.value}`, {
        method: 'PATCH',
        body: JSON.stringify(payload),
      });
      emit('saved', 'Menu & direktori diperbarui.');
    } else {
      await apiFetch('/api/management/menus', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      emit('saved', 'Menu baru ditambahkan.');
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
    :title="editingId ? 'Edit Menu / Direktori' : 'Tambah Menu / Direktori'"
    subtitle="Klik masing-masing bagian untuk mengisi atau mengubah data."
    :submit-label="editingId ? 'Simpan Perubahan' : 'Simpan Menu'"
    :loading="submitting"
    :error="error"
    @close="groupPopup = null; emit('close')"
    @submit="submit"
  >
    <AppGroupField
      title="1. Identitas & Tipe Menu"
      badge="Wajib"
      :has-data="Boolean(form.label)"
      :items="[
        { label: 'Nama Menu', value: form.label || '-' },
        { label: 'Tipe Node', value: form.menu_type },
        { label: 'Subjudul', value: form.subtitle || '-' },
        { label: 'Status', value: form.is_active ? 'Aktif' : 'Nonaktif' },
      ]"
      @open="groupPopup = 'identity'"
    />

    <AppGroupField
      title="2. Routing & Struktur Direktori"
      badge="Wajib"
      :has-data="Boolean(form.to)"
      :items="[
        { label: 'Route Path', value: form.to || '-' },
        { label: 'Target Modul', value: form.component_key || 'Folder / Grup' },
        { label: 'Parent Direktori', value: parentLabel },
        { label: 'Urutan Tampil', value: form.order_num },
      ]"
      @open="groupPopup = 'routing'"
    />

    <AppGroupField
      title="3. Tampilan Sidebar"
      :has-data="Boolean(form.icon)"
      :items="[
        { label: 'Ikon Sidebar', value: form.icon },
        { label: 'Warna Pastel', value: form.tone },
      ]"
      @open="groupPopup = 'appearance'"
    />

    <AppGroupField
      title="4. Hak Akses Role"
      :badge="`${form.role_ids.length} role`"
      :has-data="form.role_ids.length > 0"
      :items="[
        { label: 'Role Diizinkan', value: selectedRoleNames },
      ]"
      @open="groupPopup = 'roles'"
    />
  </AppFormModal>

  <AppFormModal
    :open="Boolean(groupPopup)"
    nested
    show-back
    :title="popupTitle"
    submit-label="Simpan Bagian"
    cancel-label="Kembali"
    @back="groupPopup = null"
    @close="groupPopup = null"
    @submit="groupPopup = null"
  >
    <div v-if="groupPopup === 'identity'" class="form-stack">
      <AppTextField v-model.trim="form.label" label="Nama Menu / Kategori *" placeholder="Contoh: Pelayanan Klinis" required />
      <AppSelect v-model="form.menu_type" label="Tipe Node" :options="menuTypeOptions" />
      <AppTextField v-model.trim="form.subtitle" label="Subjudul (Opsional)" placeholder="Keterangan singkat" />
      <AppCheckbox v-model="form.is_active" label="Menu Aktif Ditampilkan" />
    </div>

    <div v-else-if="groupPopup === 'routing'" class="form-stack">
      <AppTextField v-model.trim="form.to" label="Route Path *" placeholder="/rawat-jalan atau #folder" required />
      <AppSelect v-model="form.component_key" label="Target Modul Fitur" :options="componentOptions" />
      <AppSelect v-model="form.parent_id" label="Parent Direktori (Opsional)" :options="parentOptions" clearable />
      <AppTextField v-model.number="form.order_num" type="number" label="Urutan Tampil *" required />
    </div>

    <div v-else-if="groupPopup === 'appearance'" class="form-stack">
      <AppSelect v-model="form.icon" label="Ikon Sidebar" :options="iconOptions" />
      <AppSelect v-model="form.tone" label="Warna Pastel Ikon" :options="toneOptions" />
    </div>

    <div v-else-if="groupPopup === 'roles'" class="checkbox-grid">
      <div class="checkbox-grid-head">
        <span class="checkbox-grid-title">Role yang Dapat Mengakses</span>
        <div class="checkbox-grid-meta">
          <span class="checkbox-grid-count">{{ form.role_ids.length }}/{{ roles.length }}</span>
          <button type="button" class="checkbox-grid-toggle" @click="toggleAllRoles">
            {{ form.role_ids.length === roles.length ? 'Kosongkan' : 'Pilih Semua' }}
          </button>
        </div>
      </div>
      <div class="checkbox-grid-items">
        <label v-for="r in roles" :key="r.id" class="check-chip">
          <span class="check-chip-main">
            <input type="checkbox" :checked="form.role_ids.includes(r.id)" @change="toggleRoleId(r.id)" />
            <span>{{ r.name }}</span>
          </span>
          <span class="check-chip-meta">{{ form.role_ids.includes(r.id) ? 'Diizinkan' : r.slug }}</span>
        </label>
      </div>
    </div>
  </AppFormModal>
</template>
