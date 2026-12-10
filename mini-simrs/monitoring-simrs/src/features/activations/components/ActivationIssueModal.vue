<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { AppFormModal, HisGroupField, HisSelect, HisTextArea } from '@/components/ui';
import { apiFetch } from '@/lib/api';

const props = defineProps<{
  open: boolean;
  verifiedOrders: any[];
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'issued', payload: { message: string; output: { activation: any; claim_token: string | null } }): void;
}>();

const submitting = ref(false);
const error = ref('');

const form = reactive({
  order_id: '' as string | number,
  channel: 'offline_secret' as 'offline_secret' | 'online_link',
  request_code_raw: '',
  remaining_balance_handling_note: '',
});

const selectedOrder = computed(() => props.verifiedOrders.find((o) => o.id === Number(form.order_id)) || null);
const requiresBalanceNote = computed(() => (selectedOrder.value?.installation?.current_balance || 0) > 0);

function syncChannelDefault() {
  if (selectedOrder.value?.installation?.connectivity_mode === 'offline') {
    form.channel = 'offline_secret';
  }
}

watch(
  () => [props.open, props.verifiedOrders] as const,
  ([isOpen, orders]) => {
    if (isOpen) {
      error.value = '';
      if (!form.order_id && orders.length) {
        form.order_id = orders[0].id;
        syncChannelDefault();
      }
    }
  },
  { immediate: true },
);

async function submit() {
  error.value = '';
  if (requiresBalanceNote.value && !form.remaining_balance_handling_note.trim()) {
    error.value = 'Catatan penanganan saldo sisa wajib diisi.';
    return;
  }
  submitting.value = true;
  try {
    const res = await apiFetch<{ activation: any; claim_token: string | null }>('/api/activations/issue', {
      method: 'POST',
      body: JSON.stringify({
        order_id: Number(form.order_id),
        channel: form.channel,
        request_code_raw: form.request_code_raw || null,
        remaining_balance_handling_note: form.remaining_balance_handling_note || null,
      }),
    });
    form.request_code_raw = '';
    form.remaining_balance_handling_note = '';
    emit('issued', {
      message: `Aktivasi ${res.activation.activation_code} berhasil diterbitkan.`,
      output: res,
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
    title="Terbitkan Aktivasi ES256"
    submit-label="Generate Aktivasi ES256"
    :loading="submitting"
    :submit-disabled="!verifiedOrders.length"
    :error="error"
    @close="emit('close')"
    @submit="submit"
  >
    <HisGroupField
      title="1. Order Terverifikasi & Jalur Aktivasi"
      badge="Wajib"
      initial-mode="edit"
      :items="[
        { label: 'Order', value: selectedOrder ? `${selectedOrder.order_number} · ${selectedOrder.organization?.name}` : 'Belum dipilih' },
        { label: 'Jalur Aktivasi', value: form.channel === 'offline_secret' ? 'Secret Data Offline (.lic)' : 'Link / Token Claim Online' },
      ]"
    >
      <HisSelect
        v-model="form.order_id"
        label="Order Terverifikasi"
        placeholder="Belum ada order terverifikasi"
        searchable
        :options="verifiedOrders.map((ord) => ({ value: ord.id, label: `${ord.order_number} · ${ord.organization?.name}`, subtitle: `${ord.installation?.name} (${ord.installation?.connectivity_mode}) — ${ord.package?.name}` }))"
        @select="syncChannelDefault"
      />
      <HisSelect
        v-model="form.channel"
        label="Jalur Aktivasi"
        :options="[
          { value: 'offline_secret', label: 'Secret Data Offline', subtitle: 'Copy payload / File .lic' },
          { value: 'online_link', label: 'Link / Token Claim Online', subtitle: 'Sinkronisasi internet', disabled: selectedOrder?.installation?.connectivity_mode === 'offline' },
        ]"
      />
    </HisGroupField>

    <HisGroupField
      title="2. Request Code & Penanganan Saldo Sisa"
      :badge="requiresBalanceNote ? 'Wajib' : undefined"
      :initial-mode="requiresBalanceNote ? 'edit' : 'view'"
      :items="[
        { label: 'Request Code', value: form.request_code_raw ? `${form.request_code_raw.slice(0, 32)}...` : '-' },
        { label: 'Catatan Saldo Sisa', value: form.remaining_balance_handling_note || '-' },
      ]"
    >
      <HisTextArea
        v-model.trim="form.request_code_raw"
        label="Request Code dari simrs-client (Opsional)"
        placeholder="Tempel request code Base64URL/JSON dari server RS jika ada"
        :rows="2"
      />
      <div>
        <span v-if="requiresBalanceNote" class="req-badge" style="margin-left:0;margin-bottom:4px;display:inline-block">
          WAJIB — Sisa saldo saat ini: {{ selectedOrder?.installation?.current_balance }}
        </span>
        <HisTextArea
          v-model.trim="form.remaining_balance_handling_note"
          label="Catatan Penanganan Saldo Sisa"
          placeholder="Contoh: Sisa saldo dihapus & diselesaikan manual via potongan invoice / kompensasi finance."
          :rows="2"
          :required="requiresBalanceNote"
        />
      </div>
    </HisGroupField>
  </AppFormModal>
</template>
