<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { clientState } from '@/lib/api';
import { flattenNavigableMenus, resolveMenuIcon } from '@/lib/menuIcons';

const props = withDefaults(
  defineProps<{
    title?: string;
    subtitle?: string;
    category?: string;
    icon?: string | null;
    tone?: string;
  }>(),
  {
    title: '',
    subtitle: '',
    category: '',
    icon: null,
    tone: '',
  },
);

const route = useRoute();

const activeMenu = computed(() =>
  flattenNavigableMenus(clientState.menus).find((item) => item.to === route.path) ?? null,
);

const resolvedCategory = computed(() => props.category || activeMenu.value?.category || '');
const resolvedTitle = computed(
  () => props.title || activeMenu.value?.label || (route.meta.title as string | undefined) || 'SIMRS Client',
);
const resolvedSubtitle = computed(() => props.subtitle || activeMenu.value?.subtitle || '');
const resolvedIcon = computed(() => resolveMenuIcon(props.icon ?? activeMenu.value?.icon));
const resolvedTone = computed(() => props.tone || activeMenu.value?.tone || 'blue');
</script>

<template>
  <header class="jira-page-header">
    <div class="jira-page-heading">
      <div v-if="resolvedCategory" class="jira-breadcrumb">
        <span>{{ resolvedCategory }}</span>
        <span class="jira-breadcrumb-sep">/</span>
      </div>
      <div class="jira-page-title-row">
        <span class="jira-page-icon" :data-tone="resolvedTone">
          <component :is="resolvedIcon" :size="16" />
        </span>
        <div class="jira-page-titles">
          <h1>{{ resolvedTitle }}</h1>
          <p v-if="resolvedSubtitle" class="jira-page-sub">{{ resolvedSubtitle }}</p>
        </div>
      </div>
    </div>

    <div v-if="$slots.actions" class="jira-page-actions">
      <slot name="actions" />
    </div>
  </header>
</template>
