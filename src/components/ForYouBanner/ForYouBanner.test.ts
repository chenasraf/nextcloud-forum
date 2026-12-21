import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises, RouterLinkStub } from '@vue/test-utils'
import { ref } from 'vue'
import { createIconMock } from '@/test-utils'
import type { ForYouSummary } from '@/types'

const mockSummary = ref<ForYouSummary>({
  mentions: 0,
  replies: 0,
  threads: 0,
  total: 0,
  newestAt: null,
})
const mockShowBanner = ref(false)
const mockDismissBanner = vi.fn()

vi.mock('@/composables/useForYou', () => ({
  useForYou: () => ({
    summary: mockSummary,
    showBanner: mockShowBanner,
    dismissBanner: mockDismissBanner,
  }),
}))

vi.mock('@icons/BellOutline.vue', () => createIconMock('BellOutlineIcon'))
vi.mock('@icons/Close.vue', () => createIconMock('CloseIcon'))

import ForYouBanner from './ForYouBanner.vue'

describe('ForYouBanner', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockSummary.value = { mentions: 2, replies: 1, threads: 0, total: 3, newestAt: 100 }
    mockShowBanner.value = true
  })

  const createWrapper = () =>
    mount(ForYouBanner, { global: { stubs: { RouterLink: RouterLinkStub } } })

  it('is hidden when there is nothing new', () => {
    mockShowBanner.value = false
    const wrapper = createWrapper()

    expect(wrapper.find('[data-test="for-you-banner"]').exists()).toBe(false)
  })

  it('links to the "For you" page and lists only the kinds that have items', () => {
    const wrapper = createWrapper()

    expect(wrapper.findComponent(RouterLinkStub).props('to')).toBe('/for-you')
    expect(wrapper.text()).toContain('3 unread items for you')
    expect(wrapper.text()).toContain('2 mentions')
    expect(wrapper.text()).toContain('1 reply to your posts')
    expect(wrapper.text()).not.toContain('followed thread')
  })

  it('hides itself until something newer arrives', async () => {
    const wrapper = createWrapper()

    await wrapper.find('[data-test="for-you-banner-dismiss"]').trigger('click')
    await flushPromises()

    expect(mockDismissBanner).toHaveBeenCalled()
  })
})
