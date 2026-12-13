<script setup lang="ts">
import { computed, ref } from 'vue';
import { ChevronDown } from 'lucide-vue-next';

const props = withDefaults(
  defineProps<{
    title: string;
    subtitle?: string;
    mode?: 'accordion' | 'switch' | 'static';
    defaultOpen?: boolean;
  }>(),
  {
    subtitle: '',
    mode: 'accordion',
    defaultOpen: true,
  },
);

const enabled = defineModel<boolean>('enabled', { default: false });
const controlledOpen = defineModel<boolean | undefined>('open', { default: undefined });
const internalOpen = ref(props.defaultOpen);

const isOpen = computed({
  get() {
    if (props.mode === 'switch') return Boolean(enabled.value);
    if (props.mode === 'static') return true;
    return controlledOpen.value !== undefined ? controlledOpen.value : internalOpen.value;
  },
  set(val: boolean) {
    if (props.mode === 'switch') {
      enabled.value = val;
      return;
    }
    if (controlledOpen.value !== undefined) controlledOpen.value = val;
    else internalOpen.value = val;
  },
});

function toggle() {
  if (props.mode === 'static') return;
  isOpen.value = !isOpen.value;
}
</script>

<template>
  <section class="his-l3-section" :class="{ 'is-open': isOpen, 'is-switch': mode === 'switch' }">
    <button
      v-if="mode === 'switch'"
      type="button"
      class="his-l3-switch-bar"
      role="switch"
      :aria-checked="enabled"
      @click="toggle"
    >
      <span class="his-l3-switch-info">
        <strong>{{ title }}</strong>
        <small v-if="subtitle">{{ subtitle }}</small>
      </span>
      <span class="his-l3-band-right">
        <span class="his-switch" :class="{ 'is-on': enabled }" aria-hidden="true" />
      </span>
    </button>

    <button
      v-else-if="mode === 'accordion'"
      type="button"
      class="his-l3-band"
      :aria-expanded="isOpen"
      @click="toggle"
    >
      <span class="his-l3-band-title">{{ title }}</span>
      <span class="his-l3-band-right">
        <ChevronDown :size="15" class="his-l3-chevron" :class="{ 'is-open': isOpen }" />
      </span>
    </button>

    <div v-else class="his-l3-band is-static">
      <span class="his-l3-band-title">{{ title }}</span>
    </div>

    <div v-show="isOpen" class="his-l3-body">
      <slot />
    </div>
  </section>
</template>
