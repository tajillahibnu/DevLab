<script setup lang="ts">
import { computed } from 'vue';

export interface AppButtonProps {
  variant?: 'primary' | 'save' | 'secondary' | 'pastel' | 'danger' | 'danger-solid' | 'ghost';
  size?: 'sm' | 'md' | 'lg';
  type?: 'button' | 'submit' | 'reset';
  disabled?: boolean;
  loading?: boolean;
  block?: boolean;
}

const props = withDefaults(defineProps<AppButtonProps>(), {
  variant: 'primary',
  size: 'md',
  type: 'button',
  disabled: false,
  loading: false,
  block: false,
});

const buttonClass = computed(() => [
  'app-btn',
  `app-btn-${props.variant}`,
  `app-btn-${props.size}`,
  props.block ? 'app-btn-block' : '',
]);
</script>

<template>
  <button
    :type="type"
    :disabled="disabled || loading"
    :class="buttonClass"
  >
    <slot />
  </button>
</template>
