<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, useId, watch } from 'vue';
import { Calendar, ChevronLeft, ChevronRight, Clock, X } from 'lucide-vue-next';
import type { DatePresetOption } from './AppDateField.vue';

export interface AppDateTimeFieldProps {
  id?: string;
  variant?: 'boxed' | 'inset' | 'line' | 'outlined' | 'underline';
  size?: 'sm' | 'md';
  label?: string;
  stepMinutes?: number;
  clearable?: boolean;
  disabled?: boolean;
  readonly?: boolean;
  required?: boolean;
  presets?: DatePresetOption[];
  guideText?: string;
  errorText?: string;
}

const model = defineModel<string | null | undefined>({ default: '' });

const props = withDefaults(defineProps<AppDateTimeFieldProps>(), {
  id: () => useId(),
  variant: 'inset',
  size: 'md',
  stepMinutes: 15,
  clearable: true,
  presets: () => [
    { label: 'Sekarang', days: 0 },
    { label: '+1 Hari', days: 1 },
    { label: '+7 Hari', days: 7 },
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
const hhRef = ref<HTMLInputElement | null>(null);
const mnRef = ref<HTMLInputElement | null>(null);

const dd = ref('');
const mm = ref('');
const yy = ref('');
const hh = ref('');
const mn = ref('');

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
const hasValue = computed(() => Boolean(dd.value || mm.value || yy.value || hh.value || mn.value));

function syncFromModel(val: string | null | undefined) {
  const raw = String(val ?? '').trim();
  const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{1,2}):(\d{1,2}))?/);
  if (match) {
    yy.value = match[1];
    mm.value = match[2];
    dd.value = match[3];
    hh.value = match[4] ? match[4].padStart(2, '0').slice(0, 2) : '08';
    mn.value = match[5] ? match[5].padStart(2, '0').slice(0, 2) : '00';
    viewYear.value = Number(match[1]);
    viewMonth.value = Math.max(0, Math.min(11, Number(match[2]) - 1));
  } else if (!raw) {
    dd.value = '';
    mm.value = '';
    yy.value = '';
    hh.value = '';
    mn.value = '';
  }
}

watch(() => model.value, syncFromModel, { immediate: true });

function commitDateTime() {
  if (!dd.value && !mm.value && !yy.value && !hh.value && !mn.value) {
    model.value = '';
    return;
  }
  if (dd.value && mm.value && yy.value.length === 4) {
    const y = Math.min(2100, Math.max(1900, parseInt(yy.value, 10) || 2000));
    const m = Math.min(12, Math.max(1, parseInt(mm.value, 10) || 1));
    const maxDay = new Date(y, m, 0).getDate();
    const d = Math.min(maxDay, Math.max(1, parseInt(dd.value, 10) || 1));
    const hNum = Math.min(23, Math.max(0, parseInt(hh.value || '0', 10) || 0));
    const mNum = Math.min(59, Math.max(0, parseInt(mn.value || '0', 10) || 0));
    dd.value = String(d).padStart(2, '0');
    mm.value = String(m).padStart(2, '0');
    yy.value = String(y);
    hh.value = String(hNum).padStart(2, '0');
    mn.value = String(mNum).padStart(2, '0');
    viewYear.value = y;
    viewMonth.value = m - 1;
    model.value = `${yy.value}-${mm.value}-${dd.value}T${hh.value}:${mn.value}`;
  }
}

function onDayInput(e: Event) {
  dd.value = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  if (dd.value.length === 2) {
    mmRef.value?.focus();
    mmRef.value?.select();
  }
  commitDateTime();
}

function onMonthInput(e: Event) {
  mm.value = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  if (mm.value.length === 2) {
    yyRef.value?.focus();
    yyRef.value?.select();
  }
  commitDateTime();
}

function onYearInput(e: Event) {
  yy.value = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 4);
  if (yy.value.length === 4) {
    hhRef.value?.focus();
    hhRef.value?.select();
  }
  commitDateTime();
}

function onHourInput(e: Event) {
  const digits = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  hh.value = digits;
  if (digits.length === 2) {
    hh.value = String(Math.min(23, parseInt(digits, 10) || 0)).padStart(2, '0');
    if (mn.value === '') mn.value = '00';
    mnRef.value?.focus();
    mnRef.value?.select();
    commitDateTime();
  }
}

function onMinInput(e: Event) {
  const digits = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 2);
  mn.value = digits;
  if (digits.length === 2) {
    mn.value = String(Math.min(59, parseInt(digits, 10) || 0)).padStart(2, '0');
    commitDateTime();
  }
}

function onMonthKeydown(e: KeyboardEvent) {
  if (e.key === 'Backspace' && mm.value === '') ddRef.value?.focus();
}

function onYearKeydown(e: KeyboardEvent) {
  if (e.key === 'Backspace' && yy.value === '') mmRef.value?.focus();
}

function onHourKeydown(e: KeyboardEvent) {
  if (e.key === 'Backspace' && hh.value === '') yyRef.value?.focus();
}

function onMinKeydown(e: KeyboardEvent) {
  if (e.key === 'Backspace' && mn.value === '') hhRef.value?.focus();
}

function shiftMinutes(delta: number) {
  if (props.disabled || props.readonly) return;
  const now = new Date();
  const y = yy.value.length === 4 ? Number(yy.value) : now.getFullYear();
  const m = mm.value ? Number(mm.value) - 1 : now.getMonth();
  const d = dd.value ? Number(dd.value) : now.getDate();
  const h = hh.value ? Number(hh.value) : now.getHours();
  const min = mn.value ? Number(mn.value) : now.getMinutes();

  const next = new Date(y, m, d, h, min + delta);
  yy.value = String(next.getFullYear());
  mm.value = String(next.getMonth() + 1).padStart(2, '0');
  dd.value = String(next.getDate()).padStart(2, '0');
  hh.value = String(next.getHours()).padStart(2, '0');
  mn.value = String(next.getMinutes()).padStart(2, '0');
  viewYear.value = next.getFullYear();
  viewMonth.value = next.getMonth();
  model.value = `${yy.value}-${mm.value}-${dd.value}T${hh.value}:${mn.value}`;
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
  if (!hh.value) hh.value = String(new Date().getHours()).padStart(2, '0');
  if (!mn.value) mn.value = '00';
  model.value = `${yy.value}-${mm.value}-${dd.value}T${hh.value}:${mn.value}`;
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
  if (p.days === 0 && !p.years) {
    hh.value = String(base.getHours()).padStart(2, '0');
    mn.value = String(base.getMinutes()).padStart(2, '0');
  } else if (!hh.value) {
    hh.value = '08';
    mn.value = '00';
  }
  viewYear.value = base.getFullYear();
  viewMonth.value = base.getMonth();
  pickDay(base.getDate());
}

function handleClear() {
  if (props.disabled || props.readonly) return;
  dd.value = '';
  mm.value = '';
  yy.value = '';
  hh.value = '';
  mn.value = '';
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

        <div class="his-dt-split">
          <div class="his-dt-part">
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
                style="width:24px"
                aria-label="Tanggal"
                @input="onDayInput"
                @focus="isFocused = true; emit('focus', $event)"
                @blur="isFocused = false; commitDateTime(); emit('blur', $event)"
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
                style="width:24px"
                aria-label="Bulan"
                @input="onMonthInput"
                @keydown="onMonthKeydown"
                @focus="isFocused = true; emit('focus', $event)"
                @blur="isFocused = false; commitDateTime(); emit('blur', $event)"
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
                style="width:42px"
                aria-label="Tahun"
                @input="onYearInput"
                @keydown="onYearKeydown"
                @focus="isFocused = true; emit('focus', $event)"
                @blur="isFocused = false; commitDateTime(); emit('blur', $event)"
              />
            </div>
            <button
              type="button"
              class="his-ico-chip his-ico-chip--sm"
              :disabled="disabled || readonly"
              title="Pilih Tanggal dari Kalender"
              @click.stop="toggleCalendar"
            >
              <Calendar :size="13" :stroke-width="1.8" />
            </button>
          </div>

          <span class="his-dt-sep" aria-hidden="true" />

          <div class="his-dt-part">
            <span class="his-prepend" style="color:#64748b">
              <Clock :size="14" :stroke-width="1.8" />
            </span>
            <div class="his-segs">
              <input
                ref="hhRef"
                class="his-seg his-raw-input"
                type="text"
                inputmode="numeric"
                maxlength="2"
                placeholder="08"
                :value="hh"
                :disabled="disabled"
                :readonly="readonly"
                style="width:24px"
                aria-label="Jam"
                @input="onHourInput"
                @keydown="onHourKeydown"
                @focus="isFocused = true; emit('focus', $event)"
                @blur="isFocused = false; commitDateTime(); emit('blur', $event)"
              />
              <span class="his-seg-sep">:</span>
              <input
                ref="mnRef"
                class="his-seg his-raw-input"
                type="text"
                inputmode="numeric"
                maxlength="2"
                placeholder="00"
                :value="mn"
                :disabled="disabled"
                :readonly="readonly"
                style="width:24px"
                aria-label="Menit"
                @input="onMinInput"
                @keydown="onMinKeydown"
                @focus="isFocused = true; emit('focus', $event)"
                @blur="isFocused = false; commitDateTime(); emit('blur', $event)"
              />
            </div>
          </div>
        </div>
      </div>

      <div v-if="!readonly && !disabled" class="his-actions">
        <button
          v-if="clearable && hasValue"
          type="button"
          class="his-icon-btn"
          tabindex="-1"
          title="Hapus tanggal & jam"
          @click.stop="handleClear"
        >
          <X :size="14" :stroke-width="2.4" />
        </button>
        <button type="button" class="his-step-pill" @click="shiftMinutes(-stepMinutes)">-{{ stepMinutes }}m</button>
        <button type="button" class="his-step-pill" @click="shiftMinutes(stepMinutes)">+{{ stepMinutes }}m</button>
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
