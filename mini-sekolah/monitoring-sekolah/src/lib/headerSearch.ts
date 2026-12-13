import { computed, onUnmounted, ref, shallowRef, watch, type ComputedRef, type Ref } from 'vue';

export interface HeaderSearchOptions {
  placeholder: string | (() => string);
  enabled?: boolean | (() => boolean);
  scopeKey?: () => string;
}

export interface HeaderSearchBinding {
  placeholder: ComputedRef<string>;
  enabled: ComputedRef<boolean>;
  query: Ref<string>;
}

// shallowRef prevents Vue from deep-unwrapping the nested Refs inside the binding object.
export const activeHeaderSearch = shallowRef<HeaderSearchBinding | null>(null);

let activeOwnerId = 0;

/**
 * Registers contextual table search in the global AppHeader for the active page.
 * Supports dynamic placeholder per tab, conditional hiding on form tabs, and tab-scoped query reset.
 */
export function useHeaderSearch(input: string | HeaderSearchOptions): Ref<string> {
  const ownerId = ++activeOwnerId;
  const opts: HeaderSearchOptions = typeof input === 'string' ? { placeholder: input } : input;
  const query = ref('');

  const placeholder = computed(() =>
    typeof opts.placeholder === 'function' ? opts.placeholder() : opts.placeholder,
  );
  const enabled = computed(() =>
    opts.enabled === undefined
      ? true
      : typeof opts.enabled === 'function'
        ? opts.enabled()
        : opts.enabled,
  );

  if (opts.scopeKey) {
    watch(opts.scopeKey, () => {
      query.value = '';
    });
  }

  activeHeaderSearch.value = {
    placeholder,
    enabled,
    query,
  };

  onUnmounted(() => {
    if (activeOwnerId === ownerId) {
      activeHeaderSearch.value = null;
    }
  });

  return query;
}
