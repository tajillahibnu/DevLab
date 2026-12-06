import { reactive } from 'vue';

export interface Organization {
  id: number;
  code: string;
  name: string;
  facility_type: 'klinik' | 'rs';
  email: string | null;
  phone: string | null;
  address: string | null;
  is_active: boolean;
  notes: string | null;
  installations_count?: number;
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: string;
  role_label: string;
  organization_id: number | null;
  organization?: Organization | null;
  is_active: boolean;
  permissions: string[];
}

export const authState = reactive<{
  user: AuthUser | null;
  loaded: boolean;
}>({
  user: null,
  loaded: false,
});

let cachedCsrfToken: string | null = null;

export function clearCsrfToken(): void {
  cachedCsrfToken = null;
}

async function getCsrfToken(): Promise<string> {
  if (cachedCsrfToken) return cachedCsrfToken;
  const res = await fetch('/api/csrf-token', {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  });
  if (!res.ok) throw new Error('Gagal menginisialisasi token CSRF.');
  const data = await res.json();
  cachedCsrfToken = data.csrf_token;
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

  const response = await fetch(url, {
    ...options,
    method,
    credentials: 'include',
    headers,
  });

  if (response.status === 419) {
    cachedCsrfToken = null;
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const firstFieldError = data?.errors
      ? (Object.values(data.errors).flat()[0] as string | undefined)
      : undefined;
    throw new Error(firstFieldError || data?.message || `Permintaan gagal (${response.status}).`);
  }

  return data as T;
}

export async function fetchMe(force = false): Promise<AuthUser | null> {
  if (authState.loaded && !force && authState.user) {
    return authState.user;
  }

  try {
    const data = await apiFetch<{ user: AuthUser }>('/api/me');
    authState.user = data.user;
    authState.loaded = true;
    return data.user;
  } catch {
    authState.user = null;
    authState.loaded = true;
    return null;
  }
}

export function hasPermission(permission: string): boolean {
  return Boolean(authState.user?.permissions?.includes(permission));
}

export async function logout(): Promise<void> {
  try {
    await apiFetch('/api/logout', { method: 'POST' });
  } finally {
    authState.user = null;
    authState.loaded = false;
    cachedCsrfToken = null;
  }
}

export function formatIdr(amount: number): string {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(amount);
}

export function formatDateTime(value: string | null | undefined): string {
  if (!value) return '—';
  return new Date(value).toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}
