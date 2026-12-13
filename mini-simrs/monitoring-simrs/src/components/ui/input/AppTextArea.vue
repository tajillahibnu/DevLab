<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useId, watch } from 'vue';
import { X } from 'lucide-vue-next';

export interface AppTextAreaProps {
  id?: string;
  variant?: 'boxed' | 'inset' | 'line' | 'outlined' | 'underline';
  label?: string;
  placeholder?: string;
  rows?: number;
  disabled?: boolean;
  readonly?: boolean;
  required?: boolean;
  clearable?: boolean;
  maxlength?: string | number;
  guideText?: string;
  errorText?: string;
}

const model = defineModel<string | number | null | undefined>({ default: '' });

const props = withDefaults(defineProps<AppTextAreaProps>(), {
  id: () => useId(),
  variant: 'inset',
  rows: 2,
  clearable: true,
});

const emit = defineEmits<{
  clear: [];
  focus: [e: FocusEvent];
  blur: [e: FocusEvent];
}>();

const textareaRef = ref<HTMLTextAreaElement | null>(null);
const isFocused = ref(false);

const isError = computed(() => Boolean(props.errorText?.trim()));
const hasValue = computed(() => String(model.value ?? '').trim().length > 0);
const isFloated = computed(() => isFocused.value || hasValue.value);

const containerClasses = computed(() => {
  if (props.variant === 'boxed') {
    return [
      'his-box',
      'his-box--textarea',
      isFocused.value ? 'his-box--focused' : '',
      isError.value ? 'his-box--error' : '',
      props.disabled ? 'his-box--disabled' : '',
    ];
  }
  if (props.variant === 'inset') {
    return [
      'his-inset',
      'his-inset--textarea',
      isFocused.value ? 'his-inset--focused' : '',
      isError.value ? 'his-inset--error' : '',
      props.disabled ? 'his-inset--disabled' : '',
    ];
  }
  if (props.variant === 'outlined') {
    return [
      'his-outlined',
      'his-outlined--textarea',
      isFocused.value ? 'his-outlined--focused' : '',
      isError.value ? 'his-outlined--error' : '',
      props.disabled ? 'his-outlined--disabled' : '',
    ];
  }
  if (props.variant === 'line') {
    return [
      'his-line-row',
      'his-control-row--textarea',
      props.disabled ? 'his-line-row--disabled' : '',
    ];
  }
  return 'his-control-row his-control-row--textarea';
});

function autoResize() {
  const el = textareaRef.value;
  if (!el) return;
  el.style.height = 'auto';
  el.style.height = `${Math.max(el.scrollHeight, 36)}px`;
}

function onInput(event: Event) {
  model.value = (event.target as HTMLTextAreaElement).value;
  autoResize();
}

function handleClear() {
  if (props.disabled || props.readonly) return;
  model.value = '';
  emit('clear');
  nextTick(() => {
    autoResize();
    textareaRef.value?.focus();
  });
}

onMounted(autoResize);
watch(() => model.value, () => nextTick(autoResize));
</script>

<template>
  <div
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
      :class="{ floated: isFloated, error: isError }"
    >
      {{ label }}
    </label>

    <div :class="containerClasses">
      <label
        v-if="variant === 'outlined' && label"
        :for="id"
        class="his-outlined-label his-outlined-label--textarea floated"
        :class="{
          focused: isFocused,
          error: isError,
        }"
      >
        {{ label }}
      </label>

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
        <textarea
          :id="id"
          ref="textareaRef"
          class="his-input"
          :rows="rows"
          :value="String(model ?? '')"
          :placeholder="variant === 'underline' ? (isFocused || !label ? placeholder : '') : placeholder"
          :disabled="disabled"
          :readonly="readonly"
          :required="required"
          :maxlength="maxlength"
          @input="onInput"
          @focus="isFocused = true; emit('focus', $event)"
          @blur="isFocused = false; emit('blur', $event)"
        />
      </div>

      <div class="his-actions">
        <button
          v-if="clearable && hasValue && !readonly && !disabled"
          type="button"
          class="his-icon-btn"
          tabindex="-1"
          title="Bersihkan"
          @click.stop="handleClear"
        >
          <X :size="14" :stroke-width="2.5" />
        </button>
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
