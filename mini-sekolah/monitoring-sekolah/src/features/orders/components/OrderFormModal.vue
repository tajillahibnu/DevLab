<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { AppFormModal, AppFormSection, AppSelect, AppTextField } from '@/components/ui';
import { apiFetch, formatIdr } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  installations: any[];
  packages: any[];
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', message: string): void;
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  installation_id: '' as string | number,
  package_id: '' as string | number,
  payment_reference: '',
  payment_notes: '',
});

watch(
  () => [props.open, props.installations, props.packages] as const,
  ([isOpen, insts, pkgs]) => {
    if (isOpen) {
      error.value = '';
      if (!form.installation_id && insts.length) {
        form.installation_id = insts[0].id;
      }
      if (!form.package_id && pkgs.length) {
        form.package_id = pkgs[0].id;
      }
    }
  },
  { immediate: true },
);

async function submit() {
  error.value = '';
  submitting.value = true;
  try {
    await apiFetch('/api/orders', {
      method: 'POST',
      body: JSON.stringify({
        ...form,
        installation_id: Number(form.installation_id),
        package_id: Number(form.package_id),
      }),
    });
    form.payment_reference = '';
    form.payment_notes = '';
    emit('saved', 'Order berhasil dibuat (menunggu verifikasi pembayaran).');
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
    title="Buat Order Paket"
    subtitle="Pilih instalasi klien dan paket layanan yang akan dipesan."
    submit-label="Buat Order"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Instalasi & Paket Layanan">
      <AppSelect
        v-model="form.installation_id"
        label="Instalasi Klien"
        searchable
        :options="installations.map((inst) => ({ value: inst.id, label: `${inst.organization?.name} · ${inst.name}`, subtitle: inst.connectivity_mode }))"
      />
      <AppSelect
        v-model="form.package_id"
        label="Paket Layanan"
        searchable
        :options="packages.map((pkg) => ({ value: pkg.id, label: `${pkg.code} — ${pkg.name}`, subtitle: formatIdr(pkg.price_idr) }))"
      />
    </AppFormSection>

    <AppFormSection title="2. Bukti & Catatan Pembayaran">
      <AppTextField v-model.trim="form.payment_reference" label="Referensi Pembayaran" placeholder="No. Bukti Transfer / VA" />
      <AppTextField v-model.trim="form.payment_notes" label="Catatan Pembayaran" placeholder="Keterangan transfer" />
    </AppFormSection>
  </AppFormModal>
</template>
