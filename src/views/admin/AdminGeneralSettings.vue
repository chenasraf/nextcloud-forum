<template>
  <PageWrapper>
    <div class="admin-general-settings">
      <PageHeader :title="strings.title" :subtitle="strings.subtitle" />

      <!-- Loading state -->
      <div v-if="loading" class="center mt-16">
        <NcLoadingIcon :size="32" />
        <span class="muted ml-8">{{ strings.loading }}</span>
      </div>

      <!-- Error state -->
      <NcEmptyContent
        v-else-if="error"
        :title="strings.errorTitle"
        :description="error"
        class="mt-16"
      >
        <template #action>
          <NcButton @click="loadSettings">{{ strings.retry }}</NcButton>
        </template>
      </NcEmptyContent>

      <!-- Settings form -->
      <div v-else class="settings-form">
        <FormSection :title="strings.appearanceTitle" :subtitle="strings.appearanceDesc">
          <div class="form-group">
            <label for="forum-title">{{ strings.forumTitle }}</label>
            <NcTextField
              id="forum-title"
              v-model.trim="formData.title"
              :placeholder="strings.forumTitlePlaceholder"
              :maxlength="100"
            />
            <p class="hint">{{ strings.forumTitleHint }}</p>
          </div>

          <div class="form-group">
            <label for="forum-subtitle">{{ strings.forumSubtitle }}</label>
            <NcTextArea
              id="forum-subtitle"
              v-model.trim="formData.subtitle"
              :placeholder="strings.forumSubtitlePlaceholder"
              :rows="3"
              :maxlength="500"
            />
            <p class="hint">{{ strings.forumSubtitleHint }}</p>
          </div>
        </FormSection>

        <FormSection :title="strings.accessControlTitle" :subtitle="strings.accessControlDesc">
          <div class="form-group">
            <NcCheckboxRadioSwitch v-model="formData.allow_guest_access" type="switch">
              {{ strings.allowGuestAccess }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.allowGuestAccessHint }}</p>
          </div>
        </FormSection>

        <FormSection :title="strings.moderationTitle" :subtitle="strings.moderationDesc">
          <div class="form-group">
            <NcCheckboxRadioSwitch v-model="formData.thread_owner_moderation" type="switch">
              {{ strings.threadOwnerModeration }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.threadOwnerModerationHint }}</p>
          </div>
        </FormSection>

        <FormSection :title="strings.notificationsTitle" :subtitle="strings.notificationsDesc">
          <div class="form-group">
            <NcCheckboxRadioSwitch
              v-for="option in frequencyOptions"
              :key="option.value"
              v-model="formData.default_notify_frequency"
              :value="option.value"
              name="default_notify_frequency"
              type="radio"
            >
              {{ option.label }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.defaultNotifyFrequencyHint }}</p>
          </div>
        </FormSection>

        <FormSection :title="strings.editHistoryTitle" :subtitle="strings.editHistoryDesc">
          <div class="form-group">
            <NcCheckboxRadioSwitch v-model="formData.public_edit_history" type="switch">
              {{ strings.publicEditHistory }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.publicEditHistoryHint }}</p>
          </div>

          <div v-if="formData.public_edit_history" class="form-group">
            <NcCheckboxRadioSwitch
              v-model="formData.allow_edit_history_user_override"
              type="switch"
            >
              {{ strings.allowEditHistoryUserOverride }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.allowEditHistoryUserOverrideHint }}</p>
          </div>
        </FormSection>

        <FormSection :title="strings.signaturesTitle" :subtitle="strings.signaturesDesc">
          <div class="form-group">
            <NcCheckboxRadioSwitch v-model="formData.enable_signatures" type="switch">
              {{ strings.enableSignatures }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.enableSignaturesHint }}</p>
          </div>

          <div class="form-group">
            <ReplyDepthField v-model="formData.max_reply_depth" input-id="forum-max-reply-depth" />
          </div>
        </FormSection>

        <FormSection :title="strings.categoryCountsTitle" :subtitle="strings.categoryCountsDesc">
          <div class="form-group">
            <NcCheckboxRadioSwitch
              v-model="formData.count_subcategory_in_category_counts"
              type="switch"
            >
              {{ strings.countSubcategoryInCategoryCounts }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.countSubcategoryInCategoryCountsHint }}</p>
          </div>
        </FormSection>

        <FormSection :title="strings.aiTitle" :subtitle="strings.aiDesc">
          <div class="form-group">
            <NcCheckboxRadioSwitch v-model="formData.enable_thread_summaries" type="switch">
              {{ strings.enableThreadSummaries }}
            </NcCheckboxRadioSwitch>
            <p class="hint">{{ strings.enableThreadSummariesHint }}</p>
          </div>
        </FormSection>

        <!-- Actions -->
        <div class="form-actions">
          <NcButton :disabled="saving || !hasChanges" @click="resetForm">
            {{ strings.cancel }}
          </NcButton>
          <NcButton variant="primary" :disabled="saving || !hasChanges" @click="saveSettings">
            <template #icon>
              <NcLoadingIcon v-if="saving" :size="20" />
              <CheckIcon v-else :size="20" />
            </template>
            {{ strings.save }}
          </NcButton>
        </div>

        <!-- Success message -->
        <div v-if="saveSuccess" class="success-message">
          <CheckIcon :size="20" />
          <span>{{ strings.saveSuccess }}</span>
        </div>
      </div>
    </div>
  </PageWrapper>
</template>

<script lang="ts">
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import PageWrapper from '@/components/PageWrapper'
import PageHeader from '@/components/PageHeader'
import FormSection from '@/components/FormSection'
import ReplyDepthField from '@/components/ReplyDepthField'
import CheckIcon from '@icons/Check.vue'
import { ocs } from '@/axios'
import { t } from '@nextcloud/l10n'
import { usePublicSettings } from '@/composables/usePublicSettings'

interface Settings {
  title: string
  subtitle: string
  allow_guest_access: boolean
  public_edit_history: boolean
  allow_edit_history_user_override: boolean
  enable_signatures: boolean
  count_subcategory_in_category_counts: boolean
  max_reply_depth: number
  enable_thread_summaries: boolean
  thread_owner_moderation: boolean
  default_notify_frequency: 'instant' | 'daily' | 'weekly'
}

export default defineComponent({
  name: 'AdminGeneralSettings',
  components: {
    NcButton,
    NcEmptyContent,
    NcLoadingIcon,
    NcTextField,
    NcTextArea,
    NcCheckboxRadioSwitch,
    FormSection,
    ReplyDepthField,
    PageHeader,
    PageWrapper,
    CheckIcon,
  },
  setup() {
    const { refresh: refreshPublicSettings } = usePublicSettings()

    return {
      refreshPublicSettings,
    }
  },
  data() {
    return {
      loading: false,
      saving: false,
      saveSuccess: false,
      error: null as string | null,
      originalData: {
        title: '',
        subtitle: '',
        allow_guest_access: false,
        public_edit_history: true,
        allow_edit_history_user_override: false,
        enable_signatures: true,
        count_subcategory_in_category_counts: true,
        max_reply_depth: 5,
        enable_thread_summaries: true,
        thread_owner_moderation: false,
        default_notify_frequency: 'instant',
      } as Settings,
      formData: {
        title: '',
        subtitle: '',
        allow_guest_access: false,
        public_edit_history: true,
        allow_edit_history_user_override: false,
        enable_signatures: true,
        count_subcategory_in_category_counts: true,
        max_reply_depth: 5,
        enable_thread_summaries: true,
        thread_owner_moderation: false,
        default_notify_frequency: 'instant',
      } as Settings,

      strings: {
        title: t('forum', 'General settings'),
        subtitle: t('forum', 'Configure general forum settings'),
        loading: t('forum', 'Loading settings …'),
        errorTitle: t('forum', 'Error loading settings'),
        retry: t('forum', 'Retry'),
        appearanceTitle: t('forum', 'Appearance'),
        appearanceDesc: t('forum', 'Customize how your forum looks to people'),
        forumTitle: t('forum', 'Forum title'),
        forumTitlePlaceholder: t('forum', 'Forum'),
        forumTitleHint: t('forum', 'Displayed at the top of the forum home page'),
        forumSubtitle: t('forum', 'Forum subtitle'),
        forumSubtitlePlaceholder: t('forum', 'Welcome to the forum'),
        forumSubtitleHint: t('forum', 'A brief description shown below the title'),
        accessControlTitle: t('forum', 'Access control'),
        accessControlDesc: t('forum', 'Manage who can access the forum'),
        allowGuestAccess: t('forum', 'Allow guest access'),
        allowGuestAccessHint: t(
          'forum',
          'When enabled, unauthenticated users can view forum content in read-only mode',
        ),
        moderationTitle: t('forum', 'Thread moderation'),
        moderationDesc: t('forum', 'Let people moderate the threads they start'),
        threadOwnerModeration: t('forum', 'Thread owners moderate their threads'),
        threadOwnerModerationHint: t(
          'forum',
          'When enabled, the owner of a thread can lock it, delete replies in it, ban people from replying, pick co-moderators and hand the thread to someone else. Co-moderators can lock the thread, delete replies and ban people. Category moderators keep full control. Each category can override this setting.',
        ),
        notificationsTitle: t('forum', 'Notifications'),
        notificationsDesc: t(
          'forum',
          'How often forum notifications are delivered to accounts that have not chosen themselves',
        ),
        defaultNotifyFrequencyHint: t(
          'forum',
          'With a digest, notifications wait and arrive together once a day or once a week, at the time each account picks (08:00 on Monday unless they change it). Accounts can always choose differently in their preferences.',
        ),
        editHistoryTitle: t('forum', 'Edit history'),
        editHistoryDesc: t('forum', 'Control who can view the edit history of posts'),
        publicEditHistory: t('forum', 'Allow all accounts to view edit history'),
        publicEditHistoryHint: t(
          'forum',
          'When enabled, any account can view the edit history of any post. When disabled, only post owners can view their own edit history. Administration and moderators can always view edit history.',
        ),
        allowEditHistoryUserOverride: t('forum', 'Allow accounts to hide their own edit history'),
        allowEditHistoryUserOverrideHint: t(
          'forum',
          'When enabled, accounts can choose to hide their edit history from other accounts in their preferences.',
        ),
        signaturesTitle: t('forum', 'Posts'),
        signaturesDesc: t('forum', 'Configure posting features'),
        enableSignatures: t('forum', 'Enable signatures'),
        enableSignaturesHint: t(
          'forum',
          'When enabled, accounts can set a signature in their preferences that appears at the bottom of their posts.',
        ),
        categoryCountsTitle: t('forum', 'Category counts'),
        categoryCountsDesc: t(
          'forum',
          'Configure how thread and reply counts are calculated for categories',
        ),
        countSubcategoryInCategoryCounts: t(
          'forum',
          'Count subcategory threads/replies in category counts',
        ),
        countSubcategoryInCategoryCountsHint: t(
          'forum',
          'When enabled, category cards will show total threads/replies from all subcategories combined. When disabled, only the threads/replies from the category itself will be counted.',
        ),
        aiTitle: t('forum', 'Artificial intelligence'),
        aiDesc: t('forum', 'Features that use the AI provider configured in Nextcloud'),
        enableThreadSummaries: t('forum', 'Allow summarizing threads'),
        enableThreadSummariesHint: t(
          'forum',
          'When enabled, signed-in accounts can request an AI-generated summary of a thread. The posts they can read are sent to the text summary provider set up in the Nextcloud artificial intelligence settings, which may be an external service. The option only appears when such a provider is available.',
        ),
        save: t('forum', 'Save'),
        cancel: t('forum', 'Cancel'),
        saveSuccess: t('forum', 'Settings saved'),
      },
    }
  },
  computed: {
    frequencyOptions(): { value: Settings['default_notify_frequency']; label: string }[] {
      return [
        { value: 'instant', label: t('forum', 'Instantly') },
        { value: 'daily', label: t('forum', 'In a daily digest') },
        { value: 'weekly', label: t('forum', 'In a weekly digest') },
      ]
    },
    hasChanges(): boolean {
      return (
        this.formData.title !== this.originalData.title ||
        this.formData.subtitle !== this.originalData.subtitle ||
        this.formData.allow_guest_access !== this.originalData.allow_guest_access ||
        this.formData.public_edit_history !== this.originalData.public_edit_history ||
        this.formData.allow_edit_history_user_override !==
          this.originalData.allow_edit_history_user_override ||
        this.formData.enable_signatures !== this.originalData.enable_signatures ||
        this.formData.count_subcategory_in_category_counts !==
          this.originalData.count_subcategory_in_category_counts ||
        this.formData.max_reply_depth !== this.originalData.max_reply_depth ||
        this.formData.enable_thread_summaries !== this.originalData.enable_thread_summaries ||
        this.formData.thread_owner_moderation !== this.originalData.thread_owner_moderation ||
        this.formData.default_notify_frequency !== this.originalData.default_notify_frequency
      )
    },
  },
  created() {
    this.loadSettings()
  },
  methods: {
    async loadSettings(): Promise<void> {
      try {
        this.loading = true
        this.error = null

        const response = await ocs.get<Settings>('/admin/settings')
        this.originalData = { ...response.data }
        this.formData = { ...response.data }
      } catch (e) {
        console.error('Failed to load settings', e)
        this.error = (e as Error).message || t('forum', 'An unexpected error occurred')
      } finally {
        this.loading = false
      }
    },

    async saveSettings(): Promise<void> {
      try {
        this.saving = true
        this.saveSuccess = false

        await ocs.put('/admin/settings', this.formData)

        this.originalData = { ...this.formData }
        this.saveSuccess = true

        // Refresh public settings in the composable to update cached values
        await this.refreshPublicSettings()

        // Hide success message after 3 seconds
        setTimeout(() => {
          this.saveSuccess = false
        }, 3000)
      } catch (e) {
        console.error('Failed to save settings', e)
        this.error = (e as Error).message || t('forum', 'Failed to save settings')
      } finally {
        this.saving = false
      }
    },

    resetForm(): void {
      this.formData = { ...this.originalData }
      this.saveSuccess = false
    },
  },
})
</script>

<style scoped lang="scss">
.admin-general-settings {
  .page-header {
    margin-bottom: 24px;

    h2 {
      margin: 0 0 6px 0;
    }
  }

  .settings-form {
    .form-section {
      margin-bottom: 32px;
    }

    .form-group {
      margin-bottom: 24px;

      &:last-child {
        margin-bottom: 0;
      }

      label {
        display: block;
        margin-bottom: 8px;
        font-weight: 500;
        color: var(--color-main-text);
      }

      .hint {
        margin: 6px 0 0 0;
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
      }
    }

    .form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 12px;
      align-items: center;
      margin-top: 32px;
      padding-top: 16px;
      border-top: 1px solid var(--color-border);
    }

    .success-message {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-top: 16px;
      padding: 12px 16px;
      background: var(--color-success-light);
      color: var(--color-success-dark);
      border-radius: 6px;
      font-weight: 500;
    }
  }
}
</style>
