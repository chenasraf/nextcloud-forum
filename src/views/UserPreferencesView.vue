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
      </AppToolbar>
    </template>

    <div class="user-preferences-view">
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
          <NcButton @click="loadPreferences">{{ strings.retry }}</NcButton>
        </template>
      </NcEmptyContent>

      <!-- Preferences form -->
      <div v-else class="preferences-form">
        <!-- Thread Subscriptions Section -->
        <div class="form-section">
          <h3>{{ strings.subscriptionsTitle }}</h3>
          <p class="section-description muted">{{ strings.subscriptionsDesc }}</p>

          <div class="preference-item">
            <NcCheckboxRadioSwitch v-model="formData.auto_subscribe_created_threads">
              {{ strings.autoSubscribeCreatedLabel }}
            </NcCheckboxRadioSwitch>
            <p class="preference-hint">{{ strings.autoSubscribeCreatedHint }}</p>
          </div>

          <div class="preference-item">
            <NcCheckboxRadioSwitch v-model="formData.auto_subscribe_replied_threads">
              {{ strings.autoSubscribeRepliedLabel }}
            </NcCheckboxRadioSwitch>
            <p class="preference-hint">{{ strings.autoSubscribeRepliedHint }}</p>
          </div>

          <div class="preference-item">
            <NcCheckboxRadioSwitch v-model="formData.notify_post_replies">
              {{ strings.notifyPostRepliesLabel }}
            </NcCheckboxRadioSwitch>
            <p class="preference-hint">{{ strings.notifyPostRepliesHint }}</p>
          </div>

          <div class="preference-item">
            <label class="preference-label">{{ strings.notifyFrequencyLabel }}</label>
            <NcCheckboxRadioSwitch
              v-for="option in frequencyOptions"
              :key="option.value"
              v-model="formData.notify_frequency"
              :value="option.value"
              name="notify_frequency"
              type="radio"
              :data-test="`notify-frequency-${option.value}`"
            >
              {{ option.label }}
            </NcCheckboxRadioSwitch>
            <p class="preference-hint">{{ strings.notifyFrequencyHint }}</p>
          </div>

          <template v-if="formData.notify_frequency !== 'instant'">
            <div class="preference-item digest-schedule">
              <div v-if="formData.notify_frequency === 'weekly'" class="digest-schedule__field">
                <label class="preference-label" for="forum-digest-weekday">
                  {{ strings.digestWeekdayLabel }}
                </label>
                <NcSelect
                  v-model="selectedWeekday"
                  input-id="forum-digest-weekday"
                  :options="weekdayOptions"
                  :clearable="false"
                  label="label"
                  track-by="value"
                />
              </div>
              <div class="digest-schedule__field">
                <label class="preference-label" for="forum-digest-hour">
                  {{ strings.digestHourLabel }}
                </label>
                <NcSelect
                  v-model="selectedHour"
                  input-id="forum-digest-hour"
                  :options="hourOptions"
                  :clearable="false"
                  label="label"
                  track-by="value"
                />
              </div>
              <p class="preference-hint digest-schedule__hint">{{ timezoneHint }}</p>
            </div>

            <div class="preference-item">
              <NcCheckboxRadioSwitch v-model="formData.notify_mentions_instantly">
                {{ strings.mentionsInstantlyLabel }}
              </NcCheckboxRadioSwitch>
              <p class="preference-hint">{{ strings.mentionsInstantlyHint }}</p>
            </div>
          </template>
        </div>

        <!-- Navigation Section -->
        <div class="form-section">
          <h3>{{ strings.navigationTitle }}</h3>
          <p class="section-description muted">{{ strings.navigationDesc }}</p>

          <div class="preference-item">
            <NcCheckboxRadioSwitch v-model="showUnreadCounts">
              {{ strings.showUnreadCountsLabel }}
            </NcCheckboxRadioSwitch>
            <p class="preference-hint">{{ strings.showUnreadCountsHint }}</p>
          </div>
        </div>

        <!-- Files Section -->
        <div class="form-section">
          <h3>{{ strings.filesTitle }}</h3>
          <p class="section-description muted">{{ strings.filesDesc }}</p>

          <div class="preference-item">
            <label class="preference-label">{{ strings.uploadBehaviorLabel }}</label>
            <NcCheckboxRadioSwitch
              v-model="formData.upload_behavior"
              value="configured"
              name="upload_behavior"
              type="radio"
            >
              {{ strings.uploadBehaviorConfigured }}
            </NcCheckboxRadioSwitch>
            <NcCheckboxRadioSwitch
              v-model="formData.upload_behavior"
              value="prompt"
              name="upload_behavior"
              type="radio"
            >
              {{ strings.uploadBehaviorPrompt }}
            </NcCheckboxRadioSwitch>
            <p class="preference-hint">{{ strings.uploadBehaviorHint }}</p>
          </div>

          <template v-if="formData.upload_behavior === 'configured'">
            <div class="preference-item">
              <label class="preference-label">{{ strings.uploadDirectoryLabel }}</label>
              <div class="directory-input-group">
                <NcTextField
                  :model-value="displayedUploadDirectory"
                  :placeholder="strings.uploadDirectoryPlaceholder"
                  :readonly="true"
                  class="directory-input"
                />
                <NcButton @click="browseDirectory">
                  <template #icon>
                    <FolderIcon :size="20" />
                  </template>
                  {{ strings.browse }}
                </NcButton>
              </div>
              <p class="preference-hint">{{ strings.uploadDirectoryHint }}</p>
            </div>

            <div class="preference-item">
              <NcCheckboxRadioSwitch v-model="formData.use_category_upload_path">
                {{ strings.useCategoryUploadPathLabel }}
              </NcCheckboxRadioSwitch>
              <p class="preference-hint">{{ strings.useCategoryUploadPathHint }}</p>
            </div>
          </template>
        </div>

        <!-- Signature Section -->
        <div v-if="signaturesEnabled" class="form-section">
          <h3>{{ strings.signatureTitle }}</h3>
          <p class="section-description muted">{{ strings.signatureDesc }}</p>

          <div class="preference-item">
            <label class="preference-label">{{ strings.signatureLabel }}</label>
            <BBCodeEditor
              v-model="formData.signature"
              :placeholder="strings.signaturePlaceholder"
              :rows="3"
              min-height="5rem"
            />
            <p class="preference-hint">{{ strings.signatureHint }}</p>
          </div>
        </div>

        <!-- Privacy Section -->
        <div v-if="showPrivacySection" class="form-section">
          <h3>{{ strings.privacyTitle }}</h3>
          <p class="section-description muted">{{ strings.privacyDesc }}</p>

          <div class="preference-item">
            <NcCheckboxRadioSwitch v-model="formData.hide_edit_history">
              {{ strings.hideEditHistory }}
            </NcCheckboxRadioSwitch>
            <p class="preference-hint">{{ strings.hideEditHistoryHint }}</p>
          </div>
        </div>

        <!-- Actions -->
        <div class="form-actions">
          <NcButton :disabled="saving || !hasChanges" @click="resetForm">
            {{ strings.cancel }}
          </NcButton>
          <NcButton variant="primary" :disabled="saving || !hasChanges" @click="savePreferences">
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
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import AppToolbar from '@/components/AppToolbar'
import PageWrapper from '@/components/PageWrapper'
import PageHeader from '@/components/PageHeader'
import BBCodeEditor from '@/components/BBCodeEditor'
import ArrowLeftIcon from '@icons/ArrowLeft.vue'
import CheckIcon from '@icons/Check.vue'
import FolderIcon from '@icons/Folder.vue'
import { t, getCanonicalLocale, getDayNames } from '@nextcloud/l10n'
import { getFilePickerBuilder, FilePickerType } from '@nextcloud/dialogs'
import { usePublicSettings } from '@/composables/usePublicSettings'
import {
  useUserPreferences,
  type NotifyFrequency,
  type UserPreferences,
} from '@/composables/useUserPreferences'

interface SelectOption {
  value: number
  label: string
}

export default defineComponent({
  name: 'UserPreferencesView',
  components: {
    NcButton,
    NcEmptyContent,
    NcLoadingIcon,
    NcCheckboxRadioSwitch,
    NcTextField,
    NcSelect,
    AppToolbar,
    PageWrapper,
    PageHeader,
    BBCodeEditor,
    ArrowLeftIcon,
    CheckIcon,
    FolderIcon,
  },
  setup() {
    const { settings: publicSettings, fetchPublicSettings } = usePublicSettings()
    fetchPublicSettings()

    const { fetchUserPreferences, savePreferences: savePreferencesToServer } = useUserPreferences()

    return {
      publicSettings,
      fetchUserPreferences,
      savePreferencesToServer,
    }
  },
  data() {
    return {
      loading: false,
      saving: false,
      saveSuccess: false,
      error: null as string | null,
      originalData: {
        auto_subscribe_created_threads: true,
        auto_subscribe_replied_threads: false,
        upload_directory: 'Forum',
        signature: '',
        hide_edit_history: false,
        use_category_upload_path: true,
        upload_behavior: 'configured',
        notify_post_replies: true,
        show_unread_counts: 'threads',
        notify_frequency: 'instant',
        digest_hour: 8,
        digest_weekday: 1,
        notify_mentions_instantly: true,
        for_you_banner_dismissed_at: 0,
      } as UserPreferences,
      formData: {
        auto_subscribe_created_threads: true,
        auto_subscribe_replied_threads: false,
        upload_directory: 'Forum',
        signature: '',
        hide_edit_history: false,
        use_category_upload_path: true,
        upload_behavior: 'configured',
        notify_post_replies: true,
        show_unread_counts: 'threads',
        notify_frequency: 'instant',
        digest_hour: 8,
        digest_weekday: 1,
        notify_mentions_instantly: true,
        for_you_banner_dismissed_at: 0,
      } as UserPreferences,

      strings: {
        title: t('forum', 'Preferences'),
        subtitle: t('forum', 'Customize your forum experience'),
        back: t('forum', 'Back'),
        loading: t('forum', 'Loading preferences …'),
        errorTitle: t('forum', 'Error loading preferences'),
        retry: t('forum', 'Retry'),
        subscriptionsTitle: t('forum', 'Notifications'),
        subscriptionsDesc: t('forum', 'Configure how you receive notifications'),
        autoSubscribeCreatedLabel: t('forum', 'Auto-subscribe to threads I create'),
        autoSubscribeCreatedHint: t(
          'forum',
          'When enabled, you will automatically receive notifications for replies to threads you create',
        ),
        autoSubscribeRepliedLabel: t('forum', 'Auto-subscribe to threads I reply to'),
        autoSubscribeRepliedHint: t(
          'forum',
          'When enabled, you will automatically receive notifications for new replies in threads you have replied to',
        ),
        notifyPostRepliesLabel: t('forum', 'Notify me about replies to my posts'),
        notifyPostRepliesHint: t(
          'forum',
          'When enabled, you will receive a notification when someone replies directly to one of your posts',
        ),
        notifyFrequencyLabel: t('forum', 'Deliver forum notifications'),
        notifyFrequencyHint: t(
          'forum',
          'With a digest, notifications wait and arrive together at the time you choose. Nextcloud then emails them according to your email settings for notifications. Everything stays on your "For you" page in the meantime.',
        ),
        digestHourLabel: t('forum', 'Time:'),
        digestWeekdayLabel: t('forum', 'Day:'),
        mentionsInstantlyLabel: t('forum', 'Always notify me instantly about mentions'),
        mentionsInstantlyHint: t(
          'forum',
          'When enabled, mentions of you are delivered right away instead of waiting for the digest',
        ),
        navigationTitle: t('forum', 'Navigation'),
        navigationDesc: t('forum', 'Configure how categories and threads are listed'),
        showUnreadCountsLabel: t('forum', 'Show unread counts'),
        showUnreadCountsHint: t(
          'forum',
          'When enabled, the number of unread threads is shown next to each category and the number of unread replies next to each thread. Collapsed categories include the unread threads of their subcategories.',
        ),
        filesTitle: t('forum', 'Files'),
        filesDesc: t('forum', 'Configure file upload settings'),
        uploadDirectoryLabel: t('forum', 'Upload directory'),
        uploadDirectoryPlaceholder: t('forum', 'Pick a folder …'),
        uploadDirectoryHint: t(
          'forum',
          'Files attached to threads or replies will be uploaded to this directory in your Nextcloud files. The path resolves to your own files; other users will see the same folder at its location in their own files.',
        ),
        uploadBehaviorLabel: t('forum', 'Upload behavior'),
        uploadBehaviorConfigured: t('forum', 'Always upload to chosen directory'),
        uploadBehaviorPrompt: t('forum', 'Always prompt for upload location'),
        uploadBehaviorHint: t(
          'forum',
          'Whether attachment uploads use your configured directory or ask you to pick a destination each time',
        ),
        useCategoryUploadPathLabel: t('forum', 'Use category-specific paths when available'),
        useCategoryUploadPathHint: t(
          'forum',
          'When a category has its own attachments folder configured, uploads in that category go there instead of your default upload directory',
        ),
        browse: t('forum', 'Browse'),
        save: t('forum', 'Save'),
        cancel: t('forum', 'Cancel'),
        saveSuccess: t('forum', 'Preferences saved'),
        signatureTitle: t('forum', 'Signature'),
        signatureDesc: t(
          'forum',
          'Your signature appears at the bottom of your threads or replies',
        ),
        signatureLabel: t('forum', 'Signature'),
        signatureHint: t('forum', 'You can use BBCode formatting in your signature'),
        signaturePlaceholder: t('forum', 'Enter your signature …'),
        privacyTitle: t('forum', 'Privacy'),
        privacyDesc: t('forum', 'Control the visibility of your activity'),
        hideEditHistory: t('forum', 'Hide my edit history from other accounts'),
        hideEditHistoryHint: t(
          'forum',
          'When enabled, other accounts cannot view the edit history of your posts. Administration and moderators can always view edit history.',
        ),
      },
    }
  },
  computed: {
    hasChanges(): boolean {
      return (
        this.formData.auto_subscribe_created_threads !==
          this.originalData.auto_subscribe_created_threads ||
        this.formData.auto_subscribe_replied_threads !==
          this.originalData.auto_subscribe_replied_threads ||
        this.formData.upload_directory !== this.originalData.upload_directory ||
        this.formData.upload_directory_folder_id !== this.originalData.upload_directory_folder_id ||
        this.formData.signature !== this.originalData.signature ||
        this.formData.hide_edit_history !== this.originalData.hide_edit_history ||
        this.formData.use_category_upload_path !== this.originalData.use_category_upload_path ||
        this.formData.upload_behavior !== this.originalData.upload_behavior ||
        this.formData.notify_post_replies !== this.originalData.notify_post_replies ||
        this.formData.show_unread_counts !== this.originalData.show_unread_counts ||
        this.formData.notify_frequency !== this.originalData.notify_frequency ||
        this.formData.digest_hour !== this.originalData.digest_hour ||
        this.formData.digest_weekday !== this.originalData.digest_weekday ||
        this.formData.notify_mentions_instantly !== this.originalData.notify_mentions_instantly
      )
    },
    frequencyOptions(): { value: NotifyFrequency; label: string }[] {
      return [
        { value: 'instant', label: t('forum', 'Instantly') },
        { value: 'daily', label: t('forum', 'In a daily digest') },
        { value: 'weekly', label: t('forum', 'In a weekly digest') },
      ]
    },
    hourOptions(): SelectOption[] {
      const format = new Intl.DateTimeFormat(getCanonicalLocale(), {
        hour: 'numeric',
        minute: '2-digit',
      })
      return Array.from({ length: 24 }, (_, hour) => ({
        value: hour,
        label: format.format(new Date(2000, 0, 1, hour)),
      }))
    },
    weekdayOptions(): SelectOption[] {
      // getDayNames() starts on Sunday; ISO weekdays run 1 (Monday) to 7 (Sunday)
      const names = getDayNames()
      return [1, 2, 3, 4, 5, 6, 7].map((weekday) => ({
        value: weekday,
        label: names[weekday % 7] ?? String(weekday),
      }))
    },
    selectedHour: {
      get(): SelectOption | undefined {
        return this.hourOptions.find((option) => option.value === this.formData.digest_hour)
      },
      set(option: SelectOption | null): void {
        if (option) this.formData.digest_hour = option.value
      },
    },
    selectedWeekday: {
      get(): SelectOption | undefined {
        return this.weekdayOptions.find((option) => option.value === this.formData.digest_weekday)
      },
      set(option: SelectOption | null): void {
        if (option) this.formData.digest_weekday = option.value
      },
    },
    timezoneHint(): string {
      return t('forum', 'Times are in your timezone ({timezone})', {
        timezone: this.formData.digest_timezone ?? '',
      })
    },
    showUnreadCounts: {
      get(): boolean {
        return this.formData.show_unread_counts !== 'off'
      },
      set(show: boolean): void {
        this.formData.show_unread_counts = show ? 'threads' : 'off'
      },
    },
    displayedUploadDirectory(): string {
      return this.formData.upload_directory_resolved_path ?? this.formData.upload_directory ?? ''
    },
    signaturesEnabled(): boolean {
      return this.publicSettings?.enable_signatures ?? true
    },
    showPrivacySection(): boolean {
      return (
        !!this.publicSettings?.public_edit_history &&
        !!this.publicSettings?.allow_edit_history_user_override
      )
    },
  },
  created() {
    this.loadPreferences()
  },
  methods: {
    async loadPreferences(): Promise<void> {
      try {
        this.loading = true
        this.error = null

        const prefs = await this.fetchUserPreferences(true)
        if (prefs) {
          this.originalData = { ...prefs }
          this.formData = { ...prefs }
        }
      } catch (e) {
        console.error('Failed to load preferences', e)
        this.error = (e as Error).message || t('forum', 'An unexpected error occurred')
      } finally {
        this.loading = false
      }
    },

    async savePreferences(): Promise<void> {
      try {
        this.saving = true
        this.saveSuccess = false

        // Only send what changed: storing an untouched notification frequency would pin the
        // account to the current forum default instead of following it
        const changed = Object.fromEntries(
          Object.entries(this.formData).filter(
            ([key, value]) => value !== this.originalData[key as keyof UserPreferences],
          ),
        ) as Partial<UserPreferences>
        const saved = await this.savePreferencesToServer(changed)
        if (saved) {
          this.originalData = { ...saved }
          this.formData = { ...saved }
        } else {
          this.originalData = { ...this.formData }
        }
        this.saveSuccess = true

        // Hide success message after 3 seconds
        setTimeout(() => {
          this.saveSuccess = false
        }, 3000)
      } catch (e) {
        console.error('Failed to save preferences', e)
        this.error = (e as Error).message || t('forum', 'Failed to save preferences')
      } finally {
        this.saving = false
      }
    },

    resetForm(): void {
      this.formData = { ...this.originalData }
      this.saveSuccess = false
    },

    goBack(): void {
      this.$router.back()
    },

    async browseDirectory(): Promise<void> {
      try {
        const picker = getFilePickerBuilder(t('forum', 'Select upload directory'))
          .setMultiSelect(false)
          .setType(FilePickerType.Choose)
          .allowDirectories()
          .build()

        const nodes = await picker.pickNodes()
        const node = Array.isArray(nodes) ? nodes[0] : undefined
        const fileId = node?.fileid
        if (!fileId) {
          return
        }

        const rawPath =
          (node as { path?: string }).path ?? (node as { source?: string }).source ?? ''
        const relPath = rawPath.startsWith('/') ? rawPath.substring(1) : rawPath

        // Store both: the file ID is authoritative; the string path is a
        // human-readable label/fallback that gets cached on the server.
        this.formData.upload_directory_folder_id = fileId
        this.formData.upload_directory = relPath
        this.formData.upload_directory_resolved_path = relPath
      } catch (e) {
        if (e instanceof Error && !e.message.includes('No nodes selected')) {
          console.error('Failed to pick directory', e)
        }
      }
    },
  },
})
</script>

<style scoped lang="scss">
.user-preferences-view {
  .page-header {
    margin-bottom: 24px;

    h2 {
      margin: 0 0 6px 0;
    }
  }

  .preferences-form {
    .form-section {
      margin-bottom: 32px;
      padding: 24px;
      background: var(--color-main-background);
      border: 1px solid var(--color-border);
      border-radius: 8px;

      h3 {
        margin: 0 0 8px 0;
        font-size: 1.1rem;
        font-weight: 600;
      }

      .section-description {
        margin: 0 0 20px 0;
        font-size: 0.9rem;
      }
    }

    .preference-item {
      padding: 12px 0;

      .preference-label {
        display: block;
        margin-bottom: 8px;
        font-weight: 500;
      }

      .directory-input-group {
        display: flex;
        gap: 8px;
        align-items: center;

        .directory-input {
          flex: 1;
        }
      }

      .preference-hint {
        margin: 8px 0 0 0;
        font-size: 0.85rem;
        color: var(--color-text-maxcontrast);
        line-height: 1.4;
      }

      &.digest-schedule {
        display: flex;
        flex-wrap: wrap;
        gap: 16px;

        .digest-schedule__field {
          min-width: 200px;
        }

        .digest-schedule__hint {
          flex-basis: 100%;
          margin-top: 0;
        }
      }
    }

    .form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 12px;
      align-items: center;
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
