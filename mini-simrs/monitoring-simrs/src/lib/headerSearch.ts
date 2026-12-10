import { onUnmounted, ref, type Ref } from 'vue';

export interface HeaderSearchBinding {
  placeholder: string;
  query: Ref<string>;
}

export const activeHeaderSearch = ref<HeaderSearchBinding | null>(null);

let activeOwnerId = 0;

/**
 * Registers contextual table search in the global AppHeader for the active page.
 * Returns a reactive query ref that the view can use to filter its tables, and cleans up on unmount.
 */
export function useHeaderSearch(placeholder: string): Ref<string> {
  const ownerId = ++activeOwnerId;
  const query = ref('');

  activeHeaderSearch.value = {
    placeholder,
    query,
  };

  onUnmounted(() => {
    if (activeOwnerId === ownerId) {
      activeHeaderSearch.value = null;
    }
  });

  return query;
}
