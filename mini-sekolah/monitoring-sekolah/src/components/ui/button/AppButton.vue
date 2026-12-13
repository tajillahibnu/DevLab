<script setup lang="ts">
import { computed } from 'vue';

export interface AppButtonProps {
  variant?: 'primary' | 'secondary' | 'pastel' | 'danger';
  size?: 'sm' | 'md';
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

const buttonClass = computed(() => {
  if (props.size === 'sm' && props.variant === 'secondary') {
    return ['btn-small'];
  }
  const map: Record<NonNullable<AppButtonProps['variant']>, string> = {
    primary: 'btn-primary',
    secondary: 'btn-secondary',
    pastel: 'btn-pastel',
    danger: 'btn-logout',
  };
  return [map[props.variant]];
});
</script>

<template>
  <button
    :type="type"
    :disabled="disabled || loading"
    :class="[buttonClass, block ? 'w-full justify-center' : '']"
    :style="block ? 'width:100%;justify-content:center' : undefined"
  >
    <slot />
  </button>
</template>
