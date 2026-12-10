<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { Search, X } from 'lucide-vue-next';
import type { DynamicMenuItem } from '@/lib/api';
import { resolveMenuIcon } from '@/lib/menuIcons';

const props = withDefaults(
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

const route = useRoute();
const searchQuery = ref('');
const resolveIcon = resolveMenuIcon;

watch(
  () => route.path,
  () => {
    searchQuery.value = '';
  },
);

watch(
  () => props.collapsed,
  (isCollapsed) => {
    if (isCollapsed) {
      searchQuery.value = '';
    }
  },
);

function matchesText(item: DynamicMenuItem, q: string): boolean {
  return (
    item.label.toLowerCase().includes(q) ||
    (item.subtitle ? item.subtitle.toLowerCase().includes(q) : false)
  );
}

function filterMenuTree(items: DynamicMenuItem[], q: string): DynamicMenuItem[] {
  const result: DynamicMenuItem[] = [];
  for (const item of items) {
    if (matchesText(item, q)) {
      result.push(item);
      continue;
    }
    if (item.children && item.children.length > 0) {
      const matchedChildren = filterMenuTree(item.children, q);
      if (matchedChildren.length > 0) {
        result.push({
          ...item,
          children: matchedChildren,
        });
      }
    }
  }
  return result;
}

const filteredMenus = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return props.menus;
  return filterMenuTree(props.menus, q);
});

function clearSearch() {
  searchQuery.value = '';
}
</script>

<template>
  <div v-if="!collapsed" class="sidebar-menu-search">
    <Search :size="13" class="sidebar-menu-search-icon" />
    <input
      v-model="searchQuery"
      type="text"
      class="sidebar-menu-search-input"
      placeholder="Cari menu navigasi..."
      aria-label="Cari menu navigasi"
      @keydown.esc="clearSearch"
    />
    <button
      v-if="searchQuery"
      type="button"
      class="sidebar-menu-search-clear"
      aria-label="Hapus pencarian menu"
      @click="clearSearch"
    >
      <X :size="12" />
    </button>
  </div>

  <nav :class="navClass" :aria-label="ariaLabel">
    <p v-if="!collapsed && searchQuery.trim() && filteredMenus.length === 0" class="sidebar-menu-empty">
      Menu tidak ditemukan.
    </p>

    <template v-for="item in filteredMenus" :key="item.id">
      <!-- Category / Section Header -->
      <div v-if="item.menu_type === 'category'" class="nav-category">
        <p v-if="!collapsed" class="nav-category-label">{{ item.label }}</p>
        <template v-for="sub in item.children || []" :key="sub.id">
          <div v-if="sub.children && sub.children.length > 0" class="nav-group">
            <div class="nav-group-title" :title="collapsed ? sub.label : undefined">
              <span class="nav-icon-bare"><component :is="resolveIcon(sub.icon)" :size="15" /></span>
              <span v-if="!collapsed">{{ sub.label }}</span>
            </div>
            <div class="nav-group-children">
              <RouterLink
                v-for="leaf in sub.children"
                :key="leaf.id"
                :to="leaf.to"
                :class="[linkClass, childLinkClass]"
                :title="collapsed ? leaf.label : undefined"
                @click="clearSearch"
              >
                <span class="nav-icon-bare"><component :is="resolveIcon(leaf.icon)" :size="14" /></span>
                <span v-if="!collapsed">{{ leaf.label }}</span>
              </RouterLink>
            </div>
          </div>
          <RouterLink
            v-else-if="sub.to && sub.to.startsWith('/')"
            :to="sub.to"
            :class="linkClass"
            :title="collapsed ? sub.label : undefined"
            @click="clearSearch"
          >
            <span class="nav-icon-bare"><component :is="resolveIcon(sub.icon)" :size="16" /></span>
            <span v-if="!collapsed">{{ sub.label }}</span>
          </RouterLink>
        </template>
      </div>

      <!-- Folder / Group with children -->
      <div v-else-if="item.children && item.children.length > 0" class="nav-group">
        <div class="nav-group-title" :title="collapsed ? item.label : undefined">
          <span class="nav-icon-bare"><component :is="resolveIcon(item.icon)" :size="15" /></span>
          <span v-if="!collapsed">{{ item.label }}</span>
        </div>
        <div class="nav-group-children">
          <RouterLink
            v-for="child in item.children"
            :key="child.id"
            :to="child.to"
            :class="[linkClass, childLinkClass]"
            :title="collapsed ? child.label : undefined"
            @click="clearSearch"
          >
            <span class="nav-icon-bare"><component :is="resolveIcon(child.icon)" :size="14" /></span>
            <span v-if="!collapsed">{{ child.label }}</span>
          </RouterLink>
        </div>
      </div>

      <!-- Standard single menu item -->
      <RouterLink
        v-else-if="item.to && item.to.startsWith('/')"
        :to="item.to"
        :class="linkClass"
        :title="collapsed ? item.label : undefined"
        @click="clearSearch"
      >
        <span class="nav-icon-bare"><component :is="resolveIcon(item.icon)" :size="16" /></span>
        <span v-if="!collapsed">{{ item.label }}</span>
      </RouterLink>
    </template>
  </nav>
</template>
