import type { Component } from 'vue';
import { onUnmounted, ref, watchEffect, type WatchStopHandle } from 'vue';

export interface HeaderCreateAction {
  id: string;
  label: string;
  subtitle?: string;
  badge?: string;
  badgeTone?: 'teal' | 'blue' | 'neutral';
  icon?: Component;
  onClick: () => void;
}

export const activeHeaderCreateActions = ref<HeaderCreateAction[]>([]);

let activeOwnerId = 0;

/**
 * Registers contextual "+ Tambah" header actions for the active page and clears them on unmount.
 */
export function useHeaderCreateActions(factory: () => HeaderCreateAction[]): void {
  const ownerId = ++activeOwnerId;
  const stop: WatchStopHandle = watchEffect(() => {
    if (activeOwnerId !== ownerId) return;
    activeHeaderCreateActions.value = factory();
  });

  onUnmounted(() => {
    stop();
    if (activeOwnerId === ownerId) {
      activeHeaderCreateActions.value = [];
    }
  });
}
