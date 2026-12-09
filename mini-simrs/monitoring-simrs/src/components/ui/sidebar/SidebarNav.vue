<script setup lang="ts">
import type { Component } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Activity,
  Building2,
  CalendarClock,
  CreditCard,
  FileSearch,
  Folder,
  KeyRound,
  LayoutDashboard,
  LayoutGrid,
  Package,
  Pill,
  ScrollText,
  ShieldCheck,
  ShoppingBag,
  Stethoscope,
  Users,
} from 'lucide-vue-next';
import type { DynamicMenuItem } from '@/lib/api';

withDefaults(
  defineProps<{
    menus: DynamicMenuItem[];
    navClass?: string;
    linkClass?: string;
    childLinkClass?: string;
    ariaLabel?: string;
    collapsed?: boolean;
  }>(),
  {
    navClass: '',
    linkClass: 'nav-link',
    childLinkClass: 'nav-link--child',
    ariaLabel: 'Navigasi Utama',
    collapsed: false,
  },
);

const iconMap: Record<string, Component> = {
  Activity,
  Building2,
  CalendarClock,
  CreditCard,
  FileSearch,
  Folder,
  KeyRound,
  LayoutDashboard,
  LayoutGrid,
  Package,
  Pill,
  ScrollText,
  ShieldCheck,
  ShoppingBag,
  Stethoscope,
  Users,
};

function resolveIcon(name?: string | null): Component {
  return (name && iconMap[name]) || LayoutGrid;
}
</script>

<template>
  <nav :class="navClass" :aria-label="ariaLabel">
    <template v-for="item in menus" :key="item.id">
      <!-- Category / Section Header -->
      <div v-if="item.menu_type === 'category'" class="nav-category">
        <p class="nav-category-label">{{ item.label }}</p>
        <template v-for="sub in item.children || []" :key="sub.id">
          <div v-if="sub.children && sub.children.length > 0" class="nav-group">
            <div class="nav-group-title">
              <span class="nav-icon-bare"><component :is="resolveIcon(sub.icon)" :size="15" /></span>
              <span>{{ sub.label }}</span>
            </div>
            <div class="nav-group-children">
              <RouterLink
                v-for="leaf in sub.children"
                :key="leaf.id"
                :to="leaf.to"
                :class="[linkClass, childLinkClass]"
              >
                <span class="nav-icon-bare"><component :is="resolveIcon(leaf.icon)" :size="14" /></span>
                <span>{{ leaf.label }}</span>
              </RouterLink>
            </div>
          </div>
          <RouterLink v-else-if="sub.to && sub.to.startsWith('/')" :to="sub.to" :class="linkClass" :title="collapsed ? sub.label : undefined">
            <span class="nav-icon-bare"><component :is="resolveIcon(sub.icon)" :size="16" /></span>
            <span v-if="!collapsed">{{ sub.label }}</span>
          </RouterLink>
        </template>
      </div>

      <!-- Folder / Group with children -->
      <div v-else-if="item.children && item.children.length > 0" class="nav-group">
        <div class="nav-group-title">
          <span class="nav-icon-bare"><component :is="resolveIcon(item.icon)" :size="15" /></span>
          <span>{{ item.label }}</span>
        </div>
        <div class="nav-group-children">
          <RouterLink
            v-for="child in item.children"
            :key="child.id"
            :to="child.to"
            :class="[linkClass, childLinkClass]"
          >
            <span class="nav-icon-bare"><component :is="resolveIcon(child.icon)" :size="14" /></span>
            <span>{{ child.label }}</span>
          </RouterLink>
        </div>
      </div>

      <!-- Standard single menu item -->
      <RouterLink v-else-if="item.to && item.to.startsWith('/')" :to="item.to" :class="linkClass" :title="collapsed ? item.label : undefined">
        <span class="nav-icon-bare"><component :is="resolveIcon(item.icon)" :size="16" /></span>
        <span v-if="!collapsed">{{ item.label }}</span>
      </RouterLink>
    </template>
  </nav>
</template>
