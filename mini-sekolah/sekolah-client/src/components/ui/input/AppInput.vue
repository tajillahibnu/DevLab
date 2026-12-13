<script setup lang="ts">
import { computed, ref, useSlots } from 'vue';
import AppSelect, { type AppSelectOption } from '../combobox/AppSelect.vue';
import type { DatePresetOption } from './AppDateField.vue';
import type { NumberQuickOption } from './AppNumberField.vue';
import AppTextArea from './AppTextArea.vue';
import AppTextField from './AppTextField.vue';

/**
 * Standardized reusable form input supporting 3 primary design variants:
 * - 'outlined' (B3-1): border-top label with visible inner placeholder, neutral slate active state.
 * - 'inset'    (B3-2): inset micro-label inside soft container, neutral slate active state.
 * - 'boxed'    (Login): external top label with crisp #c5d7e6 white container and blue focus ring.
 */
export type AppInputVariant = 'outlined' | 'inset' | 'boxed' | 'line' | 'underline';

export interface AppInputProps {
  id?: string;
  kind?: 'text' | 'textarea' | 'select';
  type?: string;
  variant?: AppInputVariant;
  size?: 'sm' | 'md';
  label?: string;
  placeholder?: string;
  unit?: string;
  quickValues?: NumberQuickOption[];
  stepMinutes?: number;
  datePresets?: DatePresetOption[];
  disabled?: boolean;
  readonly?: boolean;
  required?: boolean;
  clearable?: boolean;
  showPasswordToggle?: boolean;
  rows?: number;
  min?: string | number;
  max?: string | number;
  step?: string | number;
  maxlength?: string | number;
  autocomplete?: string;
  inputmode?: 'text' | 'search' | 'none' | 'tel' | 'url' | 'email' | 'numeric' | 'decimal';
  guideText?: string;
  errorText?: string;
  options?: Array<any>;
  itemTitle?: string | ((item: any) => string);
  itemSubtitle?: string | ((item: any) => string);
  itemValue?: string | ((item: any) => any);
  prefixLabel?: string;
  searchable?: boolean;
  modelModifiers?: { number?: boolean; trim?: boolean };
}

const model = defineModel<any>();

const props = withDefaults(defineProps<AppInputProps>(), {
  type: 'text',
  variant: 'inset',
  size: 'md',
  clearable: undefined,
  rows: 2,
  modelModifiers: () => ({}),
});

const emit = defineEmits<{
  select: [option: AppSelectOption];
  clear: [];
  focus: [e: FocusEvent];
  blur: [e: FocusEvent];
  enter: [value: any];
}>();

const slots = useSlots();
const fieldRef = ref<{ focus?: () => void } | null>(null);

const resolvedKind = computed<'text' | 'textarea' | 'select'>(() => {
  if (props.kind) return props.kind;
  if (props.options !== undefined) return 'select';
  if (props.type === 'textarea') return 'textarea';
  return 'text';
});

const resolvedClearable = computed(() => {
  if (props.clearable !== undefined) return props.clearable;
  return resolvedKind.value !== 'select';
});

defineExpose({
  focus: () => fieldRef.value?.focus?.(),
});
</script>

<template>
  <AppSelect
    v-if="resolvedKind === 'select'"
    :id="id"
    v-model="model"
    :options="options"
    :item-title="itemTitle"
    :item-subtitle="itemSubtitle"
    :item-value="itemValue"
    :variant="variant"
    :size="size"
    :label="label"
    :prefix-label="prefixLabel"
    :placeholder="placeholder"
    :clearable="resolvedClearable"
    :searchable="searchable"
    :disabled="disabled"
    :guide-text="guideText"
    :error-text="errorText"
    @select="emit('select', $event)"
    @clear="emit('clear')"
  >
    <template v-if="slots['prepend-inner']" #prepend-inner>
      <slot name="prepend-inner" />
    </template>
  </AppSelect>

  <AppTextArea
    v-else-if="resolvedKind === 'textarea'"
    :id="id"
    v-model="model"
    :variant="variant"
    :label="label"
    :placeholder="placeholder"
    :rows="rows"
    :disabled="disabled"
    :readonly="readonly"
    :required="required"
    :clearable="resolvedClearable"
    :maxlength="maxlength"
    :guide-text="guideText"
    :error-text="errorText"
    @clear="emit('clear')"
    @focus="emit('focus', $event)"
    @blur="emit('blur', $event)"
  />

  <AppTextField
    v-else
    :id="id"
    ref="fieldRef"
    v-model="model"
    :type="type"
    :variant="variant"
    :size="size"
    :label="label"
    :placeholder="placeholder"
    :unit="unit"
    :quick-values="quickValues"
    :step-minutes="stepMinutes"
    :date-presets="datePresets"
    :disabled="disabled"
    :readonly="readonly"
    :required="required"
    :clearable="resolvedClearable"
    :show-password-toggle="showPasswordToggle"
    :min="min"
    :max="max"
    :step="step"
    :maxlength="maxlength"
    :autocomplete="autocomplete"
    :inputmode="inputmode"
    :guide-text="guideText"
    :error-text="errorText"
    :model-modifiers="modelModifiers"
    @clear="emit('clear')"
    @focus="emit('focus', $event)"
    @blur="emit('blur', $event)"
    @enter="emit('enter', $event)"
  >
    <template v-if="slots['prepend-inner']" #prepend-inner>
      <slot name="prepend-inner" />
    </template>
    <template v-if="slots['append-inner']" #append-inner>
      <slot name="append-inner" />
    </template>
  </AppTextField>
</template>
