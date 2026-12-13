<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { AppFormModal, AppFormSection, AppSelect, AppTextArea, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = withDefaults(
  defineProps<{
    open: boolean;
    nested?: boolean;
    patient?: any | null;
  }>(),
  {
    nested: false,
    patient: null,
  },
);

const emit = defineEmits<{
  close: [];
  saved: [patient: any, message: string];
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  name: '',
  nik: '',
  bpjs_number: '',
  gender: 'L' as 'L' | 'P',
  birth_date: '',
  phone: '',
  address: '',
});

function resetForm() {
  form.name = '';
  form.nik = '';
  form.bpjs_number = '';
  form.gender = 'L';
  form.birth_date = '';
  form.phone = '';
  form.address = '';
  error.value = '';
}

function syncFromProps() {
  error.value = '';
  if (props.patient) {
    form.name = props.patient.name || '';
    form.nik = props.patient.nik || '';
    form.bpjs_number = props.patient.bpjs_number || '';
    form.gender = props.patient.gender === 'P' ? 'P' : 'L';
    form.birth_date = props.patient.birth_date ? String(props.patient.birth_date).slice(0, 10) : '';
    form.phone = props.patient.phone || '';
    form.address = props.patient.address || '';
    return;
  }
  resetForm();
}

watch(
  () => [props.open, props.patient] as const,
  ([isOpen]) => {
    if (isOpen) {
      syncFromProps();
    }
  },
);

async function submit() {
  error.value = '';
  submitting.value = true;
  try {
    const isEdit = Boolean(props.patient?.id);
    const res = await apiFetch<{ patient: any }>(
      isEdit ? `/api/patients/${props.patient.id}` : '/api/patients',
      {
        method: isEdit ? 'PATCH' : 'POST',
        body: JSON.stringify(form),
      },
    );
    const saved = res.patient;
    const msg = isEdit
      ? `Data pasien ${saved?.name || form.name}${saved?.mrn ? ` (${saved.mrn})` : ''} berhasil diperbarui.`
      : `Pasien ${saved?.name || form.name}${saved?.mrn ? ` (${saved.mrn})` : ''} berhasil didaftarkan.`;
    resetForm();
    emit('saved', saved, msg);
    emit('close');
  } catch (err: any) {
    error.value = err.message || 'Gagal menyimpan data pasien.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <AppFormModal
    :open="open"
    :nested="nested"
    :title="patient ? `Edit Pasien: ${patient.name || ''}` : 'Registrasi Pasien Baru'"
    :subtitle="patient ? `No. RM: ${patient.mrn || '-'}` : 'Nomor Rekam Medis (No. RM) akan dibuat otomatis saat disimpan.'"
    :submit-label="patient ? 'Simpan Perubahan' : 'Simpan Pasien (Auto No. RM)'"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Identitas Pasien">
      <AppTextField
        v-model.trim="form.name"
        label="Nama Lengkap Pasien *"
        placeholder="Sesuai identitas resmi"
        required
      />
      <AppTextField
        v-model.trim="form.nik"
        label="NIK KTP (16 Digit)"
        placeholder="3201..."
        guide-text="Digunakan untuk verifikasi Kiosk & SatuSehat"
      />
      <AppTextField
        v-model.trim="form.bpjs_number"
        label="No. Kartu BPJS"
        placeholder="000..."
      />
    </AppFormSection>

    <AppFormSection title="2. Detail Profil Kelahiran & Kontak">
      <AppSelect
        v-model="form.gender"
        label="Jenis Kelamin"
        :options="[
          { value: 'L', label: 'Laki-laki' },
          { value: 'P', label: 'Perempuan' },
        ]"
      />
      <AppTextField
        v-model="form.birth_date"
        type="date"
        :date-presets="[{ label: 'Hari Ini', days: 0 }]"
        label="Tanggal Lahir"
      />
      <AppTextField
        v-model.trim="form.phone"
        type="tel"
        label="No. HP / WhatsApp"
        placeholder="0812..."
      />
      <AppTextArea
        v-model.trim="form.address"
        label="Alamat Domisili"
        placeholder="Jl. Merdeka No. ..."
        :rows="2"
      />
    </AppFormSection>
  </AppFormModal>
</template>
