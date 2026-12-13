<script setup lang="ts">
import { useId } from 'vue';
import AppModal from './AppModal.vue';

withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    subtitle?: string;
    submitLabel?: string;
    cancelLabel?: string;
    loading?: boolean;
    submitDisabled?: boolean;
    error?: string;
    wide?: boolean;
    nested?: boolean;
    showBack?: boolean;
    flushBody?: boolean;
  }>(),
  {
    subtitle: '',
    submitLabel: 'Simpan',
    cancelLabel: 'Batal',
    loading: false,
    submitDisabled: false,
    error: '',
    wide: false,
    nested: false,
    showBack: false,
    flushBody: false,
  },
);

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'back'): void;
  (e: 'submit'): void;
}>();

const formId = useId();
</script>

<template>
  <AppModal
    :open="open"
    :title="title"
    :subtitle="subtitle"
    :wide="wide"
    :nested="nested"
    :show-back="showBack"
    :flush-body="flushBody"
    @close="emit('close')"
    @back="emit('back')"
  >
    <p v-if="error" class="alert-err" role="alert">{{ error }}</p>

    <form :id="formId" class="form-stack" @submit.prevent="emit('submit')">
      <slot />
    </form>

    <template #footer>
      <slot name="footer" :form-id="formId">
        <button type="button" class="btn-secondary" :disabled="loading" @click="emit('close')">
          {{ cancelLabel }}
        </button>
        <button type="submit" :form="formId" class="btn-save" :disabled="loading || submitDisabled">
          {{ loading ? 'Menyimpan...' : submitLabel }}
        </button>
      </slot>
    </template>
  </AppModal>
</template>
