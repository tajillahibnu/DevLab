<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { AppFormModal, AppFormSection, AppCheckbox, AppSelect, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  menu: any | null;
  menus: any[];
  roles: any[];
  componentKeys: string[];
  icons: string[];
  tones: string[];
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', message: string): void;
}>();

const submitting = ref(false);
const error = ref('');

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

watch(
  () => [props.open, props.menu] as const,
  ([isOpen, menu]) => {
    if (!isOpen) return;
    error.value = '';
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
      form.parent_id = null;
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

async function submit() {
  error.value = '';
  submitting.value = true;
  const payload = { ...form, component_key: form.component_key || null };
  try {
    if (editingId.value) {
      await apiFetch(`/api/management/menus/${editingId.value}`, { method: 'PATCH', body: JSON.stringify(payload) });
      emit('saved', 'Menu & direktori diperbarui.');
    } else {
      await apiFetch('/api/management/menus', { method: 'POST', body: JSON.stringify(payload) });
      emit('saved', 'Menu baru ditambahkan.');
    }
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
    :title="editingId ? 'Edit Menu / Kategori' : 'Tambah Menu / Kategori'"
    subtitle="Atur hierarki direktori, target modul, serta hak akses role."
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Identitas & Routing Menu">
      <AppTextField v-model.trim="form.label" label="Nama Menu / Kategori *" placeholder="Contoh: Monitoring Klien" required />
      <AppSelect v-model="form.menu_type" label="Tipe Node" :options="menuTypeOptions" />
      <AppTextField v-model.trim="form.subtitle" label="Subjudul (Opsional)" placeholder="Keterangan singkat" />
      <AppTextField v-model.trim="form.to" label="Route Path *" placeholder="/clients" required />
      <AppSelect v-model="form.component_key" label="Target Modul Fitur" :options="componentOptions" />
      <AppSelect v-model="form.parent_id" label="Parent Kategori / Folder" :options="parentOptions" clearable />
      <AppTextField v-model.number="form.order_num" type="number" label="Urutan Tampil *" required />
    </AppFormSection>

    <AppFormSection title="2. Tampilan & Hak Akses Role">
      <AppSelect v-model="form.icon" label="Ikon Sidebar" :options="iconOptions" />
      <AppSelect v-model="form.tone" label="Warna Pastel Ikon" :options="toneOptions" />
      <AppCheckbox v-model="form.is_active" label="Menu Aktif" />
      <div class="checkbox-grid">
        <strong style="font-size:12px;color:var(--ink-secondary)">Role yang Diizinkan:</strong>
        <div class="checkbox-grid-items">
          <label v-for="r in roles" :key="r.id" class="check-chip">
            <input type="checkbox" :checked="form.role_ids.includes(r.id)" @change="toggleRoleId(r.id)" />
            <span>{{ r.name }}</span>
          </label>
        </div>
      </div>
    </AppFormSection>
  </AppFormModal>
</template>
