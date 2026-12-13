<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { AppFormModal, AppFormSection, AppSelect, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  rolesMap: Record<string, { label: string; scope: string }>;
  organizations: any[];
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', message: string): void;
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  name: '',
  email: '',
  password: '',
  role: 'admin',
  organization_id: '' as string | number,
});

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) error.value = '';
  },
);

async function submit() {
  error.value = '';
  submitting.value = true;
  try {
    await apiFetch('/api/users', {
      method: 'POST',
      body: JSON.stringify({
        ...form,
        organization_id: form.role === 'client' && form.organization_id ? Number(form.organization_id) : null,
      }),
    });
    form.name = '';
    form.email = '';
    form.password = '';
    emit('saved', 'Pengguna baru berhasil ditambahkan.');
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
    title="Tambah Pengguna & Peran RBAC"
    subtitle="Kolom bertanda bintang wajib diisi."
    submit-label="Simpan Pengguna"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Identitas & Kata Sandi">
      <AppTextField v-model.trim="form.name" label="Nama Pengguna *" placeholder="Nama lengkap" required />
      <AppTextField v-model.trim="form.email" type="email" label="Email *" placeholder="nama@organisasi.id" required />
      <AppTextField
        v-model="form.password"
        type="password"
        show-password-toggle
        :clearable="false"
        minlength="8"
        label="Kata Sandi (min 8 karakter) *"
        required
      />
    </AppFormSection>

    <AppFormSection title="2. Peran RBAC & Organisasi">
      <AppSelect
        v-model="form.role"
        label="Peran (RBAC)"
        :options="Object.entries(rolesMap).map(([key, info]) => ({ value: key, label: info.label, subtitle: info.scope }))"
      />
      <AppSelect
        v-if="form.role === 'client'"
        v-model="form.organization_id"
        label="Organisasi RS/Klinik (Wajib untuk Client)"
        placeholder="Pilih Faskes"
        searchable
        :options="organizations.map((org) => ({ value: org.id, label: org.name, subtitle: org.code }))"
      />
    </AppFormSection>
  </AppFormModal>
</template>
