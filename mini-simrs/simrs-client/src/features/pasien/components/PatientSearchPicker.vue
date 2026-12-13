<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { ArrowLeftRight, Check, ChevronsUpDown, Plus, Search, User, X } from 'lucide-vue-next';
import {
  formatPatientAge,
  type PatientFilterField,
  type PatientSearchCriteria,
  type usePatientLookup,
} from '../composables/usePatientLookup';

interface ExtraFilterRow {
  id: number;
  field: PatientFilterField;
  value: string;
}

const FILTER_FIELD_META: Array<{ value: PatientFilterField; label: string; shortLabel: string; placeholder: string }> = [
  { value: 'address', label: 'Alamat', shortLabel: 'Alamat', placeholder: 'Ketik jalan, blok, atau desa (mis. Selamet)...' },
  { value: 'nik', label: 'No. KTP', shortLabel: 'No. KTP', placeholder: 'Ketik sebagian atau 16 digit No. KTP...' },
  { value: 'phone', label: 'No. HP', shortLabel: 'No. HP', placeholder: 'Ketik no. HP / WhatsApp...' },
  { value: 'birth_date', label: 'Tgl Lahir', shortLabel: 'Tgl Lahir', placeholder: 'Ketik tahun atau tgl (mis. 1968 atau 1990-05)...' },
];

const modelValue = defineModel<string | number>({ default: '' });

const props = withDefaults(
  defineProps<{
    lookup: ReturnType<typeof usePatientLookup>;
    label?: string;
    allowCreate?: boolean;
  }>(),
  {
    label: 'Cari Pasien (Nama / No. RM / No. KTP)',
    allowCreate: false,
  },
);

const emit = defineEmits<{
  create: [];
}>();

const cardRef = ref<HTMLElement | null>(null);
const popoverRef = ref<HTMLElement | null>(null);
const fieldMenuRef = ref<HTMLElement | null>(null);
const primaryInputRef = ref<HTMLInputElement | null>(null);
const ruleInputRefs = ref<Record<number, HTMLInputElement | null>>({});
const fieldBtnRefs = ref<Record<number, HTMLElement | null>>({});

const primaryQuery = ref('');
const extraFilters = ref<ExtraFilterRow[]>([]);
const isOpen = ref(false);
const openFieldMenuId = ref<number | null>(null);
const menuStyle = ref<Record<string, string>>({});
const fieldMenuStyle = ref<Record<string, string>>({});
let nextRuleId = 1;

const selectedPatient = computed(() => props.lookup.findById(modelValue.value));

const usedFields = computed(() => new Set(extraFilters.value.map((r) => r.field)));
const availableFields = computed(() => FILTER_FIELD_META.filter((m) => !usedFields.value.has(m.value)));

const activeRuleForMenu = computed(
  () => extraFilters.value.find((r) => r.id === openFieldMenuId.value) || null,
);

const criteria = computed<PatientSearchCriteria>(() => {
  const res: PatientSearchCriteria = { q: primaryQuery.value };
  for (const row of extraFilters.value) {
    const v = row.value.trim();
    if (!v) continue;
    res[row.field] = res[row.field] ? `${res[row.field]} ${v}` : v;
  }
  return res;
});

const matchingPatients = computed(() => props.lookup.filterPatients(criteria.value));

const hasActiveQuery = computed(
  () => Boolean(primaryQuery.value.trim()) || extraFilters.value.some((r) => Boolean(r.value.trim())),
);

function fieldMeta(field: PatientFilterField) {
  return FILTER_FIELD_META.find((m) => m.value === field) || FILTER_FIELD_META[0];
}

function patientPrimarySubLine(p: any): string {
  const parts: string[] = [];
  parts.push(p.address ? p.address : 'Alamat belum diisi');
  if (p.phone) parts.push(p.phone);
  if (p.nik) parts.push(`KTP: ${p.nik}`);
  return parts.join(' • ');
}

function patientDemoBadge(p: any): string {
  const gender = p.gender === 'P' ? 'P' : 'L';
  const age = formatPatientAge(p.birth_date);
  const dob = p.birth_date ? String(p.birth_date).slice(0, 10) : '';
  return [gender, age || dob].filter(Boolean).join(', ');
}

function selectedBirthDisplay(p: any): string {
  const gender = p.gender === 'P' ? 'Perempuan' : 'Laki-laki';
  const age = formatPatientAge(p.birth_date);
  const dob = p.birth_date ? String(p.birth_date).slice(0, 10) : '';
  return [gender, age ? `${age}${dob ? ` (${dob})` : ''}` : dob].filter(Boolean).join(', ');
}

function selectedContactDisplay(p: any): string {
  const parts = [p.nik ? p.nik : '', p.phone ? p.phone : ''].filter(Boolean);
  return parts.length ? parts.join(' • ') : '-';
}

function selectedPhotoUrl(p: any): string {
  return String(p?.photo_url || p?.avatar_url || '').trim();
}

function updateMenuPosition() {
  const el = cardRef.value;
  if (!el) return;
  const rect = el.getBoundingClientRect();
  const spaceBelow = window.innerHeight - rect.bottom;
  const openAbove = spaceBelow < 240 && rect.top > spaceBelow;
  menuStyle.value = {
    left: `${Math.max(8, rect.left)}px`,
    width: `${Math.max(rect.width, 280)}px`,
    ...(openAbove
      ? { bottom: `${window.innerHeight - rect.top + 6}px` }
      : { top: `${rect.bottom + 6}px` }),
  };
}

function updateFieldMenuPosition(ruleId: number) {
  const btn = fieldBtnRefs.value[ruleId];
  if (!btn) return;
  const rect = btn.getBoundingClientRect();
  const spaceBelow = window.innerHeight - rect.bottom;
  const openAbove = spaceBelow < 180 && rect.top > spaceBelow;
  fieldMenuStyle.value = {
    left: `${Math.max(8, rect.left)}px`,
    minWidth: `${Math.max(rect.width, 148)}px`,
    ...(openAbove
      ? { bottom: `${window.innerHeight - rect.top + 4}px` }
      : { top: `${rect.bottom + 4}px` }),
  };
}

async function openResults() {
  openFieldMenuId.value = null;
  isOpen.value = true;
  await nextTick();
  updateMenuPosition();
}

async function toggleFieldMenu(ruleId: number) {
  if (openFieldMenuId.value === ruleId) {
    openFieldMenuId.value = null;
    return;
  }
  isOpen.value = false;
  openFieldMenuId.value = ruleId;
  await nextTick();
  updateFieldMenuPosition(ruleId);
}

function chooseRuleField(ruleId: number, field: PatientFilterField) {
  const rule = extraFilters.value.find((r) => r.id === ruleId);
  if (rule) {
    rule.field = field;
    triggerSearch();
  }
  openFieldMenuId.value = null;
  void openResults();
  nextTick(() => {
    ruleInputRefs.value[ruleId]?.focus();
  });
}

function triggerSearch() {
  props.lookup.search(criteria.value);
}

function addFilterRow(preferredField?: PatientFilterField) {
  const targetField =
    preferredField && !usedFields.value.has(preferredField)
      ? preferredField
      : availableFields.value[0]?.value;
  if (!targetField) return;
  const id = nextRuleId++;
  extraFilters.value.push({ id, field: targetField, value: '' });
  void openResults();
  nextTick(() => {
    updateMenuPosition();
    ruleInputRefs.value[id]?.focus();
  });
}

function removeFilterRow(id: number) {
  if (openFieldMenuId.value === id) openFieldMenuId.value = null;
  extraFilters.value = extraFilters.value.filter((r) => r.id !== id);
  triggerSearch();
  nextTick(() => {
    if (isOpen.value) updateMenuPosition();
  });
}

function selectPatient(patient: any) {
  modelValue.value = patient.id;
  openFieldMenuId.value = null;
  isOpen.value = false;
}

function changePatient() {
  modelValue.value = '';
  void openResults();
  nextTick(() => {
    primaryInputRef.value?.focus();
  });
}

function clearPrimaryQuery() {
  primaryQuery.value = '';
  triggerSearch();
  void openResults();
  nextTick(() => {
    primaryInputRef.value?.focus();
  });
}

function toggleResults() {
  openFieldMenuId.value = null;
  if (isOpen.value) {
    isOpen.value = false;
  } else {
    void openResults();
    nextTick(() => primaryInputRef.value?.focus());
  }
}

function handleDocumentClick(e: MouseEvent) {
  const target = e.target as Node;
  if (openFieldMenuId.value !== null) {
    const insideCard = cardRef.value?.contains(target);
    const insideFieldMenu = fieldMenuRef.value?.contains(target);
    if (!insideCard && !insideFieldMenu) {
      openFieldMenuId.value = null;
    }
  }
  if (!isOpen.value) return;
  if (cardRef.value?.contains(target) || popoverRef.value?.contains(target)) return;
  isOpen.value = false;
}

function handleViewportChange() {
  if (isOpen.value) updateMenuPosition();
  if (openFieldMenuId.value !== null) updateFieldMenuPosition(openFieldMenuId.value);
}

watch(
  () => [primaryQuery.value, extraFilters.value.map((r) => `${r.field}:${r.value}`).join('|')],
  () => {
    if (!selectedPatient.value) {
      triggerSearch();
      if (isOpen.value) {
        nextTick(updateMenuPosition);
      }
    }
  },
);

watch(selectedPatient, (val) => {
  if (val) {
    openFieldMenuId.value = null;
    isOpen.value = false;
  }
});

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
</script>

<template>
  <div class="his-picker-wrap">
    <!-- Opsi C2-A: Header Degradasi + Foto Thumbnail + Hairline Spec Rows -->
    <div v-if="selectedPatient" class="his-picker-c2a">
      <div class="his-picker-c2a-head">
        <span class="his-picker-label">Pasien Terpilih</span>
        <span class="his-picker-rm-pill is-white mono-num">{{ selectedPatient.mrn }}</span>
      </div>

      <div class="his-picker-c2a-body">
        <div class="his-picker-c2a-left">
          <div class="his-picker-thumb" title="Foto pasien">
            <img v-if="selectedPhotoUrl(selectedPatient)" :src="selectedPhotoUrl(selectedPatient)" :alt="`Foto ${selectedPatient.name}`" />
            <template v-else>
              <User :size="23" :stroke-width="1.7" />
              <span>Foto</span>
            </template>
          </div>
          <button
            type="button"
            class="his-picker-swap-btn"
            title="Cari atau ganti pasien lain"
            @click="changePatient"
          >
            <ArrowLeftRight :size="11" />
            <span>Ganti</span>
          </button>
        </div>

        <div class="his-picker-c2a-rows">
          <div class="his-picker-c2a-row is-title">
            <strong class="his-picker-c2a-name">{{ selectedPatient.name }}</strong>
            <span
              class="his-picker-guarantor-text"
              :class="selectedPatient.bpjs_number || selectedPatient.bpjs_no ? 'is-bpjs' : 'is-umum'"
            >
              {{ selectedPatient.bpjs_number || selectedPatient.bpjs_no ? 'Peserta BPJS' : 'Pasien Umum' }}
            </span>
          </div>
          <div class="his-picker-c2a-row">
            <span class="his-picker-c2a-k">Usia / Lahir</span>
            <span class="his-picker-c2a-v" :title="selectedBirthDisplay(selectedPatient)">{{ selectedBirthDisplay(selectedPatient) }}</span>
          </div>
          <div class="his-picker-c2a-row">
            <span class="his-picker-c2a-k">Alamat</span>
            <span class="his-picker-c2a-v" :title="selectedPatient.address || '-'">{{ selectedPatient.address || '-' }}</span>
          </div>
          <div class="his-picker-c2a-row">
            <span class="his-picker-c2a-k">KTP / HP</span>
            <span class="his-picker-c2a-v mono-num" :title="selectedContactDisplay(selectedPatient)">{{ selectedContactDisplay(selectedPatient) }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Search Card + Dynamic Stacked Filters + Floating Results Popover -->
    <template v-else>
      <div ref="cardRef" class="his-picker-card" :class="{ 'is-open': isOpen }">
        <div class="his-picker-primary">
          <div class="his-picker-head">
            <span class="his-picker-label">{{ label }}</span>
            <button
              v-if="availableFields.length > 0"
              type="button"
              class="his-picker-add-btn"
              @click="addFilterRow()"
            >
              <Plus :size="12" />
              <span>Tambah Filter</span>
            </button>
          </div>

          <div class="his-picker-input-row">
            <Search :size="15" class="his-picker-ico" />
            <input
              ref="primaryInputRef"
              v-model="primaryQuery"
              type="text"
              class="his-raw-input his-picker-input"
              autocomplete="off"
              placeholder="Ketik nama, No. RM, atau No. KTP..."
              @focus="openResults"
              @input="openResults"
              @keydown.esc.prevent="isOpen = false"
            />
            <button
              v-if="primaryQuery"
              type="button"
              class="his-picker-clear"
              title="Bersihkan kata kunci"
              @click="clearPrimaryQuery"
            >
              <X :size="12" />
            </button>
            <button
              type="button"
              class="his-picker-toggle"
              :aria-expanded="isOpen"
              title="Tampilkan hasil pencarian pasien"
              @click="toggleResults"
            >
              <ChevronsUpDown :size="14" :class="{ 'is-open': isOpen }" />
            </button>
          </div>
        </div>

        <div v-for="rule in extraFilters" :key="rule.id" class="his-picker-rule-row">
          <button
            :ref="(el) => { fieldBtnRefs[rule.id] = el as HTMLElement | null; }"
            type="button"
            class="his-picker-rule-btn"
            :class="{ 'is-open': openFieldMenuId === rule.id }"
            @click.stop="toggleFieldMenu(rule.id)"
          >
            <span>{{ fieldMeta(rule.field).label }}</span>
            <ChevronsUpDown :size="12" class="his-picker-rule-chev" :class="{ 'is-open': openFieldMenuId === rule.id }" />
          </button>
          <span class="his-picker-rule-sep" aria-hidden="true" />

          <input
            :ref="(el) => { ruleInputRefs[rule.id] = el as HTMLInputElement | null; }"
            v-model="rule.value"
            type="text"
            class="his-raw-input his-picker-rule-input"
            autocomplete="off"
            :placeholder="fieldMeta(rule.field).placeholder"
            @focus="openResults"
            @input="openResults"
            @keydown.esc.prevent="isOpen = false"
          />
          <button
            type="button"
            class="his-picker-clear"
            title="Hapus filter ini"
            @click="removeFilterRow(rule.id)"
          >
            <X :size="12" />
          </button>
        </div>
      </div>

      <!-- Custom Field Selector Popover (Zero Native Select) -->
      <Teleport to="body">
        <div
          v-if="openFieldMenuId !== null && activeRuleForMenu"
          ref="fieldMenuRef"
          class="his-picker-field-menu"
          :style="fieldMenuStyle"
          @keydown.esc.prevent="openFieldMenuId = null"
        >
          <button
            v-for="opt in FILTER_FIELD_META"
            :key="opt.value"
            type="button"
            class="his-picker-field-opt"
            :class="{ 'is-selected': opt.value === activeRuleForMenu.field }"
            :disabled="opt.value !== activeRuleForMenu.field && usedFields.has(opt.value)"
            @mousedown.prevent="chooseRuleField(activeRuleForMenu.id, opt.value)"
          >
            <span>{{ opt.label }}</span>
            <Check v-if="opt.value === activeRuleForMenu.field" :size="13" />
          </button>
        </div>
      </Teleport>

      <!-- Floating Results Panel (like Combobox Popover) -->
      <Teleport to="body">
        <div
          v-if="isOpen"
          ref="popoverRef"
          class="his-picker-floating"
          :style="menuStyle"
          @keydown.esc.prevent="isOpen = false"
        >
          <div
            v-if="hasActiveQuery && matchingPatients.length > 1 && availableFields.length > 0"
            class="his-picker-narrow-bar is-floating"
          >
            <span>Ditemukan <strong>{{ matchingPatients.length }}</strong> pasien cocok. Persempit:</span>
            <div class="his-picker-narrow-chips">
              <button
                v-for="opt in availableFields.slice(0, 2)"
                :key="opt.value"
                type="button"
                class="his-picker-narrow-chip"
                @mousedown.prevent="addFilterRow(opt.value)"
              >
                + {{ opt.shortLabel }}
              </button>
            </div>
          </div>

          <div class="his-picker-floating-head">
            <span>Hasil Pencarian Pasien</span>
            <span class="his-picker-floating-count">{{ matchingPatients.length }} cocok</span>
          </div>

          <div class="his-picker-floating-scroll">
            <div v-if="lookup.searching.value && matchingPatients.length === 0" class="his-picker-empty">
              Mencari data pasien...
            </div>
            <div v-else-if="matchingPatients.length === 0" class="his-picker-empty">
              Tidak ada pasien yang cocok dengan pencarian / filter saat ini.
            </div>
            <div
              v-for="p in matchingPatients"
              :key="p.id"
              class="his-picker-row"
              @mousedown.prevent="selectPatient(p)"
            >
              <div class="his-picker-row-main">
                <div class="his-picker-row-top">
                  <strong class="his-picker-row-name">{{ p.name }}</strong>
                  <span class="his-picker-row-demo">{{ patientDemoBadge(p) }}</span>
                </div>
                <div class="his-picker-row-sub" :title="patientPrimarySubLine(p)">
                  {{ patientPrimarySubLine(p) }}
                </div>
              </div>
              <span class="his-picker-rm-pill mono-num">{{ p.mrn }}</span>
            </div>
          </div>
        </div>
      </Teleport>
    </template>

    <div v-if="allowCreate && !selectedPatient" class="inline-helper-action">
      <span>Pasien belum terdaftar di master RM?</span>
      <button type="button" class="inline-link-btn" @click="emit('create')">+ Daftarkan Pasien Baru</button>
    </div>
  </div>
</template>
