<script setup lang="ts">
import { ChevronDown, ChevronRight, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { resolveMenuIcon } from '@/lib/menuIcons';

export interface MenuTreeNode {
  id: number;
  module_key?: string;
  label: string;
  menu_type?: string;
  subtitle?: string | null;
  icon?: string | null;
  tone?: string;
  to: string;
  parent_id?: number | null;
  order_num?: number;
  component_key?: string | null;
  is_system?: boolean;
  is_active?: boolean;
  role_ids?: number[];
  children: MenuTreeNode[];
}

defineProps<{
  nodes: MenuTreeNode[];
  expandedIds: Set<number>;
}>();

const emit = defineEmits<{
  toggle: [id: number];
  addChild: [parent: MenuTreeNode];
  edit: [menu: MenuTreeNode];
  delete: [menu: MenuTreeNode];
}>();
</script>

<template>
  <div class="mgmt-tree-stack">
    <div v-for="node in nodes" :key="node.id" class="mgmt-tree-branch">
      <div
        class="mgmt-node-card"
        :class="{
          'is-category': node.menu_type === 'category',
          'is-inactive': !node.is_active,
        }"
      >
        <button
          v-if="node.children.length > 0"
          type="button"
          class="mgmt-expand-btn"
          :aria-label="expandedIds.has(node.id) ? 'Tutup cabang' : 'Buka cabang'"
          @click="emit('toggle', node.id)"
        >
          <ChevronDown v-if="expandedIds.has(node.id)" :size="15" />
          <ChevronRight v-else :size="15" />
        </button>
        <span v-else class="mgmt-leaf-dot" aria-hidden="true" />

        <span class="mgmt-node-icon" :data-tone="node.tone || 'blue'">
          <component :is="resolveMenuIcon(node.icon)" :size="15" />
        </span>

        <div class="mgmt-node-main">
          <div class="mgmt-node-title-row">
            <h3 class="mgmt-node-title">{{ node.label }}</h3>
            <span
              class="mgmt-status-dot"
              :class="node.is_active ? 'is-on' : 'is-off'"
              :title="node.is_active ? 'Aktif' : 'Nonaktif'"
            />
            <span
              class="mgmt-badge-sm"
              :data-tone="node.menu_type === 'category' ? 'lavender' : node.component_key ? 'blue' : 'yellow'"
            >
              {{ node.menu_type === 'category' ? 'Kategori' : node.component_key || 'Folder' }}
            </span>
            <span v-if="node.module_key" class="mgmt-badge-sm" data-tone="mint">
              {{ node.module_key }}
            </span>
          </div>
          <div class="mgmt-node-meta">
            <code>{{ node.to }}</code>
            <span v-if="node.subtitle">{{ node.subtitle }}</span>
            <span>Urutan {{ node.order_num ?? 0 }}</span>
            <span v-if="node.menu_type !== 'category'">{{ node.role_ids?.length || 0 }} role</span>
          </div>
        </div>

        <div class="mgmt-node-actions">
          <button
            type="button"
            class="icon-ghost-btn"
            title="Tambah Sub-menu"
            @click="emit('addChild', node)"
          >
            <Plus :size="14" />
          </button>
          <button
            type="button"
            class="icon-ghost-btn"
            title="Edit Menu"
            @click="emit('edit', node)"
          >
            <Pencil :size="14" />
          </button>
          <button
            v-if="!node.is_system && node.component_key !== 'management'"
            type="button"
            class="icon-ghost-btn"
            style="color:#be123c"
            title="Hapus Menu"
            @click="emit('delete', node)"
          >
            <Trash2 :size="14" />
          </button>
        </div>
      </div>

      <div
        v-if="node.children.length > 0 && expandedIds.has(node.id)"
        class="mgmt-tree-children"
      >
        <MenuTreeBranch
          :nodes="node.children"
          :expanded-ids="expandedIds"
          @toggle="emit('toggle', $event)"
          @add-child="emit('addChild', $event)"
          @edit="emit('edit', $event)"
          @delete="emit('delete', $event)"
        />
      </div>
    </div>
  </div>
</template>
