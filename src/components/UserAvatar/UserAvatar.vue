<template>
  <div
    v-if="!isDeleted && !isGuest"
    class="user-avatar"
    :style="{ height: size + 'px' }"
    :class="{ clickable: isClickable }"
    @click="handleClick"
  >
    <NcAvatar :user="userId" :size="size" :disable-menu="disableMenu" />
  </div>
  <div v-else class="user-avatar">
    <NcAvatar :display-name="avatarDisplayName" :size="size" />
  </div>
</template>

<script lang="ts">
import { defineComponent } from 'vue'
import NcAvatar from '@nextcloud/vue/components/NcAvatar'

export default defineComponent({
  name: 'UserAvatar',
  components: {
    NcAvatar,
  },
  props: {
    userId: {
      type: String,
      required: true,
    },
    displayName: {
      type: String,
      default: '',
    },
    size: {
      type: Number,
      default: 32,
    },
    isDeleted: {
      type: Boolean,
      default: false,
    },
    isGuest: {
      type: Boolean,
      default: false,
    },
    clickable: {
      type: Boolean,
      default: true,
    },
    disableMenu: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['click'],
  computed: {
    isClickable(): boolean {
      return this.clickable && !this.isDeleted && !this.isGuest
    },
    avatarDisplayName(): string {
      if (!this.isGuest || !this.displayName) {
        return this.displayName
      }
      // Split CamelCase into words so NcAvatar generates 2-letter initials
      // e.g. "BrightMountain42" → "Bright Mountain"
      return this.displayName.replace(/[0-9]+$/, '').replace(/([a-z])([A-Z])/g, '$1 $2')
    },
  },
  methods: {
    handleClick(event: MouseEvent): void {
      if (this.isClickable) {
        event.stopPropagation()
        this.$emit('click', this.userId)
        this.$router.push(`/u/${this.userId}`)
      }
    },
  },
})
</script>

<style scoped lang="scss">
.user-avatar {
  &.clickable {
    cursor: pointer !important;

    :deep(.avatardiv) {
      cursor: pointer !important;
    }

    :deep(.avatardiv *) {
      cursor: pointer !important;
    }

    &:hover {
      opacity: 0.8;
    }

    &:hover :deep(.avatardiv) {
      opacity: 0.8;
    }
  }
}
</style>
