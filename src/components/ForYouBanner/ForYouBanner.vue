<template>
  <div v-if="showBanner" class="for-you-banner" role="status" data-test="for-you-banner">
    <BellOutlineIcon :size="24" class="for-you-banner__icon" />
    <div class="for-you-banner__body">
      <router-link to="/for-you" class="for-you-banner__title">{{ titleText }}</router-link>
      <ul class="for-you-banner__counts">
        <li v-if="summary.mentions > 0">{{ mentionsText }}</li>
        <li v-if="summary.replies > 0">{{ repliesText }}</li>
        <li v-if="summary.threads > 0">{{ threadsText }}</li>
      </ul>
    </div>
    <NcButton
      variant="tertiary"
      :aria-label="strings.dismiss"
      :title="strings.dismiss"
      data-test="for-you-banner-dismiss"
      @click="dismissBanner"
    >
      <template #icon>
        <CloseIcon :size="20" />
      </template>
    </NcButton>
  </div>
</template>

<script lang="ts">
import { defineComponent } from 'vue'
import { t, n } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import BellOutlineIcon from '@icons/BellOutline.vue'
import CloseIcon from '@icons/Close.vue'
import { useForYou } from '@/composables/useForYou'

export default defineComponent({
  name: 'ForYouBanner',
  components: {
    NcButton,
    BellOutlineIcon,
    CloseIcon,
  },
  setup() {
    const { summary, showBanner, dismissBanner } = useForYou()
    return { summary, showBanner, dismissBanner }
  },
  data() {
    return {
      strings: {
        dismiss: t('forum', 'Hide until there is something new'),
      },
    }
  },
  computed: {
    titleText(): string {
      return n('forum', '%n unread item for you', '%n unread items for you', this.summary.total)
    },
    mentionsText(): string {
      return n('forum', '%n mention', '%n mentions', this.summary.mentions)
    },
    repliesText(): string {
      return n('forum', '%n reply to your posts', '%n replies to your posts', this.summary.replies)
    },
    threadsText(): string {
      return n(
        'forum',
        '%n followed thread with new posts',
        '%n followed threads with new posts',
        this.summary.threads,
      )
    },
  },
})
</script>

<style scoped lang="scss">
.for-you-banner {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 16px;
  border-radius: var(--border-radius-large);
  border-inline-start: 4px solid var(--color-primary-element);
  background-color: var(--color-primary-element-light);

  &__icon {
    flex-shrink: 0;
    color: var(--color-primary-element);
  }

  &__body {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
  }

  &__title {
    color: var(--color-main-text);
    font-weight: bold;

    &:hover,
    &:focus-visible {
      text-decoration: underline;
    }
  }

  &__counts {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 16px;
    margin: 0;
    padding: 0;
    color: var(--color-text-maxcontrast);
    list-style: none;
  }
}
</style>
