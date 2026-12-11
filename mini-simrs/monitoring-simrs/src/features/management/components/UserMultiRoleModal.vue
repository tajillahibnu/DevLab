<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { AppFormModal, AppSelect } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  user: any | null;
  roles: any[];
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', message: string): void;
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  role_ids: [] as number[],
  primary_role_id: null as number | null,
});

watch(
  () => [props.open, props.user] as const,
  ([isOpen, user]) => {
    if (!isOpen || !user) return;
    error.value = '';
    form.role_ids = [...(user.role_ids || [])];
    form.primary_role_id = user.primary_role_id ?? user.role_ids?.[0] ?? null;
  },
  { immediate: true },
);

function toggleRoleId(id: number) {
  const idx = form.role_ids.indexOf(id);
  if (idx >= 0) form.role_ids.splice(idx, 1);
  else form.role_ids.push(id);
}

async function submit() {
  if (!props.user) return;
  error.value = '';
  submitting.value = true;
  try {
    await apiFetch(`/api/management/users/${props.user.id}/roles`, { method: 'POST', body: JSON.stringify(form) });
    emit('saved', `Multi-role untuk ${props.user.name} diperbarui.`);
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
    :title="`Multi-Role: ${user?.name || ''}`"
    subtitle="Pilih daftar role yang dimiliki operator dan role utama bawaan."
    submit-label="Simpan Multi-Role"
    :loading="submitting"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <div class="checkbox-grid">
      <strong style="font-size:12px;color:var(--ink-secondary)">Pilih Role Operator:</strong>
      <div class="checkbox-grid-items">
        <label v-for="r in roles" :key="r.id" class="check-chip">
          <input type="checkbox" :checked="form.role_ids.includes(r.id)" @change="toggleRoleId(r.id)" />
          <span>{{ r.name }}</span>
        </label>
      </div>
    </div>
    <AppSelect
      v-model="form.primary_role_id"
      label="Role Utama Default"
      :options="roles.filter((r) => form.role_ids.includes(r.id)).map((r) => ({ value: r.id, label: r.name }))"
    />
  </AppFormModal>
</template>
