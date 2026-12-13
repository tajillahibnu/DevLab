<script setup lang="ts">
import { Check, X } from 'lucide-vue-next';

const model = defineModel<boolean>({ default: false });

const props = withDefaults(
  defineProps<{
    label?: string;
    shape?: 'circle' | 'square';
    variant?: 'primary' | 'destructive';
    disabled?: boolean;
  }>(),
  {
    shape: 'circle',
    variant: 'primary',
    disabled: false,
  },
);

function toggle() {
  if (props.disabled) return;
  model.value = !model.value;
}
</script>

<template>
  <label class="his-check-row" :class="{ disabled }" @click.prevent="toggle">
    <span
      class="his-check-box"
      role="checkbox"
      :aria-checked="model"
      tabindex="0"
      :class="[shape, variant, model ? 'checked' : '']"
      @keydown.space.prevent="toggle"
      @keydown.enter.prevent="toggle"
    >
      <X v-if="model && variant === 'destructive'" :size="12" :stroke-width="3" />
      <Check v-else-if="model" :size="12" :stroke-width="3" />
    </span>
    <span><slot>{{ label }}</slot></span>
  </label>
</template>
