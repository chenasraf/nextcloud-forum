<template>
  <div class="deleted-item-list">
    <!-- Loading -->
    <div v-if="loading" class="center mt-16" aria-live="polite" aria-busy="true">
      <NcLoadingIcon :size="32" />
    </div>

    <!-- Error -->
    <NcEmptyContent
      v-else-if="error"
      :title="strings.errorTitle"
      :description="error"
      class="mt-16"
    >
      <template #action>
        <NcButton @click="$emit('retry')">{{ strings.retry }}</NcButton>
      </template>
    </NcEmptyContent>

    <!-- Empty -->
    <NcEmptyContent
      v-else-if="items.length === 0"
      :title="strings.emptyTitle"
      :description="strings.emptyDesc"
      class="mt-16"
    />

    <!-- Items -->
    <template v-else>
      <!-- Bulk selection toolbar -->
      <div class="selection-toolbar">
        <NcCheckboxRadioSwitch
          :model-value="allSelected"
          :indeterminate="someSelected"
          @update:model-value="toggleSelectAll"
        >
          {{ strings.selectAll }}
        </NcCheckboxRadioSwitch>
        <div v-if="selectedIds.length > 0" class="selection-actions">
          <span class="selection-count">{{ selectedCountLabel }}</span>
          <NcButton variant="error" :disabled="bulkDeleting" @click="$emit('bulk-delete')">
            <template #icon>
              <NcLoadingIcon v-if="bulkDeleting" :size="20" />
              <DeleteForeverIcon v-else :size="20" />
            </template>
            {{ strings.deleteSelected }}
          </NcButton>
        </div>
      </div>

      <ul class="item-list">
        <!-- Thread items: clickable to open preview -->
        <li
          v-for="item in items"
          :key="item.id"
          class="deleted-item-wrapper"
          :class="{ clickable: mode === 'threads', selected: selectedIds.includes(item.id) }"
          :role="mode === 'threads' ? 'button' : undefined"
          :tabindex="mode === 'threads' ? 0 : undefined"
          @click="mode === 'threads' && $emit('view', item)"
          @keydown.enter="mode === 'threads' && $emit('view', item)"
        >
          <div class="deleted-item-overlay">
            <NcCheckboxRadioSwitch
              class="item-select"
              :model-value="selectedIds.includes(item.id)"
              @update:model-value="toggleSelect(item.id)"
              @click.stop
            />
            <span class="deleted-badge">
              {{ strings.deleted }} <NcDateTime :timestamp="item.deletedAt * 1000" />
            </span>
            <router-link
              v-if="mode === 'replies' && item.threadSlug"
              :to="`/t/${item.threadSlug}`"
              class="thread-link"
              @click.stop
            >
              {{ item.threadTitle }}
            </router-link>
            <span v-else-if="mode === 'replies' && item.threadTitle" class="muted">
              {{ item.threadTitle }}
            </span>
            <div class="deleted-item-actions">
              <NcButton
                variant="primary"
                :disabled="restoring === item.id || deleting === item.id"
                @click.stop="$emit('restore', item)"
              >
                <template #icon>
                  <NcLoadingIcon v-if="restoring === item.id" :size="20" />
                  <DeleteRestoreIcon v-else :size="20" />
                </template>
                {{ strings.restore }}
              </NcButton>
              <NcButton
                variant="error"
                :disabled="restoring === item.id || deleting === item.id"
                @click.stop="$emit('delete', item)"
              >
                <template #icon>
                  <NcLoadingIcon v-if="deleting === item.id" :size="20" />
                  <DeleteForeverIcon v-else :size="20" />
                </template>
                {{ strings.deletePermanently }}
              </NcButton>
            </div>
          </div>
          <ThreadCard v-if="mode === 'threads'" :thread="item" />
          <PostCard v-else :post="item" />
        </li>
      </ul>

      <Pagination
        v-if="maxPages > 1"
        :current-page="page"
        :max-pages="maxPages"
        @update:current-page="$emit('update:page', $event)"
      />
    </template>
  </div>
</template>

<script lang="ts">
import { defineComponent, type PropType } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTime from '@nextcloud/vue/components/NcDateTime'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ThreadCard from '@/components/ThreadCard'
import PostCard from '@/components/PostCard'
import Pagination from '@/components/Pagination'
import DeleteRestoreIcon from '@icons/DeleteRestore.vue'
import DeleteForeverIcon from '@icons/DeleteForever.vue'
import { t, n } from '@nextcloud/l10n'

export default defineComponent({
  name: 'ModerationDeletedList',
  components: {
    NcButton,
    NcCheckboxRadioSwitch,
    NcDateTime,
    NcEmptyContent,
    NcLoadingIcon,
    ThreadCard,
    PostCard,
    Pagination,
    DeleteRestoreIcon,
    DeleteForeverIcon,
  },
  props: {
    mode: { type: String as () => 'threads' | 'replies', required: true },
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    items: { type: Array as () => any[], required: true },
    total: { type: Number, required: true },
    page: { type: Number, required: true },
    perPage: { type: Number, required: true },
    loading: { type: Boolean, default: false },
    error: { type: String as PropType<string | null>, default: null },
    restoring: { type: Number as PropType<number | null>, default: null },
    deleting: { type: Number as PropType<number | null>, default: null },
    selectedIds: { type: Array as () => number[], default: () => [] },
    bulkDeleting: { type: Boolean, default: false },
  },
  emits: ['view', 'restore', 'delete', 'retry', 'update:page', 'update:selectedIds', 'bulk-delete'],
  computed: {
    maxPages(): number {
      return Math.ceil(this.total / this.perPage)
    },
    allSelected(): boolean {
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      return this.items.length > 0 && this.items.every((i: any) => this.selectedIds.includes(i.id))
    },
    someSelected(): boolean {
      return this.selectedIds.length > 0 && !this.allSelected
    },
    selectedCountLabel(): string {
      return n('forum', '%n selected', '%n selected', this.selectedIds.length)
    },
    strings() {
      return {
        deleted: t('forum', 'Deleted'),
        restore: t('forum', 'Restore'),
        deletePermanently: t('forum', 'Delete permanently'),
        selectAll: t('forum', 'Select all'),
        deleteSelected: t('forum', 'Delete permanently'),
        errorTitle: t('forum', 'Error loading content'),
        retry: t('forum', 'Retry'),
        emptyTitle: t('forum', 'No deleted content'),
        emptyDesc: t('forum', 'There is no deleted content to review.'),
      }
    },
  },
  methods: {
    toggleSelect(id: number): void {
      const set = new Set(this.selectedIds)
      if (set.has(id)) {
        set.delete(id)
      } else {
        set.add(id)
      }
      this.$emit('update:selectedIds', Array.from(set))
    },
    toggleSelectAll(value: boolean): void {
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      this.$emit('update:selectedIds', value ? this.items.map((i: any) => i.id) : [])
    },
  },
})
</script>

<style scoped lang="scss">
.selection-toolbar {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 44px;
  margin-bottom: 12px;
  padding: 0 4px;
}

.selection-actions {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-left: auto;
}

.selection-count {
  font-weight: 600;
  color: var(--color-text-maxcontrast);
}

.item-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-bottom: 16px;
  list-style: none;
  padding: 0;
}

.deleted-item-wrapper {
  position: relative;
  opacity: 0.85;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  overflow: hidden;

  &.clickable {
    cursor: pointer;
  }

  &:hover {
    opacity: 1;
  }

  &.selected {
    opacity: 1;
    border-color: var(--color-primary-element);
  }
}

.item-select {
  flex-shrink: 0;
}

.deleted-item-overlay {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 16px;
  background: var(--color-background-dark);
  border-bottom: 1px solid var(--color-border);
  font-size: 0.85rem;
}

.deleted-item-actions {
  display: flex;
  gap: 8px;
  margin-left: auto;
  flex-shrink: 0;
}

.deleted-badge {
  font-weight: 600;
  color: var(--color-error-text);
}

.thread-link {
  color: var(--color-primary-element);
  text-decoration: none;

  &:hover {
    text-decoration: underline;
  }
}
</style>
