import type { Component } from 'vue';
import { onUnmounted, ref, watchEffect, type WatchStopHandle } from 'vue';

export type WidgetTone = 'blue' | 'mint' | 'lavender' | 'peach' | 'yellow' | 'pink';

export interface HeaderWidgetItem {
  id: string;
  label: string;
  value: string | number;
  meta?: string;
  tone?: WidgetTone;
  icon?: Component;
  mono?: boolean;
  progressPercent?: number;
  progressLabel?: string;
}

export const activeHeaderWidgets = ref<HeaderWidgetItem[]>([]);
export const widgetDrawerOpen = ref(false);

export function openWidgetDrawer() {
  if (activeHeaderWidgets.value.length > 0) {
    widgetDrawerOpen.value = true;
  }
}

export function closeWidgetDrawer() {
  widgetDrawerOpen.value = false;
}

let activeOwnerId = 0;

/**
 * Registers contextual KPI / summary widgets for the active page in the right sidebar drawer.
 */
export function useHeaderWidgets(factory: () => HeaderWidgetItem[]): void {
  const ownerId = ++activeOwnerId;
  const stop: WatchStopHandle = watchEffect(() => {
    if (activeOwnerId !== ownerId) return;
    activeHeaderWidgets.value = factory();
  });

  onUnmounted(() => {
    stop();
    if (activeOwnerId === ownerId) {
      activeHeaderWidgets.value = [];
      widgetDrawerOpen.value = false;
    }
  });
}
