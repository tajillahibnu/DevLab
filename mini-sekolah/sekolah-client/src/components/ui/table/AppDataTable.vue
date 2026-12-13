<script setup lang="ts" generic="T extends Record<string, any> = Record<string, any>">
import { computed } from 'vue';

export interface AppTreeRow<Item = any> {
  item: Item;
  depth: number;
  hasChildren: boolean;
  isExpanded: boolean;
}

const expandedIds = defineModel<Set<string | number>>('expandedIds', {
  default: () => new Set(),
});

const props = withDefaults(
  defineProps<{
    title?: string;
    badge?: string;
    isEmpty?: boolean;
    emptyText?: string;
    shownCount?: number;
    totalCount?: number;
    hasMore?: boolean;
    itemLabel?: string;
    treeItems?: T[];
    rowKey?: string;
    childrenKey?: string;
    setSentinel?: (el: HTMLElement | null) => void;
  }>(),
  {
    title: '',
    badge: '',
    isEmpty: false,
    emptyText: 'Belum ada data yang tersedia.',
    itemLabel: 'data',
    rowKey: 'id',
    childrenKey: 'children',
  },
);

function getRowId(item: T): string | number {
  return item[props.rowKey];
}

function toggleExpand(id: string | number) {
  const next = new Set(expandedIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedIds.value = next;
}

function expandAll() {
  if (!props.treeItems) return;
  const next = new Set<string | number>();
  const walk = (list: T[]) => {
    for (const item of list) {
      const children = item[props.childrenKey] as T[] | undefined;
      if (children && children.length > 0) {
        next.add(getRowId(item));
        walk(children);
      }
    }
  };
  walk(props.treeItems);
  expandedIds.value = next;
}

function collapseAll() {
  expandedIds.value = new Set();
}

const flattenedTreeRows = computed<AppTreeRow<T>[]>(() => {
  if (!props.treeItems) return [];
  const rows: AppTreeRow<T>[] = [];
  const walk = (list: T[], depth: number) => {
    for (const item of list) {
      const children = (item[props.childrenKey] as T[] | undefined) ?? [];
      const hasChildren = children.length > 0;
      const isExpanded = hasChildren && expandedIds.value.has(getRowId(item));
      rows.push({ item, depth, hasChildren, isExpanded });
      if (isExpanded) {
        walk(children, depth + 1);
      }
    }
  };
  walk(props.treeItems, 0);
  return rows;
});

const computedIsEmpty = computed(() =>
  props.treeItems ? flattenedTreeRows.value.length === 0 : props.isEmpty,
);

defineExpose({ toggleExpand, expandAll, collapseAll });
</script>

<template>
  <div class="card tbl-card">
    <div v-if="title || $slots['head-actions']" class="tbl-card-head">
      <div class="tbl-card-head-left">
        <h3 v-if="title">{{ title }}</h3>
      </div>
      <div v-if="$slots['head-actions']" class="tbl-card-head-right">
        <slot
          name="head-actions"
          :expand-all="expandAll"
          :collapse-all="collapseAll"
          :has-expanded="expandedIds.size > 0"
        />
      </div>
    </div>

    <slot name="filters" />

    <div class="tbl-scroll-box">
      <table v-if="!computedIsEmpty" class="tbl" :class="{ 'tbl-desktop': Boolean($slots.mobile) }">
        <thead v-if="$slots.head">
          <slot name="head" />
        </thead>
        <tbody>
          <slot
            name="body"
            :rows="flattenedTreeRows"
            :toggle-expand="toggleExpand"
          />
        </tbody>
      </table>

      <div v-if="!computedIsEmpty && $slots.mobile" class="m-card-list">
        <slot
          name="mobile"
          :rows="flattenedTreeRows"
          :toggle-expand="toggleExpand"
        />
      </div>

      <div v-if="computedIsEmpty" class="tbl-empty-state">
        <slot name="empty">
          <p>{{ emptyText }}</p>
        </slot>
      </div>

      <div
        v-if="$slots.footer || (shownCount !== undefined && totalCount !== undefined)"
        :ref="(el) => setSentinel?.(el as HTMLElement | null)"
        class="tbl-scroll-footer"
      >
        <slot name="footer">
          <span>Menampilkan {{ shownCount }} dari {{ totalCount }} {{ itemLabel }}</span>
          <span v-if="hasMore">Scroll ke bawah untuk memuat berikutnya...</span>
          <span v-else>Semua data ditampilkan</span>
        </slot>
      </div>
    </div>
  </div>
</template>
