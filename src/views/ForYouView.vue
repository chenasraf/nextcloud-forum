<template>
  <PageWrapper>
    <template #toolbar>
      <AppToolbar>
        <template #left>
          <NcButton @click="goBack">
            <template #icon>
              <ArrowLeftIcon :size="20" />
            </template>
            {{ strings.back }}
          </NcButton>
        </template>

        <template #right>
          <NcButton
            v-if="hasUnreadMessages"
            :disabled="markingRead"
            data-test="mark-all-read"
            @click="markAllAsRead"
          >
            <template #icon>
              <NcLoadingIcon v-if="markingRead" :size="20" />
              <CheckAllIcon v-else :size="20" />
            </template>
            {{ strings.markAllRead }}
          </NcButton>
          <NcButton
            :disabled="loading"
            :aria-label="strings.refresh"
            :title="strings.refresh"
            @click="refresh"
          >
            <template #icon>
              <RefreshIcon :size="20" />
            </template>
          </NcButton>
        </template>
      </AppToolbar>
    </template>

    <div class="for-you-view">
      <PageHeader :title="strings.title" :subtitle="strings.subtitle" class="mt-16" />

      <div class="for-you-filters mt-16">
        <div class="for-you-filters__chips" role="group" :aria-label="strings.filterLabel">
          <NcButton
            v-for="option in filterOptions"
            :key="option.value"
            :variant="filter === option.value ? 'primary' : 'secondary'"
            :aria-pressed="filter === option.value"
            :data-test="`filter-${option.value}`"
            @click="setFilter(option.value)"
          >
            {{ option.label }}
          </NcButton>
        </div>
        <NcCheckboxRadioSwitch v-model="unreadOnly" type="switch" @update:model-value="reload">
          {{ strings.unreadOnly }}
        </NcCheckboxRadioSwitch>
      </div>

      <div v-if="loading" class="center mt-16">
        <NcLoadingIcon :size="32" />
        <span class="muted ml-8">{{ strings.loading }}</span>
      </div>

      <NcEmptyContent
        v-else-if="error"
        :name="strings.errorTitle"
        :description="error"
        class="mt-16"
      >
        <template #action>
          <NcButton @click="refresh">
            <template #icon>
              <RefreshIcon :size="20" />
            </template>
            {{ strings.retry }}
          </NcButton>
        </template>
      </NcEmptyContent>

      <NcEmptyContent
        v-else-if="items.length === 0"
        :name="strings.emptyTitle"
        :description="strings.emptyDesc"
        class="mt-16"
      >
        <template #icon>
          <BellOutlineIcon :size="64" />
        </template>
      </NcEmptyContent>

      <section v-else class="mt-16">
        <ul class="for-you-list">
          <li
            v-for="item in items"
            :key="item.key"
            class="for-you-item"
            :class="{ 'for-you-item--unread': !item.isRead }"
            :data-test="`item-${item.key}`"
          >
            <router-link :to="itemLink(item)" class="for-you-item__link">
              <span class="for-you-item__icon" :title="typeLabel(item)">
                <AtIcon v-if="item.type === 'mention'" :size="20" />
                <ReplyIcon v-else-if="item.type === 'reply'" :size="20" />
                <MessageTextOutlineIcon v-else :size="20" />
              </span>
              <UserAvatar
                v-if="item.actor"
                :user-id="item.actor.userId"
                :display-name="item.actor.displayName"
                :is-deleted="item.actor.isDeleted"
                :is-guest="item.actor.isGuest ?? false"
                :size="32"
                :clickable="false"
                :disable-menu="true"
              />
              <span class="for-you-item__body">
                <span class="for-you-item__summary">{{ summaryText(item) }}</span>
                <span v-if="item.excerpt" class="for-you-item__excerpt">{{ item.excerpt }}</span>
              </span>
              <span class="for-you-item__meta">
                <NcDateTime :timestamp="item.createdAt * 1000" />
                <span
                  v-if="!item.isRead"
                  class="for-you-item__dot"
                  :aria-label="strings.unread"
                  :title="strings.unread"
                />
              </span>
            </router-link>
          </li>
        </ul>

        <Pagination
          v-if="totalPages > 1"
          :current-page="currentPage"
          :max-pages="totalPages"
          class="mt-16"
          @update:current-page="handlePageChange"
        />
      </section>
    </div>
  </PageWrapper>
</template>

<script lang="ts">
import { defineComponent } from 'vue'
import { t, n } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTime from '@nextcloud/vue/components/NcDateTime'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import AppToolbar from '@/components/AppToolbar'
import PageWrapper from '@/components/PageWrapper'
import PageHeader from '@/components/PageHeader'
import Pagination from '@/components/Pagination'
import UserAvatar from '@/components/UserAvatar'
import ArrowLeftIcon from '@icons/ArrowLeft.vue'
import AtIcon from '@icons/At.vue'
import BellOutlineIcon from '@icons/BellOutline.vue'
import CheckAllIcon from '@icons/CheckAll.vue'
import MessageTextOutlineIcon from '@icons/MessageTextOutline.vue'
import RefreshIcon from '@icons/Refresh.vue'
import ReplyIcon from '@icons/Reply.vue'
import { ocs } from '@/axios'
import { useForYou } from '@/composables/useForYou'
import type { ForYouFilter, ForYouItem } from '@/types'

interface TimelineResponse {
  items: ForYouItem[]
  pagination: { page: number; perPage: number; total: number; totalPages: number }
}

export default defineComponent({
  name: 'ForYouView',
  components: {
    NcButton,
    NcCheckboxRadioSwitch,
    NcDateTime,
    NcEmptyContent,
    NcLoadingIcon,
    AppToolbar,
    PageWrapper,
    PageHeader,
    Pagination,
    UserAvatar,
    ArrowLeftIcon,
    AtIcon,
    BellOutlineIcon,
    CheckAllIcon,
    MessageTextOutlineIcon,
    RefreshIcon,
    ReplyIcon,
  },
  setup() {
    const { summary, fetchSummary, markAllRead } = useForYou()
    return { summary, fetchSummary, markAllRead }
  },
  data() {
    return {
      loading: false,
      markingRead: false,
      error: null as string | null,
      items: [] as ForYouItem[],
      filter: 'all' as ForYouFilter,
      unreadOnly: false,
      currentPage: 1,
      totalPages: 1,
      perPage: 20,
      strings: {
        back: t('forum', 'Back to home'),
        refresh: t('forum', 'Refresh'),
        markAllRead: t('forum', 'Mark all as read'),
        title: t('forum', 'For you'),
        subtitle: t(
          'forum',
          'Mentions of you, replies to your posts and new posts in threads you follow',
        ),
        filterLabel: t('forum', 'Show'),
        unreadOnly: t('forum', 'Unread only'),
        loading: t('forum', 'Loading …'),
        errorTitle: t('forum', 'Error loading your activity'),
        retry: t('forum', 'Retry'),
        emptyTitle: t('forum', 'Nothing here yet'),
        emptyDesc: t(
          'forum',
          'When someone mentions you, replies to your posts or posts in a thread you follow, it shows up here.',
        ),
        unread: t('forum', 'Unread'),
      },
      filterOptions: [
        { value: 'all', label: t('forum', 'All') },
        { value: 'mentions', label: t('forum', 'Mentions') },
        { value: 'replies', label: t('forum', 'Replies') },
        { value: 'threads', label: t('forum', 'Followed threads') },
      ] as { value: ForYouFilter; label: string }[],
    }
  },
  computed: {
    hasUnreadMessages(): boolean {
      return this.summary.mentions + this.summary.replies > 0
    },
  },
  created() {
    this.refresh()
  },
  methods: {
    async refresh(): Promise<void> {
      this.loading = true
      this.error = null
      try {
        await Promise.all([this.fetchPage(this.currentPage), this.fetchSummary()])
      } catch (e) {
        console.error('Failed to load "For you" timeline', e)
        this.error = t('forum', 'Failed to load your activity')
      } finally {
        this.loading = false
      }
    },

    reload(): void {
      this.currentPage = 1
      this.refresh()
    },

    setFilter(filter: ForYouFilter): void {
      if (filter === this.filter) return
      this.filter = filter
      this.reload()
    },

    async fetchPage(page: number): Promise<void> {
      const response = await ocs.get<TimelineResponse>('/for-you', {
        params: {
          filter: this.filter,
          unreadOnly: this.unreadOnly,
          page,
          perPage: this.perPage,
        },
      })
      this.items = response.data.items
      this.currentPage = response.data.pagination.page
      this.totalPages = response.data.pagination.totalPages
    },

    async handlePageChange(page: number): Promise<void> {
      if (page === this.currentPage) return
      this.currentPage = page
      await this.refresh()
      window.scrollTo({ top: 0, behavior: 'smooth' })
    },

    async markAllAsRead(): Promise<void> {
      this.markingRead = true
      try {
        await this.markAllRead()
        await this.fetchPage(this.currentPage)
      } catch (e) {
        console.error('Failed to mark "For you" items read', e)
      } finally {
        this.markingRead = false
      }
    },

    itemLink(item: ForYouItem): { path: string; query?: Record<string, string> } {
      const path = `/t/${item.thread.slug}`
      if (item.type === 'thread' || item.postId === null) {
        return { path }
      }
      return { path, query: { post: String(item.postId) } }
    },

    typeLabel(item: ForYouItem): string {
      if (item.type === 'mention') return t('forum', 'Mention')
      if (item.type === 'reply') return t('forum', 'Reply')
      return t('forum', 'Followed thread')
    },

    summaryText(item: ForYouItem): string {
      const user = item.actor?.displayName ?? t('forum', 'Someone')
      const thread = item.thread.title
      if (item.type === 'mention') {
        return t('forum', '{user} mentioned you in {thread}', { user, thread })
      }
      if (item.type === 'reply') {
        return t('forum', '{user} replied to your post in {thread}', { user, thread })
      }
      return n(
        'forum',
        '%n new post in {thread}',
        '%n new posts in {thread}',
        item.unreadCount ?? 0,
        {
          thread,
        },
      )
    },

    goBack(): void {
      this.$router.push('/')
    },
  },
})
</script>

<style scoped lang="scss">
.for-you-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;

  &__chips {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }
}

.for-you-list {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.for-you-item {
  border-radius: var(--border-radius-large);

  &__link {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px;
    border-radius: inherit;
    color: var(--color-main-text);
    text-decoration: none;

    &:hover,
    &:focus-visible {
      background-color: var(--color-background-hover);
    }
  }

  &__icon {
    display: flex;
    flex-shrink: 0;
    padding-top: 6px;
    color: var(--color-text-maxcontrast);
  }

  &__body {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
  }

  &__summary {
    line-height: 1.4;
  }

  &__excerpt {
    overflow: hidden;
    color: var(--color-text-maxcontrast);
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  &__meta {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 8px;
    color: var(--color-text-maxcontrast);
    font-size: 0.9em;
  }

  &__dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: var(--color-primary-element);
  }

  &--unread &__summary {
    font-weight: bold;
  }

  &--unread &__icon {
    color: var(--color-primary-element);
  }
}
</style>
