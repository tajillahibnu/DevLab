import { reactive } from 'vue';

export interface Organization {
  id: number;
  code: string;
  npsn: string | null;
  name: string;
  school_level: 'sd' | 'smp' | 'sma' | 'smk' | 'yayasan';
  email: string | null;
  phone: string | null;
  address: string | null;
  is_active: boolean;
  notes: string | null;
  installations_count?: number;
}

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

export interface AuthUser {
  id: number;
  name: string;
  username?: string | null;
  email: string;
  role: string;
  active_role_id?: number | null;
  role_label: string;
  organization_id: number | null;
  organization?: Organization | null;
  is_active: boolean;
  permissions: string[];
  assigned_roles?: AssignedRole[];
}

export const authState = reactive<{
  user: AuthUser | null;
  menus: DynamicMenuItem[];
  loaded: boolean;
}>({
  user: null,
  menus: [],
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
    const data = await apiFetch<{ user: AuthUser; menus?: DynamicMenuItem[] }>('/api/me');
    authState.user = data.user;
    authState.menus = data.menus || [];
    authState.loaded = true;
    return data.user;
  } catch {
    authState.user = null;
    authState.menus = [];
    authState.loaded = true;
    return null;
  }
}

export async function switchRole(roleId: number): Promise<void> {
  const data = await apiFetch<{ user: AuthUser; menus?: DynamicMenuItem[] }>('/api/switch-role', {
    method: 'POST',
    body: JSON.stringify({ role_id: roleId }),
  });
  authState.user = data.user;
  authState.menus = data.menus || [];
}

export function hasPermission(permission: string): boolean {
  return Boolean(authState.user?.permissions?.includes(permission));
}

export async function logout(): Promise<void> {
  try {
    await apiFetch('/api/logout', { method: 'POST' });
  } finally {
    authState.user = null;
    authState.menus = [];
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
