<script setup lang="ts">
import { computed, nextTick, ref, useId, useSlots } from 'vue';
import { X } from 'lucide-vue-next';

export interface HisTextFieldProps {
  id?: string;
  type?: string;
  variant?: 'underline' | 'boxed';
  size?: 'sm' | 'md';
  label?: string;
  placeholder?: string;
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

const props = withDefaults(defineProps<HisTextFieldProps>(), {
  id: () => useId(),
  type: 'text',
  variant: 'underline',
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
  <div
    class="his-field"
    :class="[
      variant === 'underline' ? 'his-field--underline' : '',
      isFocused ? 'his-field--focused' : '',
      isError ? 'his-field--error' : '',
    ]"
  >
    <label
      v-if="variant === 'underline' && label"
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

    <div
      :class="
        variant === 'boxed'
          ? [
              'his-box',
              size === 'sm' ? 'his-box--sm' : '',
              isFocused ? 'his-box--focused' : '',
              isError ? 'his-box--error' : '',
            ]
          : 'his-control-row'
      "
    >
      <span v-if="slots['prepend-inner']" class="his-prepend">
        <slot name="prepend-inner" />
      </span>

      <div :class="variant === 'boxed' ? 'his-box-body' : 'his-box-body'">
        <label v-if="variant === 'boxed' && hasValue && label" :for="id" class="his-box-label">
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
          class="his-pw-dot"
          tabindex="-1"
          :title="showPassword ? 'Sembunyikan sandi' : 'Tampilkan sandi'"
          @click.stop="showPassword = !showPassword"
        >
          <span v-if="showPassword" />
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

      <span v-if="variant === 'underline'" class="his-underline" />
    </div>

    <div v-if="guideText && (isFocused || isError)" class="his-helper" :class="isError ? 'his-helper--error' : 'his-helper--guide'">
      {{ guideText }}
    </div>
    <div v-if="errorText && isError" class="his-helper his-helper--error">
      {{ errorText }}
    </div>
  </div>
</template>
