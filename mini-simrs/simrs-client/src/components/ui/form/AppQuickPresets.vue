<script setup lang="ts">
export interface QuickPresetItem {
  id: string;
  label: string;
}

withDefaults(
  defineProps<{
    label?: string;
    items: QuickPresetItem[];
    activeId?: string;
  }>(),
  {
    label: 'Isi Cepat:',
    activeId: '',
  },
);

const emit = defineEmits<{
  select: [item: QuickPresetItem];
}>();
</script>

<template>
  <div class="his-quick-bar">
    <span class="his-quick-label">⚡ {{ label }}</span>
    <div class="his-quick-chips">
      <button
        v-for="item in items"
        :key="item.id"
        type="button"
        class="his-quick-chip"
        :class="{ 'is-active': activeId === item.id }"
        @click="emit('select', item)"
      >
        {{ item.label }}
      </button>
    </div>
  </div>
</template>
