import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises, RouterLinkStub } from '@vue/test-utils'
import { createIconMock, createComponentMock } from '@/test-utils'
import type { ForYouItem, ForYouSummary } from '@/types'

// Uses global mock for @/axios from test-setup.ts

vi.mock('@/composables/useUserPreferences', async () => {
  const { ref } = await import('vue')
  return {
    useUserPreferences: () => ({
      preferences: ref({ for_you_banner_dismissed_at: 0 }),
      loaded: ref(true),
      savePreferences: vi.fn(),
    }),
  }
})

vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => ({
  default: {
    name: 'NcCheckboxRadioSwitch',
    template: '<label class="nc-checkbox"><input type="checkbox" /><slot /></label>',
    props: ['modelValue', 'type'],
    emits: ['update:model-value'],
  },
}))

vi.mock('@icons/ArrowLeft.vue', () => createIconMock('ArrowLeftIcon'))
vi.mock('@icons/At.vue', () => createIconMock('AtIcon'))
vi.mock('@icons/BellOutline.vue', () => createIconMock('BellOutlineIcon'))
vi.mock('@icons/CheckAll.vue', () => createIconMock('CheckAllIcon'))
vi.mock('@icons/MessageTextOutline.vue', () => createIconMock('MessageTextOutlineIcon'))
vi.mock('@icons/Refresh.vue', () => createIconMock('RefreshIcon'))
vi.mock('@icons/Reply.vue', () => createIconMock('ReplyIcon'))

vi.mock('@/components/PageWrapper', () =>
  createComponentMock('PageWrapper', {
    template: '<div class="page-wrapper-mock"><slot name="toolbar" /><slot /></div>',
  }),
)
vi.mock('@/components/AppToolbar', () =>
  createComponentMock('AppToolbar', {
    template: '<div class="app-toolbar-mock"><slot name="left" /><slot name="right" /></div>',
  }),
)
vi.mock('@/components/PageHeader', () =>
  createComponentMock('PageHeader', {
    template: '<div class="page-header-mock">{{ title }}</div>',
    props: ['title', 'subtitle'],
  }),
)
vi.mock('@/components/Pagination', () =>
  createComponentMock('Pagination', {
    template: '<div class="pagination-mock" />',
    props: ['currentPage', 'maxPages'],
  }),
)
vi.mock('@/components/UserAvatar', () =>
  createComponentMock('UserAvatar', {
    template: '<span class="avatar-mock" />',
    props: ['userId', 'displayName', 'isDeleted', 'isGuest', 'size', 'clickable', 'disableMenu'],
  }),
)

import ForYouView from '../ForYouView.vue'
import { ocs } from '@/axios'

const mockOcsGet = vi.mocked(ocs.get)
const mockOcsPost = vi.mocked(ocs.post)

const actor = {
  userId: 'bob',
  displayName: 'Bob',
  isDeleted: false,
  roles: [],
  signature: null,
  signatureRaw: null,
}

const makeItem = (overrides: Partial<ForYouItem>): ForYouItem => ({
  key: 'mention-1',
  type: 'mention',
  createdAt: 1797846500,
  isRead: false,
  thread: { id: 5, title: 'Release plans', slug: 'release-plans' },
  postId: 42,
  actor,
  excerpt: 'Hey @alice, take a look',
  unreadCount: null,
  ...overrides,
})

const EMPTY_SUMMARY: ForYouSummary = {
  mentions: 0,
  replies: 0,
  threads: 0,
  total: 0,
  newestAt: null,
}

describe('ForYouView', () => {
  let items: ForYouItem[]
  let summary: ForYouSummary

  beforeEach(() => {
    vi.clearAllMocks()
    items = []
    summary = { ...EMPTY_SUMMARY }
    mockOcsGet.mockImplementation(async (url: string) => {
      if (url === '/for-you/summary') {
        return { data: summary }
      }
      return {
        data: {
          items,
          pagination: { page: 1, perPage: 20, total: items.length, totalPages: 1 },
        },
      }
    })
  })

  const createWrapper = () =>
    mount(ForYouView, {
      global: {
        mocks: { $router: { push: vi.fn() } },
        stubs: { RouterLink: RouterLinkStub },
      },
    })

  const timelineCalls = () => mockOcsGet.mock.calls.filter(([url]) => url === '/for-you')

  it('loads every kind of item on open', async () => {
    createWrapper()
    await flushPromises()

    expect(timelineCalls()).toHaveLength(1)
    expect(timelineCalls()[0]![1]).toEqual({
      params: { filter: 'all', unreadOnly: false, page: 1, perPage: 20 },
    })
  })

  it('describes mentions, replies and followed threads', async () => {
    items = [
      makeItem({}),
      makeItem({ key: 'reply-2', type: 'reply', postId: 43 }),
      makeItem({
        key: 'thread-5',
        type: 'thread',
        excerpt: null,
        unreadCount: 3,
        thread: { id: 6, title: 'Roadmap', slug: 'roadmap' },
      }),
    ]
    const wrapper = createWrapper()
    await flushPromises()

    const text = wrapper.text()
    expect(text).toContain('Bob mentioned you in Release plans')
    expect(text).toContain('Bob replied to your post in Release plans')
    expect(text).toContain('3 new posts in Roadmap')
    expect(text).toContain('Hey @alice, take a look')
  })

  it('links mentions and replies to their post and threads to the thread', async () => {
    items = [
      makeItem({}),
      makeItem({ key: 'thread-5', type: 'thread', unreadCount: 2, postId: 99 }),
    ]
    const wrapper = createWrapper()
    await flushPromises()

    const links = wrapper.findAllComponents(RouterLinkStub).map((link) => link.props('to'))
    expect(links).toEqual([
      { path: '/t/release-plans', query: { post: '42' } },
      { path: '/t/release-plans' },
    ])
  })

  it('marks unread items', async () => {
    items = [makeItem({}), makeItem({ key: 'reply-2', type: 'reply', isRead: true })]
    const wrapper = createWrapper()
    await flushPromises()

    expect(wrapper.find('[data-test="item-mention-1"]').classes()).toContain('for-you-item--unread')
    expect(wrapper.find('[data-test="item-reply-2"]').classes()).not.toContain(
      'for-you-item--unread',
    )
  })

  it('reloads with the chosen filter', async () => {
    const wrapper = createWrapper()
    await flushPromises()

    await wrapper.find('[data-test="filter-mentions"]').trigger('click')
    await flushPromises()

    expect(timelineCalls().at(-1)![1]).toEqual({
      params: { filter: 'mentions', unreadOnly: false, page: 1, perPage: 20 },
    })
  })

  it('shows the empty state when there is nothing', async () => {
    const wrapper = createWrapper()
    await flushPromises()

    expect(wrapper.find('.nc-empty-content').exists()).toBe(true)
    expect(wrapper.text()).toContain('When someone mentions you')
  })

  it('offers to mark everything read only when mentions or replies are unread', async () => {
    summary = { mentions: 0, replies: 0, threads: 2, total: 2, newestAt: 1 }
    const wrapper = createWrapper()
    await flushPromises()
    expect(wrapper.find('[data-test="mark-all-read"]').exists()).toBe(false)

    summary = { mentions: 1, replies: 0, threads: 0, total: 1, newestAt: 1 }
    const unreadWrapper = createWrapper()
    await flushPromises()
    await unreadWrapper.find('[data-test="mark-all-read"]').trigger('click')
    await flushPromises()

    expect(mockOcsPost).toHaveBeenCalledWith('/for-you/read')
  })
})
