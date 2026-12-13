<script setup lang="ts">
import { computed, nextTick, ref, useId, useSlots } from 'vue';
import { Eye, EyeOff, X } from 'lucide-vue-next';
import AppDateField, { type DatePresetOption } from './AppDateField.vue';
import AppDateTimeField from './AppDateTimeField.vue';
import AppNumberField, { type NumberQuickOption } from './AppNumberField.vue';
import AppTimeField from './AppTimeField.vue';

export interface AppTextFieldProps {
  id?: string;
  type?: string;
  variant?: 'boxed' | 'inset' | 'line' | 'outlined' | 'underline';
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
  min?: string | number;
  max?: string | number;
  step?: string | number;
  maxlength?: string | number;
  autocomplete?: string;
  inputmode?: 'text' | 'search' | 'none' | 'tel' | 'url' | 'email' | 'numeric' | 'decimal';
  guideText?: string;
  errorText?: string;
  modelModifiers?: { number?: boolean; trim?: boolean };
}

const model = defineModel<string | number | null | undefined>({ default: '' });

const props = withDefaults(defineProps<AppTextFieldProps>(), {
  id: () => useId(),
  type: 'text',
  variant: 'inset',
  size: 'md',
  clearable: true,
  autocomplete: 'off',
  modelModifiers: () => ({}),
});

const emit = defineEmits<{
  clear: [];
  focus: [e: FocusEvent];
  blur: [e: FocusEvent];
  enter: [value: string | number | null | undefined];
}>();

const slots = useSlots();
const inputRef = ref<HTMLInputElement | null>(null);
const isFocused = ref(false);
const showPassword = ref(false);

const resolvedType = computed(() => {
  if (props.showPasswordToggle) return showPassword.value ? 'text' : 'password';
  return props.type;
});

const isTemporalOrNative = computed(() =>
  ['date', 'time', 'datetime-local', 'month', 'week', 'color'].includes(props.type),
);

const isError = computed(() => Boolean(props.errorText?.trim()));
const hasValue = computed(() => {
  const raw = model.value;
  if (raw === null || raw === undefined) return false;
  return String(raw).trim().length > 0;
});

const isFloated = computed(() => isFocused.value || hasValue.value || isTemporalOrNative.value);

const computedPlaceholder = computed(() => {
  if (props.variant === 'underline') {
    return isFocused.value || !props.label || isTemporalOrNative.value ? props.placeholder ?? '' : '';
  }
  return props.placeholder ?? '';
});

const containerClasses = computed(() => {
  if (props.variant === 'boxed') {
    return [
      'his-box',
      props.size === 'sm' ? 'his-box--sm' : '',
      isFocused.value ? 'his-box--focused' : '',
      isError.value ? 'his-box--error' : '',
      props.disabled ? 'his-box--disabled' : '',
    ];
  }
  if (props.variant === 'inset') {
    return [
      'his-inset',
      props.size === 'sm' ? 'his-inset--sm' : '',
      isFocused.value ? 'his-inset--focused' : '',
      isError.value ? 'his-inset--error' : '',
      props.disabled ? 'his-inset--disabled' : '',
    ];
  }
  if (props.variant === 'outlined') {
    return [
      'his-outlined',
      props.size === 'sm' ? 'his-outlined--sm' : '',
      isFocused.value ? 'his-outlined--focused' : '',
      isError.value ? 'his-outlined--error' : '',
      props.disabled ? 'his-outlined--disabled' : '',
    ];
  }
  if (props.variant === 'line') {
    return [
      'his-line-row',
      props.size === 'sm' ? 'his-line-row--sm' : '',
      props.disabled ? 'his-line-row--disabled' : '',
    ];
  }
  return 'his-control-row';
});

function onInput(event: Event) {
  let val: string | number = (event.target as HTMLInputElement).value;
  if (props.modelModifiers?.trim && typeof val === 'string') {
    val = val.trim();
  }
  if ((props.modelModifiers?.number || props.type === 'number') && val !== '') {
    if (!String(val).endsWith('.')) {
      const parsed = Number(val);
      if (!Number.isNaN(parsed)) val = parsed;
    }
  }
  model.value = val;
}

function handleFocus(e: FocusEvent) {
  isFocused.value = true;
  emit('focus', e);
}

function handleBlur(e: FocusEvent) {
  isFocused.value = false;
  emit('blur', e);
}

function handleClear() {
  if (props.disabled || props.readonly) return;
  model.value = props.type === 'number' && !props.placeholder ? '' : '';
  emit('clear');
  nextTick(() => inputRef.value?.focus());
}

defineExpose({
  focus: () => inputRef.value?.focus(),
});
</script>

<template>
  <AppTimeField
    v-if="type === 'time'"
    :id="id"
    :model-value="model == null ? '' : String(model)"
    :variant="variant"
    :size="size"
    :label="label"
    :step-minutes="stepMinutes"
    :disabled="disabled"
    :readonly="readonly"
    :required="required"
    :guide-text="guideText"
    :error-text="errorText"
    @update:model-value="model = $event"
    @focus="emit('focus', $event)"
    @blur="emit('blur', $event)"
  />

  <AppDateField
    v-else-if="type === 'date'"
    :id="id"
    :model-value="model == null ? '' : String(model)"
    :variant="variant"
    :size="size"
    :label="label"
    :clearable="clearable"
    :presets="datePresets"
    :disabled="disabled"
    :readonly="readonly"
    :required="required"
    :guide-text="guideText"
    :error-text="errorText"
    @update:model-value="model = $event"
    @clear="emit('clear')"
    @focus="emit('focus', $event)"
    @blur="emit('blur', $event)"
  />

  <AppDateTimeField
    v-else-if="type === 'datetime-local'"
    :id="id"
    :model-value="model == null ? '' : String(model)"
    :variant="variant"
    :size="size"
    :label="label"
    :step-minutes="stepMinutes"
    :clearable="clearable"
    :presets="datePresets"
    :disabled="disabled"
    :readonly="readonly"
    :required="required"
    :guide-text="guideText"
    :error-text="errorText"
    @update:model-value="model = $event"
    @clear="emit('clear')"
    @focus="emit('focus', $event)"
    @blur="emit('blur', $event)"
  />

  <AppNumberField
    v-else-if="type === 'number'"
    :id="id"
    v-model="model"
    :variant="variant"
    :size="size"
    :label="label"
    :placeholder="placeholder"
    :unit="unit"
    :quick-values="quickValues"
    :min="min"
    :max="max"
    :step="step"
    :disabled="disabled"
    :readonly="readonly"
    :required="required"
    :guide-text="guideText"
    :error-text="errorText"
    @focus="emit('focus', $event)"
    @blur="emit('blur', $event)"
    @enter="emit('enter', $event)"
  />

  <div
    v-else
    class="his-field"
    :class="[
      variant === 'underline' ? 'his-field--underline' : '',
      variant === 'outlined' ? 'his-field--outlined' : '',
      isFocused ? 'his-field--focused' : '',
      isError ? 'his-field--error' : '',
    ]"
  >
    <label
      v-if="(variant === 'boxed' || variant === 'line') && label"
      :for="id"
      class="his-field-label"
      :class="{
        'is-focused': isFocused,
        'is-error': isError,
      }"
    >
      {{ label }}
    </label>

    <label
      v-else-if="variant === 'underline' && label"
      :for="id"
      class="his-label-float"
      :class="{
        floated: isFloated,
        error: isError,
        'with-prepend': Boolean(slots['prepend-inner']),
      }"
    >
      {{ label }}
    </label>

    <div :class="containerClasses">
      <label
        v-if="variant === 'outlined' && label"
        :for="id"
        class="his-outlined-label floated"
        :class="{
          focused: isFocused,
          error: isError,
        }"
      >
        {{ label }}
      </label>

      <span v-if="slots['prepend-inner']" class="his-prepend">
        <slot name="prepend-inner" />
      </span>

      <div class="his-box-body">
        <label
          v-if="variant === 'inset' && label"
          :for="id"
          class="his-inset-label"
          :class="{
            focused: isFocused,
            error: isError,
          }"
        >
          {{ label }}
        </label>
        <input
          :id="id"
          ref="inputRef"
          class="his-input"
          :type="resolvedType"
          :value="model ?? ''"
          :placeholder="computedPlaceholder"
          :disabled="disabled"
          :readonly="readonly"
          :required="required"
          :min="min"
          :max="max"
          :step="step"
          :maxlength="maxlength"
          :autocomplete="autocomplete"
          :inputmode="inputmode"
          @input="onInput"
          @focus="handleFocus"
          @blur="handleBlur"
          @keyup.enter="emit('enter', model)"
        />
      </div>

      <div class="his-actions">
        <button
          v-if="showPasswordToggle"
          type="button"
          class="his-icon-btn his-pw-toggle"
          :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
          :aria-pressed="showPassword"
          :title="showPassword ? 'Sembunyikan sandi' : 'Tampilkan sandi'"
          @click.stop="showPassword = !showPassword"
        >
          <EyeOff v-if="showPassword" :size="16" />
          <Eye v-else :size="16" />
        </button>

        <button
          v-if="clearable && hasValue && !readonly && !disabled && !isTemporalOrNative"
          type="button"
          class="his-icon-btn"
          tabindex="-1"
          title="Bersihkan"
          @click.stop="handleClear"
        >
          <X :size="14" :stroke-width="2.5" />
        </button>

        <slot name="append-inner" />
      </div>

      <span v-if="variant === 'underline' || variant === 'line'" class="his-underline" />
    </div>

    <div v-if="guideText && (isFocused || isError)" class="his-helper" :class="isError ? 'his-helper--error' : 'his-helper--guide'">
      {{ guideText }}
    </div>
    <div v-if="errorText && isError" class="his-helper his-helper--error">
      {{ errorText }}
    </div>
  </div>
</template>
