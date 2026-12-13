<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, useId, watch } from 'vue';
import { Calendar, ChevronLeft, ChevronRight, X } from 'lucide-vue-next';

export interface DatePresetOption {
  label: string;
  years?: number;
  days?: number;
}

export interface AppDateFieldProps {
  id?: string;
  variant?: 'boxed' | 'inset' | 'line' | 'outlined' | 'underline';
  size?: 'sm' | 'md';
  label?: string;
  clearable?: boolean;
  disabled?: boolean;
  readonly?: boolean;
  required?: boolean;
  presets?: DatePresetOption[];
  guideText?: string;
  errorText?: string;
}

const model = defineModel<string | null | undefined>({ default: '' });

const props = withDefaults(defineProps<AppDateFieldProps>(), {
  id: () => useId(),
  variant: 'inset',
  size: 'md',
  clearable: true,
  presets: () => [
    { label: 'Hari Ini', days: 0 },
    { label: '+1 Thn', years: 1 },
    { label: '+5 Thn', years: 5 },
  ],
});

const emit = defineEmits<{
  clear: [];
  focus: [e: FocusEvent];
  blur: [e: FocusEvent];
}>();

const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const dows = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

const triggerRef = ref<HTMLElement | null>(null);
const popoverRef = ref<HTMLElement | null>(null);
const ddRef = ref<HTMLInputElement | null>(null);
const mmRef = ref<HTMLInputElement | null>(null);
const yyRef = ref<HTMLInputElement | null>(null);

const dd = ref('');
const mm = ref('');
const yy = ref('');
const isFocused = ref(false);
const isOpen = ref(false);
const popoverStyle = ref<Record<string, string>>({});

const today = new Date();
const viewMonth = ref(today.getMonth());
const viewYear = ref(today.getFullYear());

const yearOptions = computed(() => {
  const current = new Date().getFullYear();
  const minY = Math.min(1920, current - 100);
  const maxY = current + 20;
  const list: number[] = [];
  for (let y = maxY; y >= minY; y--) list.push(y);
  return list;
});

const isError = computed(() => Boolean(props.errorText?.trim()));
const hasValue = computed(() => Boolean(dd.value || mm.value || yy.value));

function syncFromModel(val: string | null | undefined) {
  const raw = String(val ?? '').trim();
  const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (match) {
    yy.value = match[1];
    mm.value = match[2];
    dd.value = match[3];
    viewYear.value = Number(match[1]);
    viewMonth.value = Math.max(0, Math.min(11, Number(match[2]) - 1));
  } else if (!raw) {
    dd.value = '';
    mm.value = '';
    yy.value = '';
  }
}

watch(() => model.value, syncFromModel, { immediate: true });

function commitDate() {
  if (!dd.value && !mm.value && !yy.value) {
    model.value = '';
    return;
  }
  if (dd.value.length > 0 && mm.value.length > 0 && yy.value.length === 4) {
    const y = Math.min(2100, Math.max(1900, parseInt(yy.value, 10) || 2000));
    const m = Math.min(12, Math.max(1, parseInt(mm.value, 10) || 1));
    const maxDay = new Date(y, m, 0).getDate();
    const d = Math.min(maxDay, Math.max(1, parseInt(dd.value, 10) || 1));
    dd.value = String(d).padStart(2, '0');
    mm.value = String(m).padStart(2, '0');
    yy.value = String(y);
    viewYear.value = y;
    viewMonth.value = m - 1;
    model.value = `${yy.value}-${mm.value}-${dd.value}`;
  }
}

function onDayInput(e: Event) {
  const digits = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  dd.value = digits;
  if (digits.length === 2) {
    mmRef.value?.focus();
    mmRef.value?.select();
  }
  commitDate();
}

function onMonthInput(e: Event) {
  const digits = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  mm.value = digits;
  if (digits.length === 2) {
    yyRef.value?.focus();
    yyRef.value?.select();
  }
  commitDate();
}

function onYearInput(e: Event) {
  yy.value = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 4);
  commitDate();
}

function onMonthKeydown(e: KeyboardEvent) {
  if (e.key === 'Backspace' && mm.value === '') ddRef.value?.focus();
}

function onYearKeydown(e: KeyboardEvent) {
  if (e.key === 'Backspace' && yy.value === '') mmRef.value?.focus();
}

const calendarDays = computed(() => {
  const firstDow = new Date(viewYear.value, viewMonth.value, 1).getDay();
  const daysInMonth = new Date(viewYear.value, viewMonth.value + 1, 0).getDate();
  const cells: Array<{ day: number | null }> = [];
  for (let i = 0; i < firstDow; i++) cells.push({ day: null });
  for (let d = 1; d <= daysInMonth; d++) cells.push({ day: d });
  return cells;
});

function isSelectedDay(day: number | null) {
  if (!day) return false;
  return (
    Number(yy.value) === viewYear.value &&
    Number(mm.value) === viewMonth.value + 1 &&
    Number(dd.value) === day
  );
}

function pickDay(day: number | null) {
  if (!day) return;
  dd.value = String(day).padStart(2, '0');
  mm.value = String(viewMonth.value + 1).padStart(2, '0');
  yy.value = String(viewYear.value);
  model.value = `${yy.value}-${mm.value}-${dd.value}`;
  isOpen.value = false;
}

function moveMonth(delta: number) {
  let m = viewMonth.value + delta;
  let y = viewYear.value;
  if (m < 0) {
    m = 11;
    y -= 1;
  } else if (m > 11) {
    m = 0;
    y += 1;
  }
  viewMonth.value = m;
  viewYear.value = y;
}

function applyPreset(p: DatePresetOption) {
  const base = new Date();
  if (p.years) base.setFullYear(base.getFullYear() + p.years);
  if (p.days) base.setDate(base.getDate() + p.days);
  viewYear.value = base.getFullYear();
  viewMonth.value = base.getMonth();
  pickDay(base.getDate());
}

function handleClear() {
  if (props.disabled || props.readonly) return;
  dd.value = '';
  mm.value = '';
  yy.value = '';
  model.value = '';
  isOpen.value = false;
  emit('clear');
}

function updatePosition() {
  const el = triggerRef.value;
  if (!el) return;
  const rect = el.getBoundingClientRect();
  const spaceBelow = window.innerHeight - rect.bottom;
  const openAbove = spaceBelow < 290 && rect.top > spaceBelow;
  popoverStyle.value = {
    left: `${Math.max(8, Math.min(rect.left, window.innerWidth - 286))}px`,
    ...(openAbove
      ? { bottom: `${window.innerHeight - rect.top + 6}px` }
      : { top: `${rect.bottom + 6}px` }),
  };
}

async function toggleCalendar() {
  if (props.disabled || props.readonly) return;
  isOpen.value = !isOpen.value;
  if (isOpen.value) {
    await nextTick();
    updatePosition();
  }
}

function handleDocumentClick(e: MouseEvent) {
  if (!isOpen.value) return;
  const target = e.target as Node;
  if (triggerRef.value?.contains(target) || popoverRef.value?.contains(target)) return;
  isOpen.value = false;
}

function handleViewportChange() {
  if (isOpen.value) updatePosition();
}

onMounted(() => {
  document.addEventListener('mousedown', handleDocumentClick);
  window.addEventListener('scroll', handleViewportChange, true);
  window.addEventListener('resize', handleViewportChange);
});

onUnmounted(() => {
  document.removeEventListener('mousedown', handleDocumentClick);
  window.removeEventListener('scroll', handleViewportChange, true);
  window.removeEventListener('resize', handleViewportChange);
});

const containerClasses = computed(() => {
  if (props.variant === 'outlined') {
    return ['his-outlined', props.size === 'sm' ? 'his-outlined--sm' : '', isFocused.value || isOpen.value ? 'his-outlined--focused' : '', isError.value ? 'his-outlined--error' : '', props.disabled ? 'his-outlined--disabled' : ''];
  }
  if (props.variant === 'boxed') {
    return ['his-box', props.size === 'sm' ? 'his-box--sm' : '', isFocused.value || isOpen.value ? 'his-box--focused' : '', isError.value ? 'his-box--error' : '', props.disabled ? 'his-box--disabled' : ''];
  }
  return ['his-inset', props.size === 'sm' ? 'his-inset--sm' : '', isFocused.value || isOpen.value ? 'his-inset--focused' : '', isError.value ? 'his-inset--error' : '', props.disabled ? 'his-inset--disabled' : ''];
});

defineExpose({
  focus: () => ddRef.value?.focus(),
});
</script>

<template>
  <div class="his-field" :class="[variant === 'outlined' ? 'his-field--outlined' : '', isFocused || isOpen ? 'his-field--focused' : '', isError ? 'his-field--error' : '']">
    <label v-if="variant === 'boxed' && label" :for="id" class="his-field-label" :class="{ 'is-focused': isFocused || isOpen, 'is-error': isError }">
      {{ label }}
    </label>

    <div ref="triggerRef" :class="containerClasses">
      <label v-if="variant === 'outlined' && label" :for="id" class="his-outlined-label floated" :class="{ focused: isFocused || isOpen, error: isError }">
        {{ label }}
      </label>

      <div class="his-box-body">
        <label v-if="variant === 'inset' && label" :for="id" class="his-inset-label" :class="{ focused: isFocused || isOpen, error: isError }">
          {{ label }}
        </label>
        <div class="his-segs">
          <input
            :id="id"
            ref="ddRef"
            class="his-seg his-raw-input"
            type="text"
            inputmode="numeric"
            maxlength="2"
            placeholder="HH"
            :value="dd"
            :disabled="disabled"
            :readonly="readonly"
            :required="required"
            style="width:26px"
            aria-label="Tanggal"
            @input="onDayInput"
            @focus="isFocused = true; emit('focus', $event)"
            @blur="isFocused = false; commitDate(); emit('blur', $event)"
          />
          <span class="his-seg-sep">/</span>
          <input
            ref="mmRef"
            class="his-seg his-raw-input"
            type="text"
            inputmode="numeric"
            maxlength="2"
            placeholder="BB"
            :value="mm"
            :disabled="disabled"
            :readonly="readonly"
            style="width:26px"
            aria-label="Bulan"
            @input="onMonthInput"
            @keydown="onMonthKeydown"
            @focus="isFocused = true; emit('focus', $event)"
            @blur="isFocused = false; commitDate(); emit('blur', $event)"
          />
          <span class="his-seg-sep">/</span>
          <input
            ref="yyRef"
            class="his-seg his-raw-input"
            type="text"
            inputmode="numeric"
            maxlength="4"
            placeholder="TTTT"
            :value="yy"
            :disabled="disabled"
            :readonly="readonly"
            style="width:44px"
            aria-label="Tahun"
            @input="onYearInput"
            @keydown="onYearKeydown"
            @focus="isFocused = true; emit('focus', $event)"
            @blur="isFocused = false; commitDate(); emit('blur', $event)"
          />
        </div>
      </div>

      <div class="his-actions">
        <button
          v-if="clearable && hasValue && !readonly && !disabled"
          type="button"
          class="his-icon-btn"
          tabindex="-1"
          title="Hapus tanggal"
          @click.stop="handleClear"
        >
          <X :size="14" :stroke-width="2.4" />
        </button>
        <button
          type="button"
          class="his-ico-chip"
          :disabled="disabled || readonly"
          title="Pilih dari Kalender"
          @click.stop="toggleCalendar"
        >
          <Calendar :size="14" :stroke-width="1.8" />
        </button>
      </div>
    </div>

    <div v-if="guideText && (isFocused || isOpen || isError)" class="his-helper" :class="isError ? 'his-helper--error' : 'his-helper--guide'">
      {{ guideText }}
    </div>
    <div v-if="errorText && isError" class="his-helper his-helper--error">
      {{ errorText }}
    </div>

    <Teleport to="body">
      <div v-if="isOpen" ref="popoverRef" class="his-cal-popover" :style="popoverStyle">
        <div class="his-cal-head">
          <button type="button" class="his-cal-nav" @click="moveMonth(-1)">
            <ChevronLeft :size="14" :stroke-width="2" />
          </button>
          <div class="his-cal-selects">
            <select v-model.number="viewMonth" class="his-cal-sel" aria-label="Pilih bulan">
              <option v-for="(mName, idx) in months" :key="mName" :value="idx">{{ mName }}</option>
            </select>
            <select v-model.number="viewYear" class="his-cal-sel" aria-label="Pilih tahun">
              <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
            </select>
          </div>
          <button type="button" class="his-cal-nav" @click="moveMonth(1)">
            <ChevronRight :size="14" :stroke-width="2" />
          </button>
        </div>

        <div class="his-cal-grid">
          <div v-for="dow in dows" :key="dow" class="his-cal-dow">{{ dow }}</div>
          <template v-for="(cell, idx) in calendarDays" :key="idx">
            <span v-if="!cell.day" />
            <button
              v-else
              type="button"
              class="his-cal-day"
              :class="{ 'is-sel': isSelectedDay(cell.day) }"
              @click="pickDay(cell.day)"
            >
              {{ cell.day }}
            </button>
          </template>
        </div>

        <div v-if="presets.length > 0" class="his-cal-presets">
          <button v-for="p in presets" :key="p.label" type="button" class="his-step-pill" @click="applyPreset(p)">
            {{ p.label }}
          </button>
        </div>
      </div>
    </Teleport>
  </div>
</template>
