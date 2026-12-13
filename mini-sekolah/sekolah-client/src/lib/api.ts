import { reactive } from 'vue';

export interface AssignedRole {
  id: number;
  name: string;
  slug: string;
  is_primary: boolean;
}

export interface DynamicMenuItem {
  id: number;
  label: string;
  menu_type?: 'category' | 'folder' | 'item';
  subtitle?: string | null;
  icon?: string | null;
  tone?: string;
  to: string;
  parent_id?: number | null;
  order_num: number;
  component_key?: string | null;
  children?: DynamicMenuItem[];
}

export interface SchoolUser {
  id: number;
  name: string;
  username?: string | null;
  email: string;
  role: string;
  active_role_id?: number | null;
  role_label: string;
  permissions: string[];
  assigned_roles?: AssignedRole[];
}

export interface PrintEligibility {
  allowed: boolean;
  reason: string | null;
  status: string;
  plan_type: string | null;
  local_balance: number;
  expires_at: string | null;
  connectivity_mode: string;
}

export type PrintDocType = 'queue_ticket' | 'student_rapor' | 'student_card' | 'spp_receipt' | 'service_letter';

export const clientState = reactive<{
  user: SchoolUser | null;
  menus: DynamicMenuItem[];
  loaded: boolean;
  printEligibility: PrintEligibility | null;
  printModalDoc: { type: PrintDocType; facility?: any; payload: any } | null;
}>({
  user: null,
  menus: [],
  loaded: false,
  printEligibility: null,
  printModalDoc: null,
});

let csrfToken: string | null = null;

async function getCsrfToken(): Promise<string> {
  if (csrfToken) return csrfToken;
  const res = await fetch('/api/csrf-token', { credentials: 'include', headers: { Accept: 'application/json' } });
  if (!res.ok) throw new Error('Gagal memuat CSRF token.');
  const data = await res.json();
  csrfToken = data.csrf_token;
  return data.csrf_token;
}

export async function apiFetch<T = any>(url: string, options: RequestInit = {}): Promise<T> {
  const method = (options.method || 'GET').toUpperCase();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.headers as Record<string, string> | undefined),
  };

  if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
    headers['Content-Type'] = 'application/json';
  }
  if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
    headers['X-CSRF-TOKEN'] = await getCsrfToken();
  }

  const res = await fetch(url, { ...options, method, credentials: 'include', headers });
  if (res.status === 419) csrfToken = null;

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const firstErr = data?.errors ? (Object.values(data.errors).flat()[0] as string | undefined) : undefined;
    throw new Error(firstErr || data?.message || `Permintaan gagal (${res.status}).`);
  }

  return data as T;
}

export async function fetchMe(force = false): Promise<SchoolUser | null> {
  if (clientState.loaded && !force && clientState.user) return clientState.user;
  try {
    const res = await apiFetch<{ user: SchoolUser; menus?: DynamicMenuItem[] }>('/api/me');
    clientState.user = res.user;
    clientState.menus = res.menus || [];
    clientState.loaded = true;
    await refreshPrintStatus();
    return res.user;
  } catch {
    clientState.user = null;
    clientState.menus = [];
    clientState.loaded = true;
    clientState.printEligibility = null;
    return null;
  }
}

export async function switchRole(roleId: number): Promise<void> {
  const res = await apiFetch<{ user: SchoolUser; menus?: DynamicMenuItem[] }>('/api/switch-role', {
    method: 'POST',
    body: JSON.stringify({ role_id: roleId }),
  });
  clientState.user = res.user;
  clientState.menus = res.menus || [];
}

export async function refreshPrintStatus(): Promise<void> {
  try {
    clientState.printEligibility = await apiFetch<PrintEligibility>('/api/print/eligibility');
  } catch {
    clientState.printEligibility = null;
  }
}

export function hasPermission(perm: string): boolean {
  return Boolean(clientState.user?.permissions?.includes(perm));
}

export async function logout(): Promise<void> {
  try {
    await apiFetch('/api/logout', { method: 'POST' });
  } finally {
    clientState.user = null;
    clientState.menus = [];
    clientState.loaded = false;
    clientState.printEligibility = null;
    csrfToken = null;
  }
}

export async function executePrint(documentType: PrintDocType, referenceId: number): Promise<void> {
  const res = await apiFetch<{ document_type: PrintDocType; facility?: any; document: any; print_eligibility: PrintEligibility }>('/api/print/document', {
    method: 'POST',
    body: JSON.stringify({ document_type: documentType, reference_id: referenceId }),
  });
  clientState.printEligibility = res.print_eligibility;
  clientState.printModalDoc = {
    type: res.document_type || documentType,
    facility: res.facility,
    payload: res.document,
  };
}

export function formatIdr(amount: number): string {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
}
