<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { ChevronRight, ChevronsUpDown, Plus } from 'lucide-vue-next';
import type { HeaderCreateAction } from '@/lib/headerActions';

const props = defineProps<{
  actions: HeaderCreateAction[];
}>();

const emit = defineEmits<{
  open: [];
}>();

const route = useRoute();
const menuRef = ref<HTMLElement | null>(null);
const menuOpen = ref(false);

const hasMultiple = computed(() => props.actions.length > 1);
const buttonTitle = computed(() =>
  props.actions.length === 1 ? props.actions[0].label : 'Tambah data baru',
);

watch(
  () => props.actions,
  (list) => {
    if (list.length <= 1) {
      menuOpen.value = false;
    }
  },
);

watch(
  () => route.path,
  () => {
    menuOpen.value = false;
  },
);

function handleTriggerClick() {
  if (props.actions.length === 0) return;
  if (props.actions.length === 1) {
    menuOpen.value = false;
    emit('open');
    props.actions[0].onClick();
    return;
  }
  menuOpen.value = !menuOpen.value;
  if (menuOpen.value) emit('open');
}

function selectAction(action: HeaderCreateAction) {
  menuOpen.value = false;
  action.onClick();
}

function handleDocumentClick(event: MouseEvent) {
  if (menuOpen.value && menuRef.value && !menuRef.value.contains(event.target as Node)) {
    menuOpen.value = false;
  }
}

function handleKeydown(event: KeyboardEvent) {
  if (menuOpen.value && event.key === 'Escape') {
    menuOpen.value = false;
  }
}

onMounted(() => {
  document.addEventListener('mousedown', handleDocumentClick);
  document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
  document.removeEventListener('mousedown', handleDocumentClick);
  document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <div v-if="actions.length > 0" ref="menuRef" class="create-menu">
    <button
      type="button"
      class="btn-topbar-create"
      :class="{ 'is-open': menuOpen, 'has-menu': hasMultiple }"
      :aria-expanded="hasMultiple ? menuOpen : undefined"
      :aria-haspopup="hasMultiple ? 'menu' : undefined"
      :title="buttonTitle"
      @click="handleTriggerClick"
    >
      <span class="btn-topbar-create-icon"><Plus :size="14" :stroke-width="2.4" /></span>
      <span>Tambah</span>
      <span v-if="hasMultiple" class="btn-topbar-create-caret" aria-hidden="true">
        <ChevronsUpDown :size="13" class="create-chevron" :class="{ open: menuOpen }" />
      </span>
    </button>

    <div v-if="menuOpen && hasMultiple" class="create-popover" role="menu">
      <div class="create-popover-head">
        <span class="create-popover-title">Tambah Data Baru</span>
        <span class="create-popover-count">{{ actions.length }} opsi</span>
      </div>

      <div class="create-popover-list">
        <button
          v-for="act in actions"
          :key="act.id"
          type="button"
          role="menuitem"
          class="create-popover-item"
          @click="selectAction(act)"
        >
          <span class="create-popover-icon">
            <component :is="act.icon || Plus" :size="16" />
          </span>
          <span class="create-popover-text">
            <span class="create-popover-label-row">
              <strong>{{ act.label }}</strong>
              <span
                v-if="act.badge"
                class="create-popover-badge"
                :class="`is-${act.badgeTone || 'neutral'}`"
              >
                {{ act.badge }}
              </span>
            </span>
            <small v-if="act.subtitle">{{ act.subtitle }}</small>
          </span>
          <ChevronRight :size="14" class="create-popover-arrow" aria-hidden="true" />
        </button>
      </div>
    </div>
  </div>
</template>
