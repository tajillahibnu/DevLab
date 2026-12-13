<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { Clock } from 'lucide-vue-next';

export interface AppTimeFieldProps {
  id?: string;
  variant?: 'boxed' | 'inset' | 'line' | 'outlined' | 'underline';
  size?: 'sm' | 'md';
  label?: string;
  stepMinutes?: number;
  disabled?: boolean;
  readonly?: boolean;
  required?: boolean;
  guideText?: string;
  errorText?: string;
}

const model = defineModel<string | null | undefined>({ default: '' });

const props = withDefaults(defineProps<AppTimeFieldProps>(), {
  id: () => useId(),
  variant: 'inset',
  size: 'md',
  stepMinutes: 15,
});

const emit = defineEmits<{
  focus: [e: FocusEvent];
  blur: [e: FocusEvent];
}>();

const hRef = ref<HTMLInputElement | null>(null);
const mRef = ref<HTMLInputElement | null>(null);
const hh = ref('');
const mm = ref('');
const isFocused = ref(false);

const isError = computed(() => Boolean(props.errorText?.trim()));

function syncFromModel(val: string | null | undefined) {
  const raw = String(val ?? '').trim();
  const match = raw.match(/^(\d{1,2}):(\d{1,2})/);
  if (match) {
    hh.value = match[1].padStart(2, '0').slice(0, 2);
    mm.value = match[2].padStart(2, '0').slice(0, 2);
  } else {
    hh.value = '';
    mm.value = '';
  }
}

watch(() => model.value, syncFromModel, { immediate: true });

function commitTime() {
  if (!hh.value && !mm.value) {
    model.value = '';
    return;
  }
  const hNum = Math.min(23, Math.max(0, parseInt(hh.value || '0', 10) || 0));
  const mNum = Math.min(59, Math.max(0, parseInt(mm.value || '0', 10) || 0));
  hh.value = String(hNum).padStart(2, '0');
  mm.value = String(mNum).padStart(2, '0');
  model.value = `${hh.value}:${mm.value}`;
}

function onHourInput(e: Event) {
  const digits = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  hh.value = digits;
  if (digits.length === 2) {
    const hNum = Math.min(23, parseInt(digits, 10) || 0);
    hh.value = String(hNum).padStart(2, '0');
    if (mm.value === '') mm.value = '00';
    model.value = `${hh.value}:${mm.value.padStart(2, '0')}`;
    mRef.value?.focus();
    mRef.value?.select();
  }
}

function onMinInput(e: Event) {
  const digits = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  mm.value = digits;
  if (digits.length === 2) {
    const mNum = Math.min(59, parseInt(digits, 10) || 0);
    mm.value = String(mNum).padStart(2, '0');
    if (hh.value === '') hh.value = '00';
    model.value = `${hh.value.padStart(2, '0')}:${mm.value}`;
  }
}

function onMinKeydown(e: KeyboardEvent) {
  if (e.key === 'Backspace' && mm.value === '') {
    hRef.value?.focus();
  }
}

function shiftMinutes(delta: number) {
  if (props.disabled || props.readonly) return;
  const hNum = parseInt(hh.value || '8', 10) || 0;
  const mNum = parseInt(mm.value || '0', 10) || 0;
  const total = (hNum * 60 + mNum + delta + 1440) % 1440;
  hh.value = String(Math.floor(total / 60)).padStart(2, '0');
  mm.value = String(total % 60).padStart(2, '0');
  model.value = `${hh.value}:${mm.value}`;
}

function handleFocus(e: FocusEvent) {
  isFocused.value = true;
  emit('focus', e);
}

function handleBlur(e: FocusEvent) {
  isFocused.value = false;
  commitTime();
  emit('blur', e);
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
  focus: () => hRef.value?.focus(),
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

      <span class="his-prepend">
        <Clock :size="15" :stroke-width="1.8" />
      </span>

      <div class="his-box-body">
        <label v-if="variant === 'inset' && label" :for="id" class="his-inset-label" :class="{ focused: isFocused, error: isError }">
          {{ label }}
        </label>
        <div class="his-segs">
          <input
            :id="id"
            ref="hRef"
            class="his-seg his-raw-input"
            type="text"
            inputmode="numeric"
            maxlength="2"
            placeholder="08"
            :value="hh"
            :disabled="disabled"
            :readonly="readonly"
            :required="required"
            style="width:26px"
            aria-label="Jam"
            @input="onHourInput"
            @focus="handleFocus"
            @blur="handleBlur"
          />
          <span class="his-seg-sep">:</span>
          <input
            ref="mRef"
            class="his-seg his-raw-input"
            type="text"
            inputmode="numeric"
            maxlength="2"
            placeholder="00"
            :value="mm"
            :disabled="disabled"
            :readonly="readonly"
            style="width:26px"
            aria-label="Menit"
            @input="onMinInput"
            @keydown="onMinKeydown"
            @focus="handleFocus"
            @blur="handleBlur"
          />
        </div>
      </div>

      <div v-if="!readonly && !disabled" class="his-actions">
        <button type="button" class="his-step-pill" @click="shiftMinutes(-stepMinutes)">-{{ stepMinutes }}m</button>
        <button type="button" class="his-step-pill" @click="shiftMinutes(stepMinutes)">+{{ stepMinutes }}m</button>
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
