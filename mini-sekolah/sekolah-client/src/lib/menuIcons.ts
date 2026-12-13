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
import type { DynamicMenuItem } from '@/lib/api';

export const MENU_ICON_MAP: Record<string, Component> = {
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
  return (name && MENU_ICON_MAP[name]) || LayoutGrid;
}

export interface FlattenedMenuItem {
  id: number;
  label: string;
  subtitle?: string | null;
  to: string;
  category: string;
  icon?: string | null;
  tone?: string;
}

export function flattenNavigableMenus(menus: DynamicMenuItem[]): FlattenedMenuItem[] {
  const result: FlattenedMenuItem[] = [];

  function walk(items: DynamicMenuItem[], trail: string[]) {
    for (const item of items) {
      if (item.children && item.children.length > 0) {
        walk(item.children, [...trail, item.label]);
      } else if (item.to && item.to.startsWith('/')) {
        result.push({
          id: item.id,
          label: item.label,
          subtitle: item.subtitle,
          to: item.to,
          category: trail.join(' / '),
          icon: item.icon,
          tone: item.tone,
        });
      }
    }
  }

  walk(menus, []);
  return result;
}
