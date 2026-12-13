<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { AppFormModal, AppFormSection, AppSelect, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', message: string): void;
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  name: '',
  facility_type: 'klinik' as 'klinik' | 'rs',
  email: '',
  phone: '',
  address: '',
});

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      error.value = '';
    }
  },
);

async function submit() {
  error.value = '';
  submitting.value = true;
  try {
    await apiFetch('/api/organizations', { method: 'POST', body: JSON.stringify(form) });
    form.name = '';
    form.facility_type = 'klinik';
    form.email = '';
    form.phone = '';
    form.address = '';
    emit('saved', 'Faskes berhasil ditambahkan.');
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
    title="Tambah Klinik / Rumah Sakit"
    subtitle="Kolom bertanda bintang wajib diisi sebelum disimpan."
    submit-label="Simpan Faskes"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Identitas Klinik / Rumah Sakit">
      <AppTextField v-model.trim="form.name" label="Nama Faskes *" placeholder="RSUD / Klinik Pratama" required />
      <AppSelect
        v-model="form.facility_type"
        label="Tipe Faskes"
        :options="[
          { value: 'klinik', label: 'Klinik' },
          { value: 'rs', label: 'Rumah Sakit' },
        ]"
      />
    </AppFormSection>

    <AppFormSection title="2. Kontak & Alamat">
      <AppTextField v-model.trim="form.email" type="email" label="Email" placeholder="it@faskes.id" />
      <AppTextField v-model.trim="form.phone" type="tel" label="Telepon" placeholder="021-..." />
      <AppTextField v-model.trim="form.address" label="Alamat Lengkap" placeholder="Jalan, Kota, Provinsi" />
    </AppFormSection>
  </AppFormModal>
</template>
