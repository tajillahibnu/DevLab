<script setup lang="ts">
import type { Component } from 'vue';
import { nextTick, onMounted, onUnmounted, ref } from 'vue';
import { MoreVertical } from 'lucide-vue-next';

export interface AppRowMenuItem {
  id: string;
  label: string;
  icon?: Component;
  danger?: boolean;
  onClick: () => void;
}

const props = withDefaults(
  defineProps<{
    items: AppRowMenuItem[];
    title?: string;
    ariaLabel?: string;
  }>(),
  {
    title: 'Aksi',
    ariaLabel: 'Aksi Baris',
  },
);

const isOpen = ref(false);
const triggerRef = ref<HTMLElement | null>(null);
const menuRef = ref<HTMLElement | null>(null);
const menuStyle = ref<Record<string, string>>({});

function updatePosition() {
  const el = triggerRef.value;
  if (!el) return;
  const rect = el.getBoundingClientRect();
  const estHeight = props.items.length * 36 + 12;
  const spaceBelow = window.innerHeight - rect.bottom;
  const openAbove = spaceBelow < estHeight + 12 && rect.top > spaceBelow;

  menuStyle.value = {
    right: `${Math.max(8, window.innerWidth - rect.right)}px`,
    ...(openAbove
      ? { bottom: `${window.innerHeight - rect.top + 4}px` }
      : { top: `${rect.bottom + 4}px` }),
  };
}

function toggleMenu() {
  if (isOpen.value) {
    isOpen.value = false;
    return;
  }
  updatePosition();
  isOpen.value = true;
  nextTick(updatePosition);
}

function selectItem(item: AppRowMenuItem) {
  isOpen.value = false;
  item.onClick();
}

function handleDocumentClick(event: MouseEvent) {
  if (!isOpen.value) return;
  const target = event.target as Node;
  if (
    triggerRef.value?.contains(target) ||
    menuRef.value?.contains(target)
  ) {
    return;
  }
  isOpen.value = false;
}

function handleKeydown(event: KeyboardEvent) {
  if (isOpen.value && event.key === 'Escape') {
    isOpen.value = false;
  }
}

function handleViewportChange() {
  if (isOpen.value) updatePosition();
}

onMounted(() => {
  document.addEventListener('mousedown', handleDocumentClick);
  document.addEventListener('keydown', handleKeydown);
  window.addEventListener('scroll', handleViewportChange, true);
  window.addEventListener('resize', handleViewportChange);
});

onUnmounted(() => {
  document.removeEventListener('mousedown', handleDocumentClick);
  document.removeEventListener('keydown', handleKeydown);
  window.removeEventListener('scroll', handleViewportChange, true);
  window.removeEventListener('resize', handleViewportChange);
});
</script>

<template>
  <div class="row-menu-wrap">
    <button
      ref="triggerRef"
      type="button"
      class="icon-ghost-btn"
      :class="{ 'is-active': isOpen }"
      :aria-expanded="isOpen"
      :aria-label="ariaLabel"
      :title="ariaLabel"
      @click.stop="toggleMenu"
    >
      <MoreVertical :size="14" />
    </button>

    <Teleport to="body">
      <div
        v-if="isOpen"
        ref="menuRef"
        class="row-menu-popover"
        :style="menuStyle"
        role="menu"
      >
        <div v-if="title" class="row-menu-head">
          <span>{{ title }}</span>
        </div>
        <div class="row-menu-list">
          <button
            v-for="item in items"
            :key="item.id"
            type="button"
            role="menuitem"
            class="row-menu-item"
            :class="{ 'is-danger': item.danger }"
            @click="selectItem(item)"
          >
            <component :is="item.icon" v-if="item.icon" :size="14" />
            <span>{{ item.label }}</span>
          </button>
        </div>
      </div>
    </Teleport>
  </div>
</template>
