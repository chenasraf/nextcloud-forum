import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createComponentMock } from '@/test-utils'
import { createMockThread, createMockUser } from '@/test-mocks'
import type { ThreadModerationState, ThreadViewerPermissions } from '@/types'

// Uses global mocks for @/axios and @nextcloud/dialogs from test-setup.ts

vi.mock('@/components/UserInfo', () =>
  createComponentMock('UserInfo', {
    template: '<div class="user-info-mock" :data-user-id="userId">{{ displayName }}</div>',
    props: ['userId', 'displayName', 'isDeleted', 'isGuest', 'avatarSize'],
  }),
)

vi.mock('@/components/AccountSearchSelect', () =>
  createComponentMock('AccountSearchSelect', {
    template: '<div class="account-search-mock" :data-label="inputLabel" />',
    props: ['modelValue', 'inputLabel', 'excludeIds'],
  }),
)

const mockCurrentUser = vi.fn()
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => mockCurrentUser() }))

import { ocs } from '@/axios'
import { showError } from '@nextcloud/dialogs'
import ThreadModerationDialog from './ThreadModerationDialog.vue'

const mockGet = vi.mocked(ocs.get)
const mockPost = vi.mocked(ocs.post)
const mockPut = vi.mocked(ocs.put)
const mockDelete = vi.mocked(ocs.delete)

function makeState(
  permissions: Partial<ThreadViewerPermissions> = {},
  overrides: Partial<ThreadModerationState> = {},
): ThreadModerationState {
  return {
    owner: createMockUser({ userId: 'owner', displayName: 'Owner' }),
    moderators: [
      {
        user: createMockUser({ userId: 'helper', displayName: 'Helper' }),
        userId: 'helper',
        addedBy: 'owner',
        createdAt: 1,
      },
    ],
    bans: [
      {
        user: createMockUser({ userId: 'troll', displayName: 'Troll' }),
        userId: 'troll',
        bannedBy: 'owner',
        createdAt: 1,
      },
    ],
    thread: createMockThread({ id: 7, ownerId: 'owner' }),
    viewerPermissions: {
      canModerate: true,
      canManage: true,
      isOwner: true,
      isCoModerator: false,
      isBanned: false,
      ownerModerationEnabled: true,
      ...permissions,
    },
    ...overrides,
  }
}

async function mountDialog(state: ThreadModerationState) {
  mockGet.mockResolvedValue({ data: state } as never)
  const wrapper = mount(ThreadModerationDialog, { props: { open: true, threadId: 7 } })
  await flushPromises()
  return wrapper
}

describe('ThreadModerationDialog', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockCurrentUser.mockReturnValue({ uid: 'owner' })
  })

  it('loads the thread moderation state when opened', async () => {
    const wrapper = await mountDialog(makeState())

    expect(mockGet).toHaveBeenCalledWith('/threads/7/moderation')
    expect(wrapper.find('.owner-section').text()).toContain('Owner')
    expect(wrapper.find('.moderators-section').text()).toContain('Helper')
    expect(wrapper.find('.bans-section').text()).toContain('Troll')
  })

  it('offers handing over and picking co-moderators to those who manage the thread', async () => {
    const wrapper = await mountDialog(makeState())
    const labels = wrapper.findAll('.account-search-mock').map((el) => el.attributes('data-label'))

    expect(labels).toEqual(['Hand the thread to', 'Add a co-moderator', 'Ban an account'])
  })

  it('only offers banning to co-moderators', async () => {
    mockCurrentUser.mockReturnValue({ uid: 'helper' })
    const wrapper = await mountDialog(
      makeState({ canManage: false, isOwner: false, isCoModerator: true }),
    )
    const labels = wrapper.findAll('.account-search-mock').map((el) => el.attributes('data-label'))

    expect(labels).toEqual(['Ban an account'])
    // A co-moderator can still step down
    expect(wrapper.find('.moderators-section').text()).toContain('Step down')
  })

  it('hides co-moderators when thread owner moderation is off', async () => {
    const wrapper = await mountDialog(makeState({ ownerModerationEnabled: false }))

    expect(wrapper.find('.moderators-section').exists()).toBe(false)
    expect(wrapper.text()).toContain('Thread owner moderation is turned off for this category')
  })

  it('lifts a ban and emits the new state', async () => {
    const wrapper = await mountDialog(makeState())
    const updated = makeState({}, { bans: [] })
    mockDelete.mockResolvedValue({ data: updated } as never)

    const unban = wrapper
      .find('.bans-section')
      .findAllComponents({ name: 'NcButton' })
      .find((b: VueWrapper) => b.text() === 'Unban')
    // The NcButton mock declares no emits, so a DOM click would fire twice
    unban!.vm.$emit('click')
    await flushPromises()

    expect(mockDelete).toHaveBeenCalledWith('/threads/7/bans/troll')
    expect(wrapper.emitted('updated')).toEqual([[updated]])
    expect(wrapper.find('.bans-section').text()).toContain('Nobody is banned from this thread')
  })

  it('sends the picked account when banning, adding and transferring', async () => {
    const wrapper = await mountDialog(makeState())
    const vm = wrapper.vm as InstanceType<typeof ThreadModerationDialog>
    mockPost.mockResolvedValue({ data: makeState() } as never)
    mockPut.mockResolvedValue({ data: makeState() } as never)

    vm.newBan = { id: 'spammer', label: 'Spammer' }
    await vm.handleBan()
    vm.newModerator = { id: 'friend', label: 'Friend' }
    await vm.handleAddModerator()
    vm.newOwner = { id: 'heir', label: 'Heir' }
    await vm.handleTransfer()

    expect(mockPost).toHaveBeenCalledWith('/threads/7/bans', { userId: 'spammer' })
    expect(mockPost).toHaveBeenCalledWith('/threads/7/moderators', { userId: 'friend' })
    expect(mockPut).toHaveBeenCalledWith('/threads/7/owner', { userId: 'heir' })
    expect(vm.newBan).toBeNull()
    expect(vm.newModerator).toBeNull()
    expect(vm.newOwner).toBeNull()
  })

  it('shows the server error when an action is refused', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {})
    const wrapper = await mountDialog(makeState())
    const vm = wrapper.vm as InstanceType<typeof ThreadModerationDialog>
    mockPost.mockRejectedValue({
      response: { data: { error: 'The thread owner cannot be banned' } },
    })

    vm.newBan = { id: 'owner', label: 'Owner' }
    await vm.handleBan()

    expect(showError).toHaveBeenCalledWith('The thread owner cannot be banned')
    expect(vm.newBan).toEqual({ id: 'owner', label: 'Owner' })
  })
})
