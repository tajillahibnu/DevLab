import { computed, onUnmounted, ref, watch, type ComputedRef, type Ref } from 'vue';

/**
 * Provides incremental scroll-to-load-more pagination for table lists.
 */
export function useInfiniteSlice<T>(
  source: ComputedRef<T[]> | Ref<T[]>,
  pageSize = 20,
) {
  const limit = ref(pageSize);
  const sentinelRef = ref<HTMLElement | null>(null);
  let observer: IntersectionObserver | null = null;

  const visibleItems = computed(() => source.value.slice(0, limit.value));
  const totalCount = computed(() => source.value.length);
  const shownCount = computed(() => visibleItems.value.length);
  const hasMore = computed(() => shownCount.value < totalCount.value);

  function loadMore() {
    if (hasMore.value) {
      limit.value += pageSize;
    }
  }

  function reset() {
    limit.value = pageSize;
  }

  watch(
    () => source.value.length,
    () => {
      if (limit.value > pageSize && source.value.length <= pageSize) {
        limit.value = pageSize;
      }
    },
  );

  watch(
    sentinelRef,
    (el) => {
      if (observer) {
        observer.disconnect();
        observer = null;
      }
      if (!el || typeof IntersectionObserver === 'undefined') return;
      observer = new IntersectionObserver(
        (entries) => {
          if (entries.some((e) => e.isIntersecting)) {
            loadMore();
          }
        },
        { rootMargin: '120px' },
      );
      observer.observe(el);
    },
    { flush: 'post' },
  );

  onUnmounted(() => {
    if (observer) {
      observer.disconnect();
      observer = null;
    }
  });

  return {
    visibleItems,
    totalCount,
    shownCount,
    hasMore,
    sentinelRef,
    loadMore,
    reset,
  };
}
