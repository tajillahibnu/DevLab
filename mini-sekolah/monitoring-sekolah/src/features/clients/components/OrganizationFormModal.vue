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
  code: '',
  npsn: '',
  name: '',
  school_level: 'sma' as 'sd' | 'smp' | 'sma' | 'smk' | 'yayasan',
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
  if (!form.code.trim() || !form.name.trim()) {
    error.value = 'Kode sekolah dan nama sekolah wajib diisi.';
    return;
  }
  submitting.value = true;
  try {
    await apiFetch('/api/organizations', {
      method: 'POST',
      body: JSON.stringify({
        ...form,
        npsn: form.npsn || null,
      }),
    });
    form.code = '';
    form.npsn = '';
    form.name = '';
    form.school_level = 'sma';
    form.email = '';
    form.phone = '';
    form.address = '';
    emit('saved', 'Sekolah / Yayasan berhasil ditambahkan.');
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
    title="Tambah Sekolah / Yayasan"
    subtitle="Kolom bertanda bintang wajib diisi sebelum disimpan."
    submit-label="Simpan Sekolah"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Identitas Sekolah / Yayasan">
      <AppTextField v-model.trim="form.code" label="Kode Sekolah *" placeholder="SCH-SMAN1" required />
      <AppTextField v-model.trim="form.npsn" label="NPSN" placeholder="20109901 (opsional)" />
      <AppTextField v-model.trim="form.name" label="Nama Sekolah / Yayasan *" placeholder="SMA Negeri 1 Harapan" required />
      <AppSelect
        v-model="form.school_level"
        label="Jenjang Pendidikan"
        :options="[
          { value: 'sd', label: 'SD / MI' },
          { value: 'smp', label: 'SMP / MTs' },
          { value: 'sma', label: 'SMA / MA' },
          { value: 'smk', label: 'SMK' },
          { value: 'yayasan', label: 'Yayasan Pendidikan' },
        ]"
      />
    </AppFormSection>

    <AppFormSection title="2. Kontak & Alamat">
      <AppTextField v-model.trim="form.email" type="email" label="Email" placeholder="tu@sekolah.sch.id" />
      <AppTextField v-model.trim="form.phone" type="tel" label="Telepon" placeholder="021-..." />
      <AppTextField v-model.trim="form.address" label="Alamat Lengkap" placeholder="Jalan, Kota, Provinsi" />
    </AppFormSection>
  </AppFormModal>
</template>
