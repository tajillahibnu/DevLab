<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, type Component } from 'vue';
import {
  Activity,
  Bell,
  Building2,
  CalendarClock,
  CheckCheck,
  CreditCard,
  FileSearch,
  Folder,
  KeyRound,
  LayoutDashboard,
  LayoutGrid,
  Menu,
  Package,
  Pill,
  ScrollText,
  ShieldCheck,
  ShoppingBag,
  Stethoscope,
  Users,
} from 'lucide-vue-next';

export interface HeaderNotification {
  id: string;
  title: string;
  message: string;
  time?: string;
  tone?: 'info' | 'warning' | 'danger' | 'success';
  read?: boolean;
}

const props = withDefaults(
  defineProps<{
    category?: string;
    title: string;
    icon?: string | null;
    notifications?: HeaderNotification[];
  }>(),
  {
    category: '',
    icon: null,
    notifications: () => [],
  },
);

const emit = defineEmits<{
  markAllRead: [];
  clickNotification: [item: HeaderNotification];
  toggleMobileMenu: [];
}>();

const iconMap: Record<string, Component> = {
  Activity,
  Building2,
  CalendarClock,
  CreditCard,
  FileSearch,
  Folder,
  KeyRound,
  LayoutDashboard,
  LayoutGrid,
  Package,
  Pill,
  ScrollText,
  ShieldCheck,
  ShoppingBag,
  Stethoscope,
  Users,
};

const pageIcon = computed<Component>(() => (props.icon && iconMap[props.icon]) || LayoutGrid);

const notifOpen = ref(false);
const notifMenuRef = ref<HTMLElement | null>(null);

const unreadCount = computed(() => props.notifications.filter((n) => !n.read).length);

function handleNotifClick(item: HeaderNotification) {
  emit('clickNotification', item);
  notifOpen.value = false;
}

function handleDocumentClick(event: MouseEvent) {
  if (!notifOpen.value) return;
  if (notifMenuRef.value && !notifMenuRef.value.contains(event.target as Node)) {
    notifOpen.value = false;
  }
}

onMounted(() => document.addEventListener('mousedown', handleDocumentClick));
onUnmounted(() => document.removeEventListener('mousedown', handleDocumentClick));
</script>

<template>
  <header class="notion-topbar">
    <div class="notion-breadcrumb">
      <button
        type="button"
        class="mobile-menu-btn"
        aria-label="Buka menu navigasi"
        @click="emit('toggleMobileMenu')"
      >
        <Menu :size="18" />
      </button>
      <template v-if="category">
        <span class="notion-crumb-parent">{{ category }}</span>
        <span class="notion-crumb-sep">/</span>
      </template>
      <span class="notion-crumb-current">
        <component :is="pageIcon" :size="15" class="notion-crumb-icon" />
        <span>{{ title }}</span>
      </span>
    </div>

    <div class="notion-actions">
      <slot name="extra" />

      <div ref="notifMenuRef" class="notif-menu">
        <button
          type="button"
          class="notion-icon-btn"
          :aria-expanded="notifOpen"
          aria-label="Notifikasi"
          title="Notifikasi"
          @click="notifOpen = !notifOpen"
        >
          <Bell :size="16" />
          <span v-if="unreadCount > 0" class="notif-badge">{{ unreadCount > 9 ? '9+' : unreadCount }}</span>
        </button>

        <div v-if="notifOpen" class="notif-popover" @keydown.esc="notifOpen = false">
          <div class="notif-popover-head">
            <div class="notif-head-title">
              <strong>Notifikasi</strong>
              <span v-if="unreadCount > 0" class="notif-count-pill">{{ unreadCount }} baru</span>
            </div>
            <button
              v-if="unreadCount > 0"
              type="button"
              class="notif-mark-btn"
              @click="emit('markAllRead')"
            >
              <CheckCheck :size="13" /> Tandai dibaca
            </button>
          </div>

          <div v-if="notifications.length === 0" class="notif-empty">
            Belum ada notifikasi baru.
          </div>

          <div v-else class="notif-list">
            <button
              v-for="item in notifications"
              :key="item.id"
              type="button"
              class="notif-item"
              :class="{ 'is-unread': !item.read }"
              @click="handleNotifClick(item)"
            >
              <span class="notif-dot" :data-tone="item.tone || 'info'" />
              <div class="notif-item-body">
                <div class="notif-item-top">
                  <strong>{{ item.title }}</strong>
                  <small v-if="item.time">{{ item.time }}</small>
                </div>
                <p>{{ item.message }}</p>
              </div>
            </button>
          </div>
        </div>
      </div>
    </div>
  </header>
</template>
