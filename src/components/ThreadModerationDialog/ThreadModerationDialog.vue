<template>
  <NcDialog
    :name="strings.title"
    :open="open"
    size="normal"
    close-on-click-outside
    @update:open="handleClose"
  >
    <div class="thread-moderation-dialog">
      <div v-if="loading" class="loading-state">
        <NcLoadingIcon :size="32" />
      </div>

      <NcNoteCard v-else-if="loadError" type="error">
        {{ loadError }}
      </NcNoteCard>

      <template v-else-if="state">
        <NcNoteCard v-if="!permissions.ownerModerationEnabled" type="info">
          {{ strings.ownerModerationOff }}
        </NcNoteCard>

        <!-- Owner -->
        <section class="moderation-section owner-section">
          <h3>{{ strings.owner }}</h3>
          <div class="account-row">
            <UserInfo
              :user-id="state.owner.userId"
              :display-name="state.owner.displayName"
              :is-deleted="state.owner.isDeleted"
              :avatar-size="32"
              :clickable="false"
              disable-menu
            />
          </div>
          <div v-if="permissions.canManage" class="add-row">
            <AccountSearchSelect
              v-model="newOwner"
              :input-label="strings.transferTo"
              :exclude-ids="[state.owner.userId]"
            />
            <NcButton :disabled="!newOwner || busy" @click="handleTransfer">
              {{ strings.transfer }}
            </NcButton>
          </div>
          <p v-if="permissions.canManage" class="hint">{{ strings.transferHint }}</p>
        </section>

        <!-- Co-moderators -->
        <section
          v-if="permissions.ownerModerationEnabled"
          class="moderation-section moderators-section"
        >
          <h3>{{ strings.moderators }}</h3>
          <p class="hint">{{ strings.moderatorsHint }}</p>
          <ul v-if="state.moderators.length > 0" class="account-list">
            <li v-for="moderator in state.moderators" :key="moderator.userId" class="account-row">
              <UserInfo
                :user-id="moderator.userId"
                :display-name="moderator.user?.displayName || moderator.userId"
                :is-deleted="moderator.user?.isDeleted || false"
                :avatar-size="32"
                :clickable="false"
                disable-menu
              />
              <NcButton
                v-if="permissions.canManage || moderator.userId === currentUserId"
                variant="tertiary"
                :disabled="busy"
                @click="handleRemoveModerator(moderator.userId)"
              >
                {{ moderator.userId === currentUserId ? strings.stepDown : strings.remove }}
              </NcButton>
            </li>
          </ul>
          <p v-else class="muted empty">{{ strings.noModerators }}</p>
          <div v-if="permissions.canManage" class="add-row">
            <AccountSearchSelect
              v-model="newModerator"
              :input-label="strings.addModerator"
              :exclude-ids="excludedFromModerators"
            />
            <NcButton :disabled="!newModerator || busy" @click="handleAddModerator">
              {{ strings.add }}
            </NcButton>
          </div>
        </section>

        <!-- Bans -->
        <section class="moderation-section bans-section">
          <h3>{{ strings.bans }}</h3>
          <p class="hint">{{ strings.bansHint }}</p>
          <ul v-if="state.bans.length > 0" class="account-list">
            <li v-for="ban in state.bans" :key="ban.userId" class="account-row">
              <UserInfo
                :user-id="ban.userId"
                :display-name="ban.user?.displayName || ban.userId"
                :is-deleted="ban.user?.isDeleted || false"
                :is-guest="ban.user?.isGuest || false"
                :avatar-size="32"
                :clickable="false"
                disable-menu
              />
              <NcButton variant="tertiary" :disabled="busy" @click="handleUnban(ban.userId)">
                {{ strings.unban }}
              </NcButton>
            </li>
          </ul>
          <p v-else class="muted empty">{{ strings.noBans }}</p>
          <div class="add-row">
            <AccountSearchSelect
              v-model="newBan"
              :input-label="strings.banAccount"
              :exclude-ids="excludedFromBans"
            />
            <NcButton :disabled="!newBan || busy" @click="handleBan">
              {{ strings.ban }}
            </NcButton>
          </div>
        </section>
      </template>
    </div>

    <template #actions>
      <NcButton @click="handleClose">
        {{ strings.close }}
      </NcButton>
    </template>
  </NcDialog>
</template>

<script lang="ts">
import { defineComponent } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import UserInfo from '@/components/UserInfo'
import AccountSearchSelect, { type AccountOption } from '@/components/AccountSearchSelect'
import { t } from '@nextcloud/l10n'
import { getCurrentUser } from '@nextcloud/auth'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { ocs } from '@/axios'
import type { ThreadModerationState, ThreadViewerPermissions } from '@/types'

const NO_PERMISSIONS: ThreadViewerPermissions = {
  canModerate: false,
  canManage: false,
  isOwner: false,
  isCoModerator: false,
  isBanned: false,
  ownerModerationEnabled: false,
}

export default defineComponent({
  name: 'ThreadModerationDialog',
  components: {
    NcDialog,
    NcButton,
    NcLoadingIcon,
    NcNoteCard,
    UserInfo,
    AccountSearchSelect,
  },
  props: {
    open: {
      type: Boolean,
      default: false,
    },
    threadId: {
      type: Number,
      required: true,
    },
  },
  emits: ['update:open', 'updated'],
  data() {
    return {
      loading: false,
      busy: false,
      loadError: null as string | null,
      state: null as ThreadModerationState | null,
      newOwner: null as AccountOption | null,
      newModerator: null as AccountOption | null,
      newBan: null as AccountOption | null,
      strings: {
        title: t('forum', 'Thread moderation'),
        owner: t('forum', 'Owner'),
        transferTo: t('forum', 'Hand the thread to'),
        transfer: t('forum', 'Transfer'),
        transferHint: t(
          'forum',
          'The new owner takes over moderating this thread. The opening post keeps its author.',
        ),
        moderators: t('forum', 'Co-moderators'),
        moderatorsHint: t(
          'forum',
          'Co-moderators can lock the thread, delete replies and ban people from replying.',
        ),
        noModerators: t('forum', 'No co-moderators'),
        addModerator: t('forum', 'Add a co-moderator'),
        add: t('forum', 'Add'),
        remove: t('forum', 'Remove'),
        stepDown: t('forum', 'Step down'),
        bans: t('forum', 'Banned from replying'),
        bansHint: t('forum', 'Banned people can still read the thread, but cannot reply to it.'),
        noBans: t('forum', 'Nobody is banned from this thread'),
        banAccount: t('forum', 'Ban an account'),
        ban: t('forum', 'Ban'),
        unban: t('forum', 'Unban'),
        close: t('forum', 'Close'),
        ownerModerationOff: t(
          'forum',
          'Thread owner moderation is turned off for this category, so only category moderators can moderate this thread.',
        ),
        loadFailed: t('forum', 'Failed to load thread moderation'),
        actionFailed: t('forum', 'Failed to update thread moderation'),
        transferred: t('forum', 'Thread handed over'),
        moderatorAdded: t('forum', 'Co-moderator added'),
        moderatorRemoved: t('forum', 'Co-moderator removed'),
        banned: t('forum', 'Banned from this thread'),
        unbanned: t('forum', 'Ban lifted'),
      },
    }
  },
  computed: {
    currentUserId(): string | null {
      return getCurrentUser()?.uid ?? null
    },
    permissions(): ThreadViewerPermissions {
      return this.state?.viewerPermissions ?? NO_PERMISSIONS
    },
    excludedFromModerators(): string[] {
      if (!this.state) {
        return []
      }
      return [
        this.state.owner.userId,
        ...this.state.moderators.map((m) => m.userId),
        ...this.state.bans.map((b) => b.userId),
      ]
    },
    excludedFromBans(): string[] {
      if (!this.state) {
        return []
      }
      return [this.state.owner.userId, ...this.state.bans.map((b) => b.userId)]
    },
  },
  watch: {
    open: {
      immediate: true,
      handler(isOpen: boolean) {
        if (isOpen) {
          this.load()
        }
      },
    },
  },
  methods: {
    handleClose() {
      this.$emit('update:open', false)
    },

    async load() {
      this.loading = true
      this.loadError = null
      this.newOwner = null
      this.newModerator = null
      this.newBan = null
      try {
        const response = await ocs.get<ThreadModerationState>(
          `/threads/${this.threadId}/moderation`,
        )
        this.state = response.data
      } catch (e) {
        console.error('Failed to load thread moderation', e)
        this.loadError = this.errorMessage(e, this.strings.loadFailed)
      } finally {
        this.loading = false
      }
    },

    async run(
      request: () => Promise<{ data: ThreadModerationState }>,
      success: string,
    ): Promise<boolean> {
      this.busy = true
      try {
        const response = await request()
        this.state = response.data
        this.$emit('updated', response.data)
        showSuccess(success)
        return true
      } catch (e) {
        console.error('Failed to update thread moderation', e)
        showError(this.errorMessage(e, this.strings.actionFailed))
        return false
      } finally {
        this.busy = false
      }
    },

    async handleTransfer() {
      if (!this.newOwner) {
        return
      }
      const userId = this.newOwner.id
      if (
        await this.run(
          () => ocs.put(`/threads/${this.threadId}/owner`, { userId }),
          this.strings.transferred,
        )
      ) {
        this.newOwner = null
      }
    },

    async handleAddModerator() {
      if (!this.newModerator) {
        return
      }
      const userId = this.newModerator.id
      if (
        await this.run(
          () => ocs.post(`/threads/${this.threadId}/moderators`, { userId }),
          this.strings.moderatorAdded,
        )
      ) {
        this.newModerator = null
      }
    },

    async handleRemoveModerator(userId: string) {
      await this.run(
        () => ocs.delete(`/threads/${this.threadId}/moderators/${encodeURIComponent(userId)}`),
        this.strings.moderatorRemoved,
      )
    },

    async handleBan() {
      if (!this.newBan) {
        return
      }
      const userId = this.newBan.id
      if (
        await this.run(
          () => ocs.post(`/threads/${this.threadId}/bans`, { userId }),
          this.strings.banned,
        )
      ) {
        this.newBan = null
      }
    },

    async handleUnban(userId: string) {
      await this.run(
        () => ocs.delete(`/threads/${this.threadId}/bans/${encodeURIComponent(userId)}`),
        this.strings.unbanned,
      )
    },

    errorMessage(e: unknown, fallback: string): string {
      return (e as { response?: { data?: { error?: string } } })?.response?.data?.error || fallback
    },
  },
})
</script>

<style scoped lang="scss">
.thread-moderation-dialog {
  display: flex;
  flex-direction: column;
  gap: 20px;
  padding: 8px 0;
}

.loading-state {
  display: flex;
  justify-content: center;
  padding: 32px 0;
}

.moderation-section {
  h3 {
    margin: 0 0 4px 0;
    font-size: 1rem;
    font-weight: 600;
  }

  .hint {
    margin: 4px 0 8px 0;
    font-size: 0.85rem;
    color: var(--color-text-maxcontrast);
  }

  .empty {
    margin: 4px 0;
  }
}

.account-list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.account-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 4px 0;
}

.add-row {
  display: flex;
  align-items: flex-end;
  gap: 8px;
  margin-top: 8px;

  .account-search-select {
    flex: 1;
    min-width: 0;
  }
}
</style>
