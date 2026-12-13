<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import { Minus, Plus } from 'lucide-vue-next';

export type NumberQuickOption = number | { value: number; label: string };

export interface AppNumberFieldProps {
  id?: string;
  variant?: 'boxed' | 'inset' | 'line' | 'outlined' | 'underline';
  size?: 'sm' | 'md';
  label?: string;
  placeholder?: string;
  unit?: string;
  quickValues?: NumberQuickOption[];
  min?: string | number;
  max?: string | number;
  step?: string | number;
  disabled?: boolean;
  readonly?: boolean;
  required?: boolean;
  guideText?: string;
  errorText?: string;
}

const model = defineModel<number | string | null | undefined>({ default: 0 });

const props = withDefaults(defineProps<AppNumberFieldProps>(), {
  id: () => useId(),
  variant: 'inset',
  size: 'md',
  step: 1,
  quickValues: () => [],
});

const emit = defineEmits<{
  focus: [e: FocusEvent];
  blur: [e: FocusEvent];
  enter: [value: number | string | null | undefined];
}>();

const inputRef = ref<HTMLInputElement | null>(null);
const isFocused = ref(false);
const isError = computed(() => Boolean(props.errorText?.trim()));

const normalizedQuickValues = computed(() =>
  props.quickValues.map((q) =>
    typeof q === 'number' ? { value: q, label: String(q) } : q,
  ),
);

function clampValue(num: number): number {
  let next = num;
  if (props.min !== undefined && props.min !== '') {
    const minVal = Number(props.min);
    if (!Number.isNaN(minVal)) next = Math.max(minVal, next);
  }
  if (props.max !== undefined && props.max !== '') {
    const maxVal = Number(props.max);
    if (!Number.isNaN(maxVal)) next = Math.min(maxVal, next);
  }
  return next;
}

function stepBy(direction: 1 | -1) {
  if (props.disabled || props.readonly) return;
  const stepNum = Number(props.step) || 1;
  const decimals = String(props.step).includes('.') ? String(props.step).split('.')[1].length : 0;
  const current = Number(model.value) || 0;
  const raw = current + direction * stepNum;
  const rounded = decimals > 0 ? Number(raw.toFixed(decimals)) : raw;
  model.value = clampValue(rounded);
}

function setQuick(val: number) {
  if (props.disabled || props.readonly) return;
  model.value = clampValue(val);
}

function onInput(event: Event) {
  const raw = (event.target as HTMLInputElement).value;
  if (raw === '') {
    model.value = '';
    return;
  }
  if (!raw.endsWith('.')) {
    const parsed = Number(raw);
    if (!Number.isNaN(parsed)) {
      model.value = parsed;
      return;
    }
  }
  model.value = raw;
}

const containerClasses = computed(() => {
  if (props.variant === 'outlined') {
    return ['his-outlined', props.size === 'sm' ? 'his-outlined--sm' : '', isFocused.value ? 'his-outlined--focused' : '', isError.value ? 'his-outlined--error' : '', props.disabled ? 'his-outlined--disabled' : ''];
  }
  if (props.variant === 'boxed') {
    return ['his-box', props.size === 'sm' ? 'his-box--sm' : '', isFocused.value ? 'his-box--focused' : '', isError.value ? 'his-box--error' : '', props.disabled ? 'his-box--disabled' : ''];
  }
  return ['his-inset', props.size === 'sm' ? 'his-inset--sm' : '', isFocused.value ? 'his-inset--focused' : '', isError.value ? 'his-inset--error' : '', props.disabled ? 'his-inset--disabled' : ''];
});

defineExpose({
  focus: () => inputRef.value?.focus(),
});
</script>

<template>
  <div class="his-field" :class="[variant === 'outlined' ? 'his-field--outlined' : '', isFocused ? 'his-field--focused' : '', isError ? 'his-field--error' : '']">
    <label v-if="variant === 'boxed' && label" :for="id" class="his-field-label" :class="{ 'is-focused': isFocused, 'is-error': isError }">
      {{ label }}
    </label>

    <div :class="containerClasses">
      <label v-if="variant === 'outlined' && label" :for="id" class="his-outlined-label floated" :class="{ focused: isFocused, error: isError }">
        {{ label }}
      </label>

      <div class="his-box-body">
        <label v-if="variant === 'inset' && label" :for="id" class="his-inset-label" :class="{ focused: isFocused, error: isError }">
          {{ label }}
        </label>
        <div class="his-num-row">
          <input
            :id="id"
            ref="inputRef"
            class="his-input his-input--num"
            type="number"
            inputmode="decimal"
            :value="model ?? ''"
            :placeholder="placeholder"
            :min="min"
            :max="max"
            :step="step"
            :disabled="disabled"
            :readonly="readonly"
            :required="required"
            @input="onInput"
            @focus="isFocused = true; emit('focus', $event)"
            @blur="isFocused = false; emit('blur', $event)"
            @keyup.enter="emit('enter', model)"
          />
          <span v-if="unit" class="his-unit-tag">{{ unit }}</span>
        </div>
      </div>

      <div v-if="!readonly && !disabled" class="his-actions">
        <button
          v-for="q in normalizedQuickValues"
          :key="q.value"
          type="button"
          class="his-q-chip"
          :class="{ 'is-sel': Number(model) === q.value }"
          @click="setQuick(q.value)"
        >
          {{ q.label }}
        </button>
        <button type="button" class="his-ico-chip" title="Kurangi" @click="stepBy(-1)">
          <Minus :size="13" :stroke-width="2.2" />
        </button>
        <button type="button" class="his-ico-chip" title="Tambah" @click="stepBy(1)">
          <Plus :size="13" :stroke-width="2.2" />
        </button>
      </div>
    </div>

    <div v-if="guideText && (isFocused || isError)" class="his-helper" :class="isError ? 'his-helper--error' : 'his-helper--guide'">
      {{ guideText }}
    </div>
    <div v-if="errorText && isError" class="his-helper his-helper--error">
      {{ errorText }}
    </div>
  </div>
</template>
