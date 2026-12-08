<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
  Activity,
  Building2,
  CreditCard,
  FileSearch,
  Folder,
  KeyRound,
  LayoutDashboard,
  LayoutGrid,
  LogOut,
  ScrollText,
  ShieldCheck,
  ShoppingBag,
  Users,
} from 'lucide-vue-next';
import { authState, logout, switchRole } from './lib/api';
import { findFirstAllowedMenuPath, syncDynamicRoutes } from './router';

const route = useRoute();
const router = useRouter();
const switchingRole = ref(false);

const iconMap: Record<string, Component> = {
  LayoutDashboard,
  Building2,
  ShoppingBag,
  KeyRound,
  Users,
  ScrollText,
  ShieldCheck,
  Folder,
  LayoutGrid,
  Activity,
  CreditCard,
  FileSearch,
};

function resolveIcon(name?: string | null): Component {
  return (name && iconMap[name]) || LayoutGrid;
}

const pageTitle = computed(() => (route.meta.title as string | undefined) || 'Operational watch');
const todayLabel = new Date().toLocaleDateString('en-GB', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
}).toUpperCase();

async function handleRoleChange(event: Event) {
  const roleId = Number((event.target as HTMLSelectElement).value);
  if (!roleId || roleId === authState.user?.active_role_id) return;
  switchingRole.value = true;
  try {
    await switchRole(roleId);
    syncDynamicRoutes(authState.menus);
    const currentAllowed = authState.menus.some(
      (m) => m.to === route.path || m.children?.some((c) => c.to === route.path),
    );
    if (!currentAllowed) {
      const target = findFirstAllowedMenuPath(authState.menus) || '/overview';
      await router.push(target);
    }
  } finally {
    switchingRole.value = false;
  }
}

async function handleLogout() {
  await logout();
  await router.push('/login');
}
</script>

<template>
  <RouterView v-if="$route.path === '/login'" />
  <div v-else class="monitor-shell">
    <aside>
      <div class="brand-row">
        <div class="mark"><ShieldCheck :size="18" /></div>
        <div>
          <p class="label">MONITORING<br />SIMRS</p>
        </div>
      </div>

      <nav class="side-nav" aria-label="Menu Monitoring">
        <template v-for="item in authState.menus" :key="item.id">
          <div v-if="item.menu_type === 'category'" class="nav-category">
            <p class="nav-category-label">{{ item.label }}</p>
            <template v-for="sub in item.children || []" :key="sub.id">
              <div v-if="sub.children && sub.children.length > 0" class="nav-group">
                <div class="nav-group-title">
                  <span class="nav-squircle" :data-tone="sub.tone || 'blue'">
                    <component :is="resolveIcon(sub.icon)" :size="14" />
                  </span>
                  <span>{{ sub.label }}</span>
                </div>
                <div class="nav-group-children">
                  <RouterLink
                    v-for="leaf in sub.children"
                    :key="leaf.id"
                    :to="leaf.to"
                    class="side-link side-link--child"
                  >
                    <span class="nav-squircle" :data-tone="leaf.tone || 'blue'">
                      <component :is="resolveIcon(leaf.icon)" :size="14" />
                    </span>
                    <span>{{ leaf.label }}</span>
                  </RouterLink>
                </div>
              </div>
              <RouterLink v-else-if="sub.to && sub.to.startsWith('/')" :to="sub.to" class="side-link">
                <span class="nav-squircle" :data-tone="sub.tone || 'blue'">
                  <component :is="resolveIcon(sub.icon)" :size="15" />
                </span>
                <span>{{ sub.label }}</span>
              </RouterLink>
            </template>
          </div>

          <div v-else-if="item.children && item.children.length > 0" class="nav-group">
            <div class="nav-group-title">
              <span class="nav-squircle" :data-tone="item.tone || 'blue'">
                <component :is="resolveIcon(item.icon)" :size="14" />
              </span>
              <span>{{ item.label }}</span>
            </div>
            <div class="nav-group-children">
              <RouterLink
                v-for="child in item.children"
                :key="child.id"
                :to="child.to"
                class="side-link side-link--child"
              >
                <span class="nav-squircle" :data-tone="child.tone || 'blue'">
                  <component :is="resolveIcon(child.icon)" :size="14" />
                </span>
                <span>{{ child.label }}</span>
              </RouterLink>
            </div>
          </div>

          <RouterLink v-else-if="item.to && item.to.startsWith('/')" :to="item.to" class="side-link">
            <span class="nav-squircle" :data-tone="item.tone || 'blue'">
              <component :is="resolveIcon(item.icon)" :size="15" />
            </span>
            <span>{{ item.label }}</span>
          </RouterLink>
        </template>
      </nav>

      <div class="aside-bottom">
        <div v-if="authState.user" class="user-card">
          <strong>{{ authState.user.name }}</strong>
          <small>{{ authState.user.role_label }}</small>
          <small v-if="authState.user.organization">{{ authState.user.organization.name }}</small>
        </div>

        <div v-if="authState.user?.assigned_roles && authState.user.assigned_roles.length > 1" class="role-switcher">
          <label class="role-switcher-label" for="monitor-active-role">Ganti Peran Aktif</label>
          <select
            id="monitor-active-role"
            class="role-switcher-select"
            :value="authState.user.active_role_id"
            :disabled="switchingRole"
            @change="handleRoleChange"
          >
            <option v-for="r in authState.user.assigned_roles" :key="r.id" :value="r.id">
              {{ r.name }}
            </option>
          </select>
        </div>

        <button class="logout-btn" type="button" @click="handleLogout">
          <LogOut :size="14" /> Keluar
        </button>
      </div>
    </aside>

    <main>
      <header>
        <div>
          <small>SIMRS / CONTROL PLANE</small>
          <h1>{{ pageTitle }}</h1>
        </div>
        <time>{{ todayLabel }} · RBAC ACTIVE</time>
      </header>
      <RouterView />
    </main>
  </div>
</template>
