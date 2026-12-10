<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { AppFormModal, HisGroupField, HisSelect, HisTextField } from '@/components/ui';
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
    const res = await apiFetch<{ installation: any; api_token: string | null }>('/api/installations', {
      method: 'POST',
      body: JSON.stringify({ ...form, organization_id: Number(form.organization_id) }),
    });
    form.name = '';
    form.hardware_notes = '';
    emit('saved', {
      message: 'Instalasi baru berhasil didaftarkan.',
      rotatedToken: res.api_token ? { uid: res.installation.installation_uid, token: res.api_token } : null,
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
    title="Daftarkan Instalasi Server Klien"
    submit-label="Daftarkan Instalasi"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <HisGroupField
      title="1. Klinik / RS & Nama Server"
      badge="Wajib"
      initial-mode="edit"
      :items="[
        { label: 'Klinik / RS', value: organizations.find((o) => o.id === form.organization_id)?.name || '-' },
        { label: 'Nama Server / Unit', value: form.name || '-' },
      ]"
    >
      <HisSelect
        v-model="form.organization_id"
        label="Klinik / RS"
        searchable
        :options="organizations.map((org) => ({ value: org.id, label: `${org.name} (${org.code})` }))"
      />
      <HisTextField v-model.trim="form.name" label="Nama Server / Unit *" placeholder="Server Utama LAN" required />
    </HisGroupField>

    <HisGroupField
      title="2. Konektivitas & Spesifikasi Hardware"
      initial-mode="view"
      :items="[
        { label: 'Mode Konektivitas', value: form.connectivity_mode === 'offline' ? 'Offline LAN' : 'Online Internet' },
        { label: 'Catatan Hardware', value: form.hardware_notes || '-' },
      ]"
    >
      <HisSelect
        v-model="form.connectivity_mode"
        label="Mode Konektivitas"
        :options="[
          { value: 'offline', label: 'Offline LAN', subtitle: 'Hanya kontrak masa berlaku' },
          { value: 'online', label: 'Online Internet', subtitle: 'Saldo kunjungan & kontrak' },
        ]"
      />
      <HisTextField v-model.trim="form.hardware_notes" label="Catatan Hardware" placeholder="Spec server, kiosk, printer" />
    </HisGroupField>
  </AppFormModal>
</template>
