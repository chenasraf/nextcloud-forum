<template>
  <NcAppNavigation
    :class="{ 'forum-navigation--resizable': !isMobile }"
    :style="{ '--forum-navigation-width': `${navigationWidth}px` }"
  >
    <template #list>
      <!-- Loading state -->
      <template v-if="isLoading">
        <div class="nav-loading">
          <NcLoadingIcon :size="44" />
          <span class="nav-loading__text">{{ strings.loading }}</span>
        </div>
      </template>

      <!-- Loaded content -->
      <template v-else>
        <NcAppNavigationItem :name="strings.navHome" :to="{ path: '/' }" :open="true">
          <template #icon>
            <HomeIcon :size="20" />
          </template>

          <!-- Search menu item -->
          <NcAppNavigationItem
            :name="strings.navSearch"
            :to="{ path: '/search' }"
            :active="isPathActive('/search')"
          >
            <template #icon>
              <MagnifyIcon :size="20" />
            </template>
          </NcAppNavigationItem>

          <!-- For you menu item (authenticated users only) -->
          <NcAppNavigationItem
            v-if="userId !== null"
            :name="strings.navForYou"
            :to="{ path: '/for-you' }"
            :active="isPathActive('/for-you')"
            data-test="nav-for-you"
          >
            <template #icon>
              <BellOutlineIcon :size="20" />
            </template>
            <template v-if="showUnreadCounts && forYouSummary.total > 0" #counter>
              <NcCounterBubble
                :count="forYouSummary.total"
                :title="forYouUnreadLabel(forYouSummary.total)"
              />
            </template>
          </NcAppNavigationItem>

          <!-- Bookmarks menu item (authenticated users only) -->
          <NcAppNavigationItem
            v-if="userId !== null"
            :name="strings.navBookmarks"
            :to="{ path: '/bookmarks' }"
            :active="isPathActive('/bookmarks')"
          >
            <template #icon>
              <BookmarkIcon :size="20" />
            </template>
          </NcAppNavigationItem>

          <!-- Category headers as collapsible submenus -->
          <NcAppNavigationItem
            v-for="header in visibleHeaders"
            :key="`header-${header.id}`"
            :name="header.name"
            :allow-collapse="true"
            :open="isHeaderOpen(header.id)"
            @update:open="setHeaderOpen(header.id, $event)"
            @click="navigateToFirstCategory(header)"
          >
            <template #icon>
              <FolderIcon :size="20" />
            </template>

            <template v-if="!isHeaderOpen(header.id) && headerUnreadCount(header) > 0" #counter>
              <NcCounterBubble
                :count="headerUnreadCount(header)"
                :title="unreadLabel(headerUnreadCount(header))"
              />
            </template>

            <!-- Categories under each header -->
            <template v-if="isHeaderOpen(header.id)">
              <NavCategoryItem
                v-for="category in header.categories"
                :key="`category-${category.id}`"
                :category="category"
                :active="isCategoryActive(category)"
                :active-category-ids="activeCategoryIds"
                :open-categories="openCategories"
                :show-unread-counts="showUnreadCounts"
                @toggle="toggleCategory"
              />
            </template>
          </NcAppNavigationItem>

          <!-- Preferences menu item (authenticated users only) -->
          <NcAppNavigationItem
            v-if="userId !== null"
            :name="strings.navPreferences"
            :to="{ path: '/preferences' }"
            :active="isPathActive('/preferences')"
          >
            <template #icon>
              <AccountCogIcon :size="20" />
            </template>
          </NcAppNavigationItem>
        </NcAppNavigationItem>

        <!-- Admin menu item - visible to users with admin tool access -->
        <NcAppNavigationItem
          v-if="canAccessAdmin"
          :name="strings.navAdmin"
          :allow-collapse="true"
          :open="isAdminOpen"
          @update:open="setAdminOpen"
          @click="navigateToAdmin"
        >
          <template #icon>
            <ShieldCheckIcon :size="20" />
          </template>

          <!-- Admin sub-items -->
          <template v-if="isAdminOpen">
            <NcAppNavigationItem
              v-if="canAccessAdminTools"
              :name="strings.navAdminDashboard"
              :to="{ path: '/admin' }"
              :active="isPathActive('/admin')"
            >
              <template #icon>
                <ChartLineIcon :size="20" />
              </template>
            </NcAppNavigationItem>

            <NcAppNavigationItem
              v-if="canAccessAdminTools"
              :name="strings.navAdminSettings"
              :to="{ path: '/admin/settings' }"
              :active="isPathActive('/admin/settings')"
            >
              <template #icon>
                <CogIcon :size="20" />
              </template>
            </NcAppNavigationItem>

            <NcAppNavigationItem
              v-if="canAccessModeration"
              :name="strings.navAdminModeration"
              :to="{ path: '/admin/moderation' }"
              :active="isPathActive('/admin/moderation', true)"
            >
              <template #icon>
                <ShieldAlertIcon :size="20" />
              </template>
            </NcAppNavigationItem>

            <NcAppNavigationItem
              v-if="canManageUsers"
              :name="strings.navAdminUsers"
              :to="{ path: '/admin/users' }"
              :active="isPathActive('/admin/users', true)"
            >
              <template #icon>
                <AccountMultipleIcon :size="20" />
              </template>
            </NcAppNavigationItem>

            <NcAppNavigationItem
              v-if="canEditRoles"
              :name="strings.navAdminRoles"
              :to="{ path: '/admin/roles' }"
              :active="isPathActive(['/admin/roles', '/admin/teams'], true)"
            >
              <template #icon>
                <ShieldAccountIcon :size="20" />
              </template>
            </NcAppNavigationItem>

            <NcAppNavigationItem
              v-if="canEditCategories"
              :name="strings.navAdminCategories"
              :to="{ path: '/admin/categories' }"
              :active="isPathActive('/admin/categories', true)"
            >
              <template #icon>
                <FolderIcon :size="20" />
              </template>
            </NcAppNavigationItem>

            <NcAppNavigationItem
              v-if="canEditBbcodes"
              :name="strings.navAdminBBCodes"
              :to="{ path: '/admin/bbcodes' }"
              :active="isPathActive('/admin/bbcodes', true)"
            >
              <template #icon>
                <CodeBracketsIcon :size="20" />
              </template>
            </NcAppNavigationItem>
          </template>
        </NcAppNavigationItem>
      </template>
    </template>

    <template #footer>
      <div
        v-if="!isMobile"
        class="resize-handle"
        :class="{ 'resize-handle--active': isResizing }"
        role="separator"
        tabindex="0"
        aria-orientation="vertical"
        :aria-label="strings.resizeNavigation"
        :aria-valuenow="navigationWidth"
        :aria-valuemin="MIN_NAVIGATION_WIDTH"
        :aria-valuemax="MAX_NAVIGATION_WIDTH"
        @pointerdown="onResizePointerDown"
        @pointermove="onResizePointerMove"
        @pointerup="onResizePointerUp"
        @pointercancel="onResizePointerUp"
        @keydown="onResizeKeydown"
        @dblclick="resetNavigationWidth"
      />
      <div v-if="!isLoading && userId" class="sidebar-footer">
        <UserInfo :user-id="userId" :display-name="displayName" :avatar-size="32" />
      </div>
      <div v-else-if="!isLoading && isGuest" class="sidebar-footer">
        <UserInfo
          v-if="guestDisplayName"
          :user-id="'guest'"
          :display-name="guestDisplayName"
          :avatar-size="32"
          :is-guest="true"
          :clickable="false"
          layout="inline"
        >
          <template #meta>
            <span class="guest-label">{{ strings.guestLabel }}</span>
          </template>
        </UserInfo>
        <a :href="loginUrl" class="guest-login-link">
          <LoginIcon :size="16" />
          {{ strings.login }}
        </a>
      </div>
    </template>
  </NcAppNavigation>
</template>

<script lang="ts">
import { defineComponent } from 'vue'
import { t, n } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationSearch from '@nextcloud/vue/components/NcAppNavigationSearch'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { useIsMobile } from '@nextcloud/vue/composables/useIsMobile'
import UserInfo from '@/components/UserInfo'
import NavCategoryItem from './NavCategoryItem.vue'
import HomeIcon from '@icons/Home.vue'
import FolderIcon from '@icons/Folder.vue'
import MagnifyIcon from '@icons/Magnify.vue'
import BookmarkIcon from '@icons/Bookmark.vue'
import BellOutlineIcon from '@icons/BellOutline.vue'
import ShieldCheckIcon from '@icons/ShieldCheck.vue'
import ShieldAccountIcon from '@icons/ShieldAccount.vue'
import ChartLineIcon from '@icons/ChartLine.vue'
import AccountMultipleIcon from '@icons/AccountMultiple.vue'
import CodeBracketsIcon from '@icons/CodeBrackets.vue'
import ShieldAlertIcon from '@icons/ShieldAlert.vue'
import CogIcon from '@icons/Cog.vue'
import AccountCogIcon from '@icons/AccountCog.vue'
import LoginIcon from '@icons/Login.vue'
import { useCategories } from '@/composables/useCategories'
import { useCurrentUser } from '@/composables/useCurrentUser'
import { useUserRole } from '@/composables/useUserRole'
import { useCurrentThread } from '@/composables/useCurrentThread'
import { useGuestSession } from '@/composables/useGuestSession'
import { useUserPreferences } from '@/composables/useUserPreferences'
import { useForYou } from '@/composables/useForYou'
import {
  useNavigationWidth,
  MIN_NAVIGATION_WIDTH,
  MAX_NAVIGATION_WIDTH,
} from '@/composables/useNavigationWidth'
import type { Category, CategoryHeader } from '@/types'

export default defineComponent({
  name: 'AppNavigation',
  components: {
    NcAppNavigation,
    NcAppNavigationItem,
    NcAppNavigationSearch,
    NcCounterBubble,
    NcLoadingIcon,
    UserInfo,
    NavCategoryItem,
    HomeIcon,
    FolderIcon,
    MagnifyIcon,
    BookmarkIcon,
    BellOutlineIcon,
    ShieldCheckIcon,
    ShieldAccountIcon,
    ChartLineIcon,
    AccountMultipleIcon,
    CodeBracketsIcon,
    ShieldAlertIcon,
    CogIcon,
    AccountCogIcon,
    LoginIcon,
  },
  setup() {
    const {
      categoryHeaders,
      fetchCategories,
      getAllCategoriesFlat,
      fetchUnreadCounts,
      getUnreadCount,
    } = useCategories()
    const { userId, displayName, fetchCurrentUser } = useCurrentUser()
    const {
      canAccessAdmin,
      canAccessAdminTools,
      canManageUsers,
      canEditRoles,
      canEditCategories,
      canEditBbcodes,
      canAccessModeration,
    } = useUserRole()
    const { categoryId: currentThreadCategoryId, fetchThread, clearThread } = useCurrentThread()
    const { isGuest, guestDisplayName, fetchGuestIdentity } = useGuestSession()
    const { showUnreadCounts: unreadCountsEnabled, fetchUserPreferences } = useUserPreferences()
    const { summary: forYouSummary, fetchSummary: fetchForYouSummary } = useForYou()
    const isMobile = useIsMobile()
    const {
      width: navigationWidth,
      isResizing,
      onPointerDown: onResizePointerDown,
      onPointerMove: onResizePointerMove,
      onPointerUp: onResizePointerUp,
      onKeydown: onResizeKeydown,
      reset: resetNavigationWidth,
    } = useNavigationWidth()

    return {
      isMobile,
      navigationWidth,
      isResizing,
      onResizePointerDown,
      onResizePointerMove,
      onResizePointerUp,
      onResizeKeydown,
      resetNavigationWidth,
      MIN_NAVIGATION_WIDTH,
      MAX_NAVIGATION_WIDTH,
      categoryHeaders,
      fetchCategories,
      getAllCategoriesFlat,
      fetchUnreadCounts,
      getUnreadCount,
      unreadCountsEnabled,
      fetchUserPreferences,
      forYouSummary,
      fetchForYouSummary,
      fetchCurrentUser,
      userId,
      displayName,
      canAccessAdmin,
      canAccessAdminTools,
      canManageUsers,
      canEditRoles,
      canEditCategories,
      canEditBbcodes,
      canAccessModeration,
      currentThreadCategoryId,
      fetchThread,
      clearThread,
      isGuest,
      guestDisplayName,
      fetchGuestIdentity,
    }
  },
  data() {
    return {
      isLoading: true,
      searchValue: '',
      openHeaders: {} as Record<number, boolean>,
      openCategories: {} as Record<number, boolean>,
      isAdminOpen: true,
      STORAGE_KEY: 'forum_navigation_state',
      strings: {
        loading: t('forum', 'Loading …'),
        searchLabel: t('forum', 'Search'),
        navHome: t('forum', 'Home'),
        navSearch: t('forum', 'Search'),
        navBookmarks: t('forum', 'Bookmarks'),
        navForYou: t('forum', 'For you'),
        navPreferences: t('forum', 'Preferences'),
        navAdmin: t('forum', 'Management'),
        navAdminDashboard: t('forum', 'Dashboard'),
        navAdminSettings: t('forum', 'Forum settings'),
        navAdminUsers: t('forum', 'Accounts'),
        navAdminRoles: t('forum', 'Roles & Teams'),
        navAdminCategories: t('forum', 'Categories'),
        navAdminBBCodes: t('forum', 'BBCodes'),
        navAdminModeration: t('forum', 'Moderation'),
        guestLabel: t('forum', '(Guest)'),
        login: t('forum', 'Log in'),
        resizeNavigation: t('forum', 'Resize sidebar'),
      },
    }
  },
  async created() {
    // Fetch all data needed for the sidebar in parallel
    // Using Promise.allSettled to wait for all requests, even if some fail
    try {
      this.isLoading = true

      // Fetch categories and user data in parallel
      const [categoriesResult, userResult] = await Promise.allSettled([
        this.fetchCategories(),
        this.fetchCurrentUser(),
      ])

      // Roles are included in the /users/me response and populated automatically
      if (this.isGuest) {
        // Fetch guest identity for sidebar display
        await this.fetchGuestIdentity().catch((e) => {
          console.error('Failed to load guest identity:', e)
        })
      }

      if (this.userId !== null) {
        // Unread counters are secondary - don't hold the sidebar back for them
        this.fetchUserPreferences()
      }

      // Log any errors from categories fetch
      if (categoriesResult.status === 'rejected') {
        console.error('Failed to load categories for sidebar:', categoriesResult.reason)
      }

      // Load saved navigation state from local storage
      this.loadNavigationState()
    } finally {
      this.isLoading = false
    }
  },
  computed: {
    loginUrl(): string {
      const returnUrl = window.location.pathname + window.location.search + window.location.hash
      return generateUrl('/login?redirect_url={url}', { url: returnUrl })
    },
    showUnreadCounts(): boolean {
      return this.userId !== null && this.unreadCountsEnabled
    },
    visibleHeaders(): typeof this.categoryHeaders {
      return this.categoryHeaders.filter((header) => (header.categories?.length ?? 0) > 0)
    },
    activeCategoryIds(): Set<number> {
      const ids = new Set<number>()
      const allCats = this.getAllCategoriesFlat()
      for (const cat of allCats) {
        if (this.isCategoryActive(cat)) {
          ids.add(cat.id)
        }
      }
      return ids
    },
  },
  methods: {
    loadNavigationState(): void {
      try {
        const savedState = localStorage.getItem(this.STORAGE_KEY)
        if (savedState) {
          const parsed = JSON.parse(savedState)

          // Load admin section state
          if (typeof parsed.isAdminOpen === 'boolean') {
            this.isAdminOpen = parsed.isAdminOpen
          }

          // Load category headers state
          if (parsed.openHeaders && typeof parsed.openHeaders === 'object') {
            this.openHeaders = parsed.openHeaders
          }

          // Load categories state
          if (parsed.openCategories && typeof parsed.openCategories === 'object') {
            this.openCategories = parsed.openCategories
          }
        }

        // Initialize headers that don't have saved state to open by default
        const openState: Record<number, boolean> = { ...this.openHeaders }
        this.categoryHeaders.forEach((header) => {
          if (openState[header.id] === undefined) {
            openState[header.id] = true
          }
        })
        this.openHeaders = openState
      } catch (e) {
        console.error('Failed to load navigation state from local storage:', e)

        // Fallback: Initialize all headers as open by default
        const openState: Record<number, boolean> = {}
        this.categoryHeaders.forEach((header) => {
          openState[header.id] = true
        })
        this.openHeaders = openState
      }
    },

    saveNavigationState(): void {
      try {
        const state = {
          isAdminOpen: this.isAdminOpen,
          openHeaders: this.openHeaders,
          openCategories: this.openCategories,
        }
        localStorage.setItem(this.STORAGE_KEY, JSON.stringify(state))
      } catch (e) {
        console.error('Failed to save navigation state to local storage:', e)
      }
    },

    isPathActive(path: string | string[], usePrefix = false): boolean {
      if (!Array.isArray(path)) {
        path = [path]
      }
      for (const p of path) {
        if (usePrefix) {
          if (this.$route.path.startsWith(p)) {
            return true
          }
        } else {
          if (this.$route.path === p) {
            return true
          }
        }
      }
      return false
    },

    setHeaderOpen(headerId: number, open: boolean): void {
      this.openHeaders = {
        ...this.openHeaders,
        [headerId]: open,
      }
      this.saveNavigationState()
    },

    isHeaderOpen(headerId: number): boolean {
      return this.openHeaders[headerId] !== false
    },

    toggleCategory(categoryId: number, open: boolean): void {
      this.openCategories = {
        ...this.openCategories,
        [categoryId]: open,
      }
      this.saveNavigationState()
    },

    refreshUnreadCounts(): void {
      // Fetched even when counters are hidden: category cards use them for their unread marker
      if (this.userId !== null) {
        this.fetchUnreadCounts()
        this.fetchForYouSummary()
      }
    },

    forYouUnreadLabel(count: number): string {
      return n('forum', '%n unread item', '%n unread items', count)
    },

    headerUnreadCount(header: CategoryHeader): number {
      return (header.categories ?? []).reduce((sum, cat) => sum + this.getUnreadCount(cat, true), 0)
    },

    unreadLabel(count: number): string {
      return n('forum', '%n unread thread', '%n unread threads', count)
    },

    setAdminOpen(open: boolean): void {
      this.isAdminOpen = open
      this.saveNavigationState()
    },

    navigateToFirstCategory(header: { id: number; categories?: Category[] }): void {
      // If closed, open it first
      if (!this.isHeaderOpen(header.id)) {
        this.openHeaders = {
          ...this.openHeaders,
          [header.id]: true,
        }
        this.saveNavigationState()
      }

      // Navigate to first category if available
      if (header.categories && header.categories.length > 0) {
        const firstCategory = header.categories[0]!
        this.$router.push({ path: `/c/${firstCategory.slug}` })
      }
    },

    navigateToAdmin(): void {
      // If closed, open it first
      if (!this.isAdminOpen) {
        this.isAdminOpen = true
        this.saveNavigationState()
      }

      // Navigate to the first available management item
      if (this.canAccessAdminTools) {
        this.$router.push({ path: '/admin' })
      } else if (this.canAccessModeration) {
        this.$router.push({ path: '/admin/moderation' })
      } else if (this.canManageUsers) {
        this.$router.push({ path: '/admin/users' })
      } else if (this.canEditRoles) {
        this.$router.push({ path: '/admin/roles' })
      } else if (this.canEditCategories) {
        this.$router.push({ path: '/admin/categories' })
      } else if (this.canEditBbcodes) {
        this.$router.push({ path: '/admin/bbcodes' })
      }
    },

    isCategoryActive(category: Category): boolean {
      // Check if we're on the category page itself
      if (
        this.$route.path === `/c/${category.slug}` ||
        this.$route.path === `/category/${category.id}`
      ) {
        return true
      }

      // Check if we're creating a thread in this category
      if (
        this.$route.path === `/c/${category.slug}/new` ||
        this.$route.path === `/category/${category.id}/new`
      ) {
        return true
      }

      // Check if we're viewing a thread that belongs to this category
      if (
        (this.$route.path.startsWith('/thread/') || this.$route.path.startsWith('/t/')) &&
        this.currentThreadCategoryId === category.id
      ) {
        return true
      }

      return false
    },

    async updateThreadCategory(): Promise<void> {
      // Reset when not on a thread page
      if (!this.$route.path.startsWith('/thread/') && !this.$route.path.startsWith('/t/')) {
        this.clearThread()
        return
      }

      // Fetch thread data to get category using the composable
      // Don't increment view count when fetching for sidebar navigation
      if (this.$route.params.slug) {
        await this.fetchThread(this.$route.params.slug as string, true, false)
      } else if (this.$route.params.id) {
        await this.fetchThread(this.$route.params.id as string, false, false)
      }
    },
  },
  watch: {
    $route: {
      handler(_to, from) {
        this.updateThreadCategory()
        // Pick up activity from others while navigating; the initial load is handled by the
        // userId watcher
        if (from) {
          this.refreshUnreadCounts()
        }
      },
      immediate: true,
    },
    userId: {
      handler() {
        this.refreshUnreadCounts()
      },
      immediate: true,
    },
  },
})
</script>

<style scoped lang="scss">
// NcAppNavigation compiles its width into its styles, so both the width and the margin that
// slides it out when closed are overridden here.
.app-navigation.forum-navigation--resizable {
  --forum-navigation-rendered-width: min(var(--forum-navigation-width), 50vw);
  width: var(--forum-navigation-rendered-width);

  &.app-navigation--closed {
    margin-inline-start: calc(-1 * var(--forum-navigation-rendered-width));
  }
}

.resize-handle {
  position: absolute;
  top: 0;
  bottom: 0;
  inset-inline-end: -4px;
  width: 8px;
  cursor: col-resize;
  touch-action: none;

  &::after {
    content: '';
    position: absolute;
    top: 0;
    bottom: 0;
    inset-inline-start: 3px;
    width: 2px;
    background-color: transparent;
    transition: background-color var(--animation-quick);
  }

  &:hover::after,
  &:focus-visible::after,
  &--active::after {
    background-color: var(--color-primary-element);
  }

  &:focus-visible {
    outline: none;
  }
}

.nav-loading {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 32px 16px;
  gap: 12px;

  &__text {
    color: var(--color-text-maxcontrast);
    font-size: 14px;
  }
}

.sidebar-footer {
  padding: 16px;
}

.guest-login-link {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 8px;
  padding: 6px 8px;
  border-radius: var(--border-radius-element, 4px);
  color: var(--color-main-text);
  font-size: 14px;
  text-decoration: none;

  &:hover {
    background-color: var(--color-background-hover);
  }
}
</style>
