import { computed, onUnmounted, reactive, ref, shallowRef, watch, type ComputedRef, type Ref } from 'vue';

export interface HeaderSearchAdvancedField {
  key: string;
  label: string;
  placeholder?: string;
  type?: 'text' | 'select';
  options?: Array<{ value: string; label: string }>;
}

export interface HeaderSearchOptions {
  placeholder: string | (() => string);
  enabled?: boolean | (() => boolean);
  scopeKey?: () => string;
  advancedTitle?: string;
  advancedSubtitle?: string;
  advancedFields?: HeaderSearchAdvancedField[] | (() => HeaderSearchAdvancedField[]);
  advancedValues?: Record<string, string>;
  advancedMatchCount?: () => number;
}

export interface HeaderSearchBinding {
  placeholder: ComputedRef<string>;
  enabled: ComputedRef<boolean>;
  query: Ref<string>;
  advancedTitle: string;
  advancedSubtitle: string;
  advancedFields: ComputedRef<HeaderSearchAdvancedField[]>;
  advancedValues: Record<string, string>;
  advancedMatchCount: ComputedRef<number | null>;
}

export const PATIENT_ADVANCE_SEARCH_FIELDS: HeaderSearchAdvancedField[] = [
  { key: 'name', label: 'Nama Pasien', placeholder: 'Ketik nama panggilan / lengkap...' },
  { key: 'address', label: 'Alamat / Jalan', placeholder: 'Mis. Jl. Melati, blok, desa...' },
  { key: 'birth_date', label: 'Tgl / Tahun Lahir', placeholder: 'Mis. 1990 atau 1990-05-14...' },
  { key: 'phone', label: 'No. HP / WhatsApp', placeholder: 'Mis. 0812...' },
  {
    key: 'gender',
    label: 'Jenis Kelamin',
    type: 'select',
    options: [
      { value: '', label: 'Semua' },
      { value: 'L', label: 'Laki-laki' },
      { value: 'P', label: 'Perempuan' },
    ],
  },
  { key: 'nik', label: 'No. KTP / BPJS (Jika Ada)', placeholder: 'Ketik sebagian digit...' },
];

export function createPatientAdvanceFilterState(): Record<string, string> {
  return reactive<Record<string, string>>({
    name: '',
    address: '',
    birth_date: '',
    phone: '',
    gender: '',
    nik: '',
  });
}

export function clearHeaderAdvancedValues(values: Record<string, string> | undefined | null) {
  if (!values) return;
  for (const key of Object.keys(values)) {
    values[key] = '';
  }
}

export function hasActiveAdvancedValues(values: Record<string, string> | undefined | null): boolean {
  if (!values) return false;
  return Object.values(values).some((val) => Boolean(String(val ?? '').trim()));
}

// shallowRef prevents Vue from deep-unwrapping the nested Refs inside the binding object.
export const activeHeaderSearch = shallowRef<HeaderSearchBinding | null>(null);

let activeOwnerId = 0;

/**
 * Registers contextual table search in the global AppHeader for the active page.
 * Supports dynamic placeholder per tab, conditional hiding on form tabs, tab-scoped query reset,
 * and optional Advance multi-field search criteria.
 */
export function useHeaderSearch(input: string | HeaderSearchOptions): Ref<string> {
  const ownerId = ++activeOwnerId;
  const opts: HeaderSearchOptions = typeof input === 'string' ? { placeholder: input } : input;
  const query = ref('');
  const advancedValues = opts.advancedValues ?? reactive<Record<string, string>>({});

  const placeholder = computed(() =>
    typeof opts.placeholder === 'function' ? opts.placeholder() : opts.placeholder,
  );
  const enabled = computed(() =>
    opts.enabled === undefined
      ? true
      : typeof opts.enabled === 'function'
        ? opts.enabled()
        : opts.enabled,
  );
  const advancedFields = computed(() =>
    !opts.advancedFields
      ? []
      : typeof opts.advancedFields === 'function'
        ? opts.advancedFields()
        : opts.advancedFields,
  );
  const advancedMatchCount = computed(() =>
    opts.advancedMatchCount ? opts.advancedMatchCount() : null,
  );

  if (opts.scopeKey) {
    watch(opts.scopeKey, () => {
      query.value = '';
      clearHeaderAdvancedValues(advancedValues);
    });
  }

  activeHeaderSearch.value = {
    placeholder,
    enabled,
    query,
    advancedTitle: opts.advancedTitle || 'Mode Advance · Pencarian Spesifik',
    advancedSubtitle:
      opts.advancedSubtitle ||
      'Kombinasikan field spesifik untuk menemukan data dengan lebih akurat.',
    advancedFields,
    advancedValues,
    advancedMatchCount,
  };

  onUnmounted(() => {
    if (activeOwnerId === ownerId) {
      activeHeaderSearch.value = null;
    }
  });

  return query;
}

/**
 * Mencocokkan query multi-kata terhadap kombinasi beberapa field (urutan bebas).
 */
export function matchesSearchQuery(query: string, ...fields: Array<unknown>): boolean {
  const tokens = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
  if (!tokens.length) return true;
  const haystack = fields
    .map((val) => (val === null || val === undefined ? '' : String(val)))
    .join(' ')
    .toLowerCase();
  return tokens.every((token) => haystack.includes(token));
}

/**
 * Mencocokkan pasien dengan kombinasi pencarian cepat + kriteria Mode Advance
 * (nama, alamat, tgl lahir, no. HP, gender, dan KTP/BPJS opsional).
 */
export function matchesPatientAdvance(
  patient: any,
  query: string,
  adv: Record<string, string>,
  extraHaystack: Array<unknown> = [],
): boolean {
  const advActive = hasActiveAdvancedValues(adv);
  if (advActive && !patient) return false;

  if (adv.name?.trim() && !matchesSearchQuery(adv.name, patient?.name)) return false;
  if (adv.address?.trim() && !matchesSearchQuery(adv.address, patient?.address)) return false;
  if (adv.birth_date?.trim() && !matchesSearchQuery(adv.birth_date, patient?.birth_date)) return false;
  if (adv.phone?.trim() && !matchesSearchQuery(adv.phone, patient?.phone)) return false;
  if (adv.gender && patient?.gender !== adv.gender) return false;
  if (adv.nik?.trim() && !matchesSearchQuery(adv.nik, patient?.nik, patient?.bpjs_number)) return false;

  if (!query.trim()) return true;

  const baseFields: Array<unknown> = [
    patient?.mrn,
    patient?.name,
    patient?.nik,
    patient?.bpjs_number,
    patient?.phone,
    ...(adv.address?.trim() ? [] : [patient?.address]),
    ...extraHaystack,
  ];
  return matchesSearchQuery(query, ...baseFields);
}
