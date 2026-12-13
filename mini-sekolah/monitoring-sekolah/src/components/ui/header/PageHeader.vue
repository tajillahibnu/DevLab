<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { authState } from '@/lib/api';
import { resolveActiveMenuMeta, resolveMenuIcon } from '@/lib/menuIcons';

const props = defineProps<{
  title?: string;
  subtitle?: string;
  category?: string;
  icon?: string | null;
  tone?: string;
}>();

const route = useRoute();
const activeMeta = computed(() => resolveActiveMenuMeta(authState.menus, route.path));

const resolvedCategory = computed(() => props.category || activeMeta.value.category || 'Monitoring SIMRS');
const resolvedTitle = computed(() => props.title || activeMeta.value.title || (route.meta.title as string | undefined) || 'Ringkasan');
const resolvedTone = computed(() => props.tone || activeMeta.value.tone || 'blue');
const resolvedIcon = computed(() => resolveMenuIcon(props.icon ?? activeMeta.value.icon));
</script>

<template>
  <div class="jira-page-header">
    <div class="jira-page-breadcrumb">
      <span>{{ resolvedCategory }}</span>
      <span class="jira-breadcrumb-sep">/</span>
    </div>

    <div class="jira-page-row">
      <div class="jira-page-identity">
        <span class="jira-page-icon" :data-tone="resolvedTone">
          <component :is="resolvedIcon" :size="16" />
        </span>
        <div class="jira-page-titles">
          <h1>{{ resolvedTitle }}</h1>
          <p v-if="subtitle" class="jira-page-subtitle">{{ subtitle }}</p>
        </div>
      </div>

      <div v-if="$slots.actions" class="jira-page-actions">
        <slot name="actions" />
      </div>
    </div>
  </div>
</template>
