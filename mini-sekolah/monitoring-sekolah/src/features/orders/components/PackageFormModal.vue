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
  name: '',
  billing_mode: 'monthly' as 'monthly' | 'balance',
  duration_days: 30,
  quota_amount: 500,
  price_idr: 1500000,
  description: '',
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
    await apiFetch('/api/packages', {
      method: 'POST',
      body: JSON.stringify({
        ...form,
        duration_days: form.billing_mode === 'monthly' ? Number(form.duration_days) : null,
        quota_amount: form.billing_mode === 'balance' ? Number(form.quota_amount) : null,
        price_idr: Number(form.price_idr),
      }),
    });
    form.code = '';
    form.name = '';
    form.description = '';
    emit('saved', 'Paket berhasil dibuat.');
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
    title="Tambah Master Paket"
    subtitle="Kolom bertanda bintang wajib diisi."
    submit-label="Simpan Paket"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Identitas Paket">
      <AppTextField v-model.trim="form.code" label="Kode Paket *" placeholder="MONTHLY-90D" required />
      <AppTextField v-model.trim="form.name" label="Nama Paket *" placeholder="Kontrak 90 Hari" required />
      <AppSelect
        v-model="form.billing_mode"
        label="Model Tagihan"
        :options="[
          { value: 'monthly', label: 'Kontrak Masa Berlaku', subtitle: 'Online & Offline LAN' },
          { value: 'balance', label: 'Saldo per Dokumen/Rapor', subtitle: 'Khusus Online Internet' },
        ]"
      />
    </AppFormSection>

    <AppFormSection title="2. Kuota, Harga & Keterangan">
      <AppTextField v-if="form.billing_mode === 'monthly'" v-model.number="form.duration_days" type="number" min="1" label="Durasi (Hari) *" required />
      <AppTextField v-else v-model.number="form.quota_amount" type="number" min="1" label="Kuota Rapor / Dokumen *" required />
      <AppTextField v-model.number="form.price_idr" type="number" min="0" label="Harga Paket (IDR) *" required />
      <AppTextField v-model.trim="form.description" label="Deskripsi" placeholder="Keterangan paket" />
    </AppFormSection>
  </AppFormModal>
</template>
