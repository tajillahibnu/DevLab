<script setup lang="ts">
import { ref, watch } from 'vue';
import { AppFormModal, AppTextField } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  activation: any | null;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'revoked', message: string): void;
}>();

const reason = ref('');
const submitting = ref(false);
const error = ref('');

watch(
  () => props.activation,
  (act) => {
    if (act) {
      reason.value = '';
      error.value = '';
    }
  },
);

async function submit() {
  if (!props.activation || !reason.value.trim()) return;
  error.value = '';
  submitting.value = true;
  try {
    await apiFetch(`/api/activations/${props.activation.id}/revoke`, {
      method: 'POST',
      body: JSON.stringify({ reason: reason.value.trim() }),
    });
    emit('revoked', `Aktivasi ${props.activation.activation_code} dicabut.`);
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
    :open="Boolean(activation)"
    :title="`Cabut Aktivasi ${activation?.activation_code || ''}`"
    subtitle="Pencabutan bersifat permanen dan tercatat dalam audit log."
    submit-label="Konfirmasi Cabut"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <AppTextField
      v-model.trim="reason"
      label="Alasan Pencabutan *"
      placeholder="Contoh: Pergantian server / refund order"
      required
    />
  </AppFormModal>
</template>
