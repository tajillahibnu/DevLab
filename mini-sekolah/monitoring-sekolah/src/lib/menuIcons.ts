import type { Component } from 'vue';
import {
  Activity,
  BookOpen,
  Building2,
  CalendarClock,
  CreditCard,
  FileSearch,
  Folder,
  GraduationCap,
  KeyRound,
  LayoutDashboard,
  LayoutGrid,
  Package,
  School,
  ScrollText,
  ShieldCheck,
  Users,
} from 'lucide-vue-next';
import type { DynamicMenuItem } from './api';

export const menuIconMap: Record<string, Component> = {
  Activity,
  BookOpen,
  Building2,
  CalendarClock,
  CreditCard,
  FileSearch,
  Folder,
  GraduationCap,
  KeyRound,
  LayoutDashboard,
  LayoutGrid,
  Package,
  School,
  ScrollText,
  ShieldCheck,
  Users,
};

export function resolveMenuIcon(name?: string | null): Component {
  return (name && menuIconMap[name]) || LayoutGrid;
}

export interface ActiveMenuMeta {
  category: string;
  icon: string | null;
  tone: string;
  title: string | null;
}

export function resolveActiveMenuMeta(menus: DynamicMenuItem[], path: string): ActiveMenuMeta {
  for (const m of menus) {
    if (m.to === path) {
      return {
        category: '',
        icon: m.icon || null,
        tone: m.tone || 'blue',
        title: m.label || null,
      };
    }
    if (m.children?.length) {
      for (const c of m.children) {
        if (c.to === path) {
          return {
            category: m.label,
            icon: c.icon || null,
            tone: c.tone || m.tone || 'blue',
            title: c.label || null,
          };
        }
        const leaf = c.children?.find((l) => l.to === path);
        if (leaf) {
          return {
            category: `${m.label} / ${c.label}`,
            icon: leaf.icon || null,
            tone: leaf.tone || c.tone || m.tone || 'blue',
            title: leaf.label || null,
          };
        }
      }
    }
  }
  return { category: '', icon: null, tone: 'blue', title: null };
}

export interface FlatMenuEntry {
  id: number;
  label: string;
  subtitle?: string | null;
  category: string;
  to: string;
  icon?: string | null;
  tone?: string;
}

export function flattenNavigableMenus(menus: DynamicMenuItem[], parentCategory = ''): FlatMenuEntry[] {
  const result: FlatMenuEntry[] = [];
  for (const item of menus) {
    if (item.menu_type === 'category') {
      result.push(...flattenNavigableMenus(item.children || [], item.label));
      continue;
    }
    if (item.children?.length) {
      const nextCategory = parentCategory ? `${parentCategory} / ${item.label}` : item.label;
      result.push(...flattenNavigableMenus(item.children, nextCategory));
      continue;
    }
    if (item.to && item.to.startsWith('/')) {
      result.push({
        id: item.id,
        label: item.label,
        subtitle: item.subtitle,
        category: parentCategory || 'Monitoring Sekolah',
        to: item.to,
        icon: item.icon,
        tone: item.tone || 'blue',
      });
    }
  }
  return result;
}
