import { reactive } from 'vue';

export interface SimrsUser {
  id: number;
  name: string;
  email: string;
  role: string;
  role_label: string;
  permissions: string[];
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

export type PrintDocType = 'queue_ticket' | 'soap_resume' | 'pharmacy_label' | 'billing_receipt';

export const clientState = reactive<{
  user: SimrsUser | null;
  loaded: boolean;
  printEligibility: PrintEligibility | null;
  printModalDoc: { type: PrintDocType; payload: any } | null;
}>({
  user: null,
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

  if (options.body && !headers['Content-Type']) {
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

export async function fetchMe(force = false): Promise<SimrsUser | null> {
  if (clientState.loaded && !force && clientState.user) return clientState.user;
  try {
    const res = await apiFetch<{ user: SimrsUser }>('/api/me');
    clientState.user = res.user;
    clientState.loaded = true;
    await refreshPrintStatus();
    return res.user;
  } catch {
    clientState.user = null;
    clientState.loaded = true;
    clientState.printEligibility = null;
    return null;
  }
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
    clientState.loaded = false;
    clientState.printEligibility = null;
    csrfToken = null;
  }
}

export async function executePrint(documentType: PrintDocType, referenceId: number): Promise<void> {
  const res = await apiFetch<{ document_type: PrintDocType; document: any; print_eligibility: PrintEligibility }>('/api/print/document', {
    method: 'POST',
    body: JSON.stringify({ document_type: documentType, reference_id: referenceId }),
  });
  clientState.printEligibility = res.print_eligibility;
  clientState.printModalDoc = { type: res.document_type || documentType, payload: res.document };
}

export function formatIdr(amount: number): string {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
}
