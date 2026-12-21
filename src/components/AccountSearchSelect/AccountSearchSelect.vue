<template>
  <NcSelect
    :model-value="modelValue"
    :options="options"
    :placeholder="placeholder || strings.placeholder"
    :input-label="inputLabel"
    :loading="searching"
    :filterable="false"
    label="label"
    class="account-search-select"
    @update:model-value="$emit('update:modelValue', $event)"
    @search="handleSearch"
  >
    <template #option="option">
      <div class="account-option">
        <NcAvatar :user="option.id" :size="24" :show-user-status="false" />
        <span class="account-option-label">{{ option.label }}</span>
        <span class="account-option-id muted">@{{ option.id }}</span>
      </div>
    </template>
    <template #selected-option="option">
      <div class="account-option">
        <NcAvatar :user="option.id" :size="20" :show-user-status="false" />
        <span class="account-option-label">{{ option.label }}</span>
      </div>
    </template>
    <template #no-options>
      {{ query ? strings.noResults : strings.typeToSearch }}
    </template>
  </NcSelect>
</template>

<script lang="ts">
import { defineComponent, type PropType } from 'vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import { t } from '@nextcloud/l10n'
import { ocs } from '@/axios'

export interface AccountOption {
  id: string
  label: string
}

export default defineComponent({
  name: 'AccountSearchSelect',
  components: {
    NcSelect,
    NcAvatar,
  },
  props: {
    modelValue: {
      type: Object as PropType<AccountOption | null>,
      default: null,
    },
    inputLabel: {
      type: String,
      default: '',
    },
    placeholder: {
      type: String,
      default: '',
    },
    /** Account IDs left out of the results */
    excludeIds: {
      type: Array as PropType<string[]>,
      default: () => [],
    },
  },
  emits: ['update:modelValue'],
  data() {
    return {
      results: [] as AccountOption[],
      searching: false,
      query: '',
      searchTimeout: null as ReturnType<typeof setTimeout> | null,
      strings: {
        placeholder: t('forum', 'Search for an account …'),
        noResults: t('forum', 'No accounts found'),
        typeToSearch: t('forum', 'Type to search for an account'),
      },
    }
  },
  computed: {
    options(): AccountOption[] {
      return this.results.filter((option) => !this.excludeIds.includes(option.id))
    },
  },
  beforeUnmount() {
    if (this.searchTimeout) {
      clearTimeout(this.searchTimeout)
    }
  },
  methods: {
    handleSearch(query: string) {
      this.query = query
      if (this.searchTimeout) {
        clearTimeout(this.searchTimeout)
      }
      if (!query) {
        this.results = []
        return
      }
      this.searchTimeout = setTimeout(() => {
        this.fetchAccounts(query)
      }, 300)
    },

    async fetchAccounts(query: string) {
      try {
        this.searching = true
        const response = await ocs.get<AccountOption[]>('/users/autocomplete', {
          params: { search: query, limit: 10 },
        })
        this.results = (response.data || []).map((account) => ({
          id: account.id,
          label: account.label,
        }))
      } catch (e) {
        console.error('Error searching accounts:', e)
        this.results = []
      } finally {
        this.searching = false
      }
    },
  },
})
</script>

<style scoped lang="scss">
.account-search-select {
  width: 100%;
}

.account-option {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;

  .account-option-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .account-option-id {
    font-size: 0.85rem;
  }
}
</style>
