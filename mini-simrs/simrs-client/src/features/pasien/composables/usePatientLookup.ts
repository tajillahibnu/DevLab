import { computed, onUnmounted, ref } from 'vue';
import type { AppSelectOption } from '@/components/ui';
import { apiFetch } from '@/lib/api';
import { matchesSearchQuery } from '@/lib/headerSearch';

export type PatientFilterField = 'address' | 'nik' | 'phone' | 'birth_date';

export interface PatientSearchCriteria {
  q?: string;
  address?: string;
  nik?: string;
  phone?: string;
  birth_date?: string;
}

export function formatPatientAge(value?: string | null): string {
  if (!value) return '';
  const dob = new Date(String(value));
  if (Number.isNaN(dob.getTime())) return '';
  const now = new Date();
  let age = now.getUTCFullYear() - dob.getUTCFullYear();
  const monthDiff = now.getUTCMonth() - dob.getUTCMonth();
  if (monthDiff < 0 || (monthDiff === 0 && now.getUTCDate() < dob.getUTCDate())) {
    age -= 1;
  }
  return age >= 0 ? `${age} thn` : '';
}

export function formatPatientDisambiguator(p: any): string {
  if (!p) return '';
  const genderLabel = p.gender === 'P' ? 'Perempuan' : 'Laki-laki';
  const age = formatPatientAge(p.birth_date);
  const dob = p.birth_date ? String(p.birth_date).slice(0, 10) : '';
  const demographic = [genderLabel, age ? `${age}${dob ? ` (${dob})` : ''}` : dob].filter(Boolean).join(', ');
  return [
    p.address ? p.address : 'Alamat belum diisi',
    demographic,
    p.phone ? `HP: ${p.phone}` : '',
    p.nik ? `KTP: ${p.nik}` : '',
    p.bpjs_number || p.bpjs_no ? `BPJS: ${p.bpjs_number || p.bpjs_no}` : '',
  ]
    .filter(Boolean)
    .join(' • ');
}

/**
 * Shared patient lookup composable supporting instant client-side + debounced backend
 * search across No. RM, nama, alamat, No. KTP (NIK), BPJS, telepon, dan tanggal lahir,
 * dengan pemisahan filter bertingkat agar nama & alamat mirip tidak saling bercampur.
 */
export function usePatientLookup() {
  const patients = ref<any[]>([]);
  const searching = ref(false);
  let searchTimer: ReturnType<typeof setTimeout> | null = null;
  let activeRequestId = 0;

  function mergePatients(incoming: any[], prepend = false) {
    const map = new Map<number, any>();
    const ordered = prepend ? [...incoming, ...patients.value] : [...patients.value, ...incoming];
    for (const item of ordered) {
      if (!item || !item.id) continue;
      if (!map.has(item.id)) {
        map.set(item.id, item);
      } else if (!prepend) {
        map.set(item.id, { ...map.get(item.id), ...item });
      }
    }
    patients.value = Array.from(map.values());
  }

  function setPatients(list: any[]) {
    patients.value = Array.isArray(list) ? [...list] : [];
  }

  function prependPatient(patient: any) {
    if (!patient?.id) return;
    mergePatients([patient], true);
  }

  function search(input: string | PatientSearchCriteria, legacyAddress = '') {
    const criteria: PatientSearchCriteria =
      typeof input === 'string' ? { q: input, address: legacyAddress } : input;

    if (searchTimer) clearTimeout(searchTimer);

    searchTimer = setTimeout(async () => {
      const reqId = ++activeRequestId;
      searching.value = true;
      try {
        const params = new URLSearchParams();
        if (criteria.q?.trim()) params.set('q', criteria.q.trim());
        if (criteria.address?.trim()) params.set('address', criteria.address.trim());
        if (criteria.nik?.trim()) params.set('nik', criteria.nik.trim());
        if (criteria.phone?.trim()) params.set('phone', criteria.phone.trim());
        if (criteria.birth_date?.trim()) params.set('birth_date', criteria.birth_date.trim());

        const qs = params.toString();
        const res = await apiFetch<{ patients: any[] }>(`/api/patients${qs ? `?${qs}` : ''}`);
        if (reqId !== activeRequestId) return;
        mergePatients(res.patients || [], true);
      } catch {
        // Biarkan opsi lokal tetap tersedia jika pencarian jaringan gagal sementara.
      } finally {
        if (reqId === activeRequestId) {
          searching.value = false;
        }
      }
    }, 220);
  }

  function filterPatients(criteria: PatientSearchCriteria): any[] {
    const q = criteria.q?.trim() || '';
    const address = criteria.address?.trim() || '';
    const nik = criteria.nik?.trim() || '';
    const phone = criteria.phone?.trim() || '';
    const birthDate = criteria.birth_date?.trim() || '';

    return patients.value.filter((p) => {
      if (address && !matchesSearchQuery(address, p.address)) return false;
      if (nik && !matchesSearchQuery(nik, p.nik)) return false;
      if (phone && !matchesSearchQuery(phone, p.phone)) return false;
      if (birthDate && !matchesSearchQuery(birthDate, p.birth_date ? String(p.birth_date).slice(0, 10) : '')) return false;

      if (!q) return true;
      return address
        ? matchesSearchQuery(q, p.mrn, p.name, p.nik, p.bpjs_number || p.bpjs_no, p.phone)
        : matchesSearchQuery(q, p.mrn, p.name, p.address, p.nik, p.bpjs_number || p.bpjs_no, p.phone);
    });
  }

  function findById(patientId: string | number | null | undefined): any | null {
    if (!patientId) return null;
    return patients.value.find((item) => Number(item.id) === Number(patientId)) || null;
  }

  function buildOptions(addressFilter = ''): AppSelectOption[] {
    return filterPatients({ address: addressFilter }).map((p) => {
      const identityText = `${p.mrn || ''} ${p.name || ''} ${p.nik || ''} ${p.bpjs_number || p.bpjs_no || ''} ${p.phone || ''}`;
      return {
        value: p.id,
        label: `${p.mrn} — ${p.name}`,
        subtitle: formatPatientDisambiguator(p),
        searchText: addressFilter.trim() ? identityText : `${identityText} ${p.address || ''}`,
        raw: p,
      };
    });
  }

  const options = computed<AppSelectOption[]>(() => buildOptions());

  function summaryText(patientId: string | number | null | undefined): string {
    const p = findById(patientId);
    if (!p) return '';
    return [p.mrn ? `No. RM: ${p.mrn}` : '', formatPatientDisambiguator(p)].filter(Boolean).join(' • ');
  }

  onUnmounted(() => {
    if (searchTimer) clearTimeout(searchTimer);
  });

  return {
    patients,
    searching,
    options,
    setPatients,
    prependPatient,
    search,
    filterPatients,
    findById,
    buildOptions,
    summaryText,
  };
}
