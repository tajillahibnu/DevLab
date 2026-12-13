<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { AppFormModal, AppFormSection, AppCheckbox, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  role: any | null;
  menus: any[];
  permissions: any[];
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', message: string): void;
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  name: '',
  slug: '',
  description: '',
  is_active: true,
  menu_ids: [] as number[],
  permission_ids: [] as number[],
});

const editingId = computed<number | null>(() => props.role?.id ?? null);

watch(
  () => [props.open, props.role] as const,
  ([isOpen, role]) => {
    if (!isOpen) return;
    error.value = '';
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

async function submit() {
  error.value = '';
  submitting.value = true;
  try {
    if (editingId.value) {
      await apiFetch(`/api/management/roles/${editingId.value}`, { method: 'PATCH', body: JSON.stringify(form) });
      emit('saved', 'Role & hak akses diperbarui.');
    } else {
      await apiFetch('/api/management/roles', { method: 'POST', body: JSON.stringify(form) });
      emit('saved', 'Role baru berhasil dibuat.');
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
    :title="editingId ? `Atur Role: ${form.name}` : 'Tambah Role'"
    subtitle="Tentukan menu dan permission action untuk role ini."
    submit-label="Simpan Role"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Identitas Peran">
      <AppTextField v-model.trim="form.name" label="Nama Role *" placeholder="Contoh: Operator" required />
      <AppTextField v-if="!editingId" v-model.trim="form.slug" label="Slug Role (Opsional)" placeholder="mis: operator" />
      <AppTextField v-model.trim="form.description" label="Deskripsi" placeholder="Ringkasan tanggung jawab role" />
      <AppCheckbox v-model="form.is_active" label="Role Aktif" />
    </AppFormSection>

    <AppFormSection title="2. Menu & Permission Action">
      <div class="checkbox-grid">
        <strong style="font-size:12px;color:var(--ink-secondary)">Menu yang Diizinkan:</strong>
        <div class="checkbox-grid-items">
          <label v-for="m in menus" :key="m.id" class="check-chip">
            <input type="checkbox" :checked="form.menu_ids.includes(m.id)" @change="toggleId(form.menu_ids, m.id)" />
            <span>{{ m.label }}</span>
          </label>
        </div>
      </div>

      <div class="checkbox-grid">
        <strong style="font-size:12px;color:var(--ink-secondary)">Permission Action:</strong>
        <div class="checkbox-grid-items">
          <label v-for="p in permissions" :key="p.id" class="check-chip" :title="p.description">
            <input type="checkbox" :checked="form.permission_ids.includes(p.id)" @change="toggleId(form.permission_ids, p.id)" />
            <span class="mono">{{ p.slug }}</span>
          </label>
        </div>
      </div>
    </AppFormSection>
  </AppFormModal>
</template>
