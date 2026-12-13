<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { AppFormModal, AppFormSection, AppSelect, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  organizations: any[];
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', payload: { message: string; rotatedToken: { uid: string; token: string } | null }): void;
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  organization_id: '' as string | number,
  name: '',
  connectivity_mode: 'offline' as 'offline' | 'online',
  hardware_notes: '',
});

watch(
  () => [props.open, props.organizations] as const,
  ([isOpen, orgs]) => {
    if (isOpen) {
      error.value = '';
      if (!form.organization_id && orgs.length) {
        form.organization_id = orgs[0].id;
      }
    }
  },
  { immediate: true },
);

async function submit() {
  error.value = '';
  if (!form.name.trim()) {
    error.value = 'Nama Server / Unit wajib diisi.';
    return;
  }
  submitting.value = true;
  try {
    const res = await apiFetch<{ installation: any; plain_api_token?: string | null; api_token?: string | null }>('/api/installations', {
      method: 'POST',
      body: JSON.stringify({ ...form, organization_id: Number(form.organization_id) }),
    });
    const token = res.plain_api_token || res.api_token || null;
    form.name = '';
    form.hardware_notes = '';
    emit('saved', {
      message: 'Instalasi sekolah berhasil didaftarkan.',
      rotatedToken: token ? { uid: res.installation.installation_uid, token } : null,
    });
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
    title="Daftarkan Instalasi Server Sekolah"
    submit-label="Daftarkan Instalasi"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppFormSection title="1. Sekolah & Nama Server">
      <AppSelect
        v-model="form.organization_id"
        label="Sekolah / Yayasan"
        searchable
        :options="organizations.map((org) => ({ value: org.id, label: `${org.name} (${org.code})` }))"
      />
      <AppTextField v-model.trim="form.name" label="Nama Server / Unit *" placeholder="Server Utama TU LAN" required />
    </AppFormSection>

    <AppFormSection title="2. Konektivitas & Spesifikasi Hardware">
      <AppSelect
        v-model="form.connectivity_mode"
        label="Mode Konektivitas"
        :options="[
          { value: 'offline', label: 'Offline LAN', subtitle: 'Hanya kontrak masa berlaku' },
          { value: 'online', label: 'Online Internet', subtitle: 'Saldo kuota & kontrak' },
        ]"
      />
      <AppTextField v-model.trim="form.hardware_notes" label="Catatan Hardware" placeholder="Spec server, kiosk anjungan, printer" />
    </AppFormSection>
  </AppFormModal>
</template>
