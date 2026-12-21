import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import {
  createIconMock,
  createComponentMock,
  createNcActionsMock,
  createNcActionButtonMock,
  createCurrentUserMock,
} from '@/test-utils'
import { createMockPost, createMockRole, createMockUser } from '@/test-mocks'
import { useUserRole } from '@/composables/useUserRole'
import PostCard from './PostCard.vue'

// Mock icons
vi.mock('@icons/Reply.vue', () => createIconMock('ReplyIcon'))
vi.mock('@icons/Pencil.vue', () => createIconMock('PencilIcon'))
vi.mock('@icons/Delete.vue', () => createIconMock('DeleteIcon'))
vi.mock('@icons/History.vue', () => createIconMock('HistoryIcon'))
vi.mock('@icons/LinkVariant.vue', () => createIconMock('LinkVariantIcon'))
vi.mock('@icons/AccountConvert.vue', () => createIconMock('AccountConvertIcon'))
vi.mock('@icons/AccountCancel.vue', () => createIconMock('AccountCancelIcon'))

// Mock components
vi.mock('@/components/UserInfo', () =>
  createComponentMock('UserInfo', {
    template: '<div class="user-info-mock" :data-user-id="userId"><slot name="meta" /></div>',
    props: ['userId', 'displayName', 'isDeleted', 'avatarSize', 'roles'],
  }),
)

vi.mock('@/components/PostReactions', () =>
  createComponentMock('PostReactions', {
    template: '<div class="post-reactions-mock" :data-post-id="postId" />',
    props: ['postId', 'reactions'],
  }),
)

vi.mock('@/components/PostEditForm', () =>
  createComponentMock('PostEditForm', {
    template: '<div class="post-edit-form-mock" />',
    props: ['initialContent'],
  }),
)

vi.mock('@/components/PostHistoryDialog', () =>
  createComponentMock('PostHistoryDialog', {
    template: '<div class="post-history-dialog-mock" v-if="open" />',
    props: ['open', 'postId'],
  }),
)

vi.mock('@/components/GuestReassignDialog', () =>
  createComponentMock('GuestReassignDialog', {
    template: '<div class="guest-reassign-dialog-mock" v-if="open" />',
    props: ['open', 'guestAuthorId', 'guestDisplayName'],
    emits: ['update:open', 'reassigned'],
  }),
)

// Uses global mock for @nextcloud/dialogs from test-setup.ts

vi.mock('@nextcloud/vue/components/NcActions', () => createNcActionsMock())
vi.mock('@nextcloud/vue/components/NcActionButton', () => createNcActionButtonMock())

// Mock getCurrentUser
const { mockGetCurrentUser: mockCurrentUser } = createCurrentUserMock()
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => mockCurrentUser() }))

describe('PostCard', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockCurrentUser.mockReturnValue({ uid: 'testuser', displayName: 'Test User' })
    const { clear } = useUserRole()
    clear()
  })

  describe('rendering', () => {
    it('should render as an article element for screen reader landmark navigation', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.element.tagName).toBe('ARTICLE')
    })

    it('should render post content', () => {
      const post = createMockPost({ content: '<p>Hello world</p>' })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.find('.content-text').html()).toContain('Hello world')
    })

    it('should render user info with author data', () => {
      const author = createMockUser({ userId: 'john', displayName: 'John Doe' })
      const post = createMockPost({ author })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.find('.user-info-mock').attributes('data-user-id')).toBe('john')
    })

    it('should render reactions component', () => {
      const post = createMockPost({ id: 42 })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.find('.post-reactions-mock').attributes('data-post-id')).toBe('42')
    })

    it('should render edited badge when post is edited', () => {
      const post = createMockPost({ isEdited: true, editedAt: Date.now() / 1000 })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.find('.edited-badge').exists()).toBe(true)
      expect(wrapper.find('.edited-label').text()).toBe('Edited')
    })

    it('should not render edited badge when post is not edited', () => {
      const post = createMockPost({ isEdited: false })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.find('.edited-badge').exists()).toBe(false)
    })
  })

  describe('CSS classes', () => {
    it('should apply first-post class when isFirstPost is true', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, isFirstPost: true },
      })
      expect(wrapper.find('.post-card').classes()).toContain('first-post')
    })

    it('should apply unread class when isUnread is true', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, isUnread: true },
      })
      expect(wrapper.find('.post-card').classes()).toContain('unread')
    })

    it('should show unread indicator when isUnread is true', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, isUnread: true },
      })
      expect(wrapper.find('.unread-indicator').exists()).toBe(true)
    })
  })

  describe('signature', () => {
    it('should render signature when author has one', () => {
      const author = createMockUser({ signature: '<p>My signature</p>' })
      const post = createMockPost({ author })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.find('.post-signature').exists()).toBe(true)
      expect(wrapper.find('.signature-content').html()).toContain('My signature')
    })

    it('should not render signature when author has none', () => {
      const author = createMockUser({ signature: null })
      const post = createMockPost({ author })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      expect(wrapper.find('.post-signature').exists()).toBe(false)
    })
  })

  describe('action buttons', () => {
    it('should show reply button when canReply is true', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, canReply: true },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Quote reply'))).toBe(true)
    })

    it('should hide reply button when canReply is false', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, canReply: false },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Quote reply'))).toBe(false)
    })

    it('should hide reply button by default', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Quote reply'))).toBe(false)
    })

    it('should show edit button when user is author', () => {
      mockCurrentUser.mockReturnValue({ uid: 'author123' })
      const post = createMockPost({ authorId: 'author123' })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Edit'))).toBe(true)
    })

    it('should show edit button when user can moderate category', () => {
      mockCurrentUser.mockReturnValue({ uid: 'catmod' })
      const post = createMockPost({ authorId: 'someone_else' })
      const wrapper = mount(PostCard, {
        props: { post, canModerateCategory: true },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Edit'))).toBe(true)
    })

    it('should not show edit button when user has no permissions', () => {
      mockCurrentUser.mockReturnValue({ uid: 'random_user' })
      const post = createMockPost({ authorId: 'someone_else' })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Edit'))).toBe(false)
    })

    it('should show view history button when canViewHistory is true', () => {
      const post = createMockPost({ isEdited: true, canViewHistory: true })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('View edit history'))).toBe(true)
    })

    it('should not show view history button when canViewHistory is false', () => {
      const post = createMockPost({ isEdited: true, canViewHistory: false })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('View edit history'))).toBe(false)
    })

    it('should not show view history button when post is not edited', () => {
      const post = createMockPost({ isEdited: false, canViewHistory: false })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('View edit history'))).toBe(false)
    })
  })

  describe('thread moderation', () => {
    const actionLabels = (wrapper: ReturnType<typeof mount>) =>
      wrapper.findAll('.nc-action-button').map((b) => b.text())

    it('lets thread moderators delete replies but not edit them', () => {
      mockCurrentUser.mockReturnValue({ uid: 'owner' })
      const post = createMockPost({ authorId: 'someone_else' })
      const wrapper = mount(PostCard, {
        props: { post, canModerateThread: true, threadOwnerId: 'owner' },
      })
      const labels = actionLabels(wrapper)
      expect(labels.some((l) => l.includes('Delete'))).toBe(true)
      expect(labels.some((l) => l.includes('Edit'))).toBe(false)
    })

    it('does not let thread moderators delete the opening post', () => {
      mockCurrentUser.mockReturnValue({ uid: 'helper' })
      const post = createMockPost({ authorId: 'owner', isFirstPost: true })
      const wrapper = mount(PostCard, {
        props: { post, isFirstPost: true, canModerateThread: true, threadOwnerId: 'owner' },
      })
      expect(actionLabels(wrapper).some((l) => l.includes('Delete'))).toBe(false)
    })

    it('offers banning the author of a reply to thread moderators', async () => {
      mockCurrentUser.mockReturnValue({ uid: 'owner' })
      const post = createMockPost({ authorId: 'troll' })
      const wrapper = mount(PostCard, {
        props: { post, canModerateThread: true, threadOwnerId: 'owner' },
      })
      const banButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Ban from thread'))
      expect(banButton).toBeDefined()
      await banButton!.trigger('click')
      expect(wrapper.emitted('ban')).toEqual([[post]])
    })

    it('does not offer banning the thread owner or oneself', () => {
      mockCurrentUser.mockReturnValue({ uid: 'helper' })
      const ownerPost = createMockPost({ authorId: 'owner' })
      const ownPost = createMockPost({ authorId: 'helper' })
      for (const post of [ownerPost, ownPost]) {
        const wrapper = mount(PostCard, {
          props: { post, canModerateThread: true, threadOwnerId: 'owner' },
        })
        expect(actionLabels(wrapper).some((l) => l.includes('Ban from thread'))).toBe(false)
      }
    })

    it('does not offer banning without thread moderation', () => {
      mockCurrentUser.mockReturnValue({ uid: 'someone' })
      const post = createMockPost({ authorId: 'troll' })
      const wrapper = mount(PostCard, { props: { post, threadOwnerId: 'owner' } })
      expect(actionLabels(wrapper).some((l) => l.includes('Ban from thread'))).toBe(false)
    })
  })

  describe('events', () => {
    it('should emit reply event when reply button is clicked', async () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, canReply: true },
      })
      const replyButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Quote reply'))
      await replyButton?.trigger('click')

      expect(wrapper.emitted('reply')).toBeTruthy()
      expect(wrapper.emitted('reply')![0]).toEqual([post])
    })

    it('should emit reply-to-post event when reply is clicked', async () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, canReply: true, canReplyToPost: true },
      })
      const replyButton = wrapper.findComponent({ name: 'NcButton' })
      expect(replyButton.classes()).toContain('reply-to-post-button')
      expect(replyButton.text().trim()).toBe('Reply')
      // The NcButton mock declares no emits, so a DOM click would fire twice
      replyButton.vm.$emit('click')

      expect(wrapper.emitted('reply-to-post')).toEqual([[post]])
    })

    it('should not offer reply to post without canReplyToPost', () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, canReply: true },
      })
      expect(wrapper.find('.reply-to-post-button').exists()).toBe(false)
    })

    it('should not offer reply to post while editing', async () => {
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post, canReply: true, canReplyToPost: true },
      })
      ;(wrapper.vm as InstanceType<typeof PostCard>).startEdit()
      await wrapper.vm.$nextTick()

      expect(wrapper.find('.reply-to-post-button').exists()).toBe(false)
    })

    it('should emit delete event when delete is confirmed', async () => {
      const confirmMock = vi.fn(() => true)
      vi.stubGlobal('confirm', confirmMock)

      mockCurrentUser.mockReturnValue({ uid: 'author' })
      const post = createMockPost({ authorId: 'author' })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const deleteButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Delete'))
      await deleteButton?.trigger('click')

      expect(confirmMock).toHaveBeenCalled()
      expect(wrapper.emitted('delete')).toBeTruthy()
      expect(wrapper.emitted('delete')![0]).toEqual([post])

      vi.unstubAllGlobals()
    })

    it('should not emit delete event when delete is cancelled', async () => {
      const confirmMock = vi.fn(() => false)
      vi.stubGlobal('confirm', confirmMock)

      mockCurrentUser.mockReturnValue({ uid: 'author' })
      const post = createMockPost({ authorId: 'author' })
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const deleteButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Delete'))
      await deleteButton?.trigger('click')

      expect(confirmMock).toHaveBeenCalled()
      expect(wrapper.emitted('delete')).toBeFalsy()

      vi.unstubAllGlobals()
    })
  })

  describe('edit mode', () => {
    it('should show edit form when edit button is clicked', async () => {
      mockCurrentUser.mockReturnValue({ uid: 'author' })
      const post = createMockPost({ authorId: 'author', contentRaw: 'Raw content' })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      expect(wrapper.find('.post-edit-form-mock').exists()).toBe(false)

      const editButton = wrapper.findAll('.nc-action-button').find((b) => b.text().includes('Edit'))
      await editButton?.trigger('click')

      expect(wrapper.find('.post-edit-form-mock').exists()).toBe(true)
      expect(wrapper.find('.content-text').exists()).toBe(false)
    })

    it('should hide reactions when in edit mode', async () => {
      mockCurrentUser.mockReturnValue({ uid: 'author' })
      const post = createMockPost({ authorId: 'author' })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      expect(wrapper.find('.post-reactions-mock').exists()).toBe(true)

      const editButton = wrapper.findAll('.nc-action-button').find((b) => b.text().includes('Edit'))
      await editButton?.trigger('click')

      expect(wrapper.find('.post-reactions-mock').exists()).toBe(false)
    })

    it('should exit edit mode when cancel is triggered', async () => {
      mockCurrentUser.mockReturnValue({ uid: 'author' })
      const post = createMockPost({ authorId: 'author' })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      const editButton = wrapper.findAll('.nc-action-button').find((b) => b.text().includes('Edit'))
      await editButton?.trigger('click')

      const vm = wrapper.vm as InstanceType<typeof PostCard>
      vm.cancelEdit()
      await wrapper.vm.$nextTick()

      expect(wrapper.find('.post-edit-form-mock').exists()).toBe(false)
      expect(wrapper.find('.content-text').exists()).toBe(true)
    })
  })

  describe('direct link', () => {
    it('should always show Direct link button', () => {
      mockCurrentUser.mockReturnValue(null)
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Direct link'))).toBe(true)
    })

    it('should copy permalink to clipboard and show notification when clicked', async () => {
      const writeText = vi.fn().mockResolvedValue(undefined)
      Object.defineProperty(navigator, 'clipboard', {
        value: { writeText },
        writable: true,
        configurable: true,
      })

      const post = createMockPost({ id: 42 })
      const wrapper = mount(PostCard, {
        props: { post, currentPage: 3 },
        global: {
          mocks: {
            $route: { path: '/t/test-thread', query: {} },
          },
        },
      })

      const directLinkButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Direct link'))
      await directLinkButton?.trigger('click')

      // Should copy the absolute URL to clipboard (origin + path)
      expect(writeText).toHaveBeenCalledWith(
        expect.stringContaining('/apps/forum/t/test-thread?page=3&post=42'),
      )

      // Should show success notification
      const { showSuccess } = await import('@nextcloud/dialogs')
      expect(showSuccess).toHaveBeenCalledWith('Direct link copied to clipboard')
    })

    it('should use currentPage prop for the page number in the URL', async () => {
      const writeText = vi.fn().mockResolvedValue(undefined)
      Object.defineProperty(navigator, 'clipboard', {
        value: { writeText },
        writable: true,
        configurable: true,
      })

      const post = createMockPost({ id: 10 })
      const wrapper = mount(PostCard, {
        props: { post, currentPage: 5 },
        global: {
          mocks: {
            $route: { path: '/t/my-thread', query: {} },
          },
        },
      })

      const directLinkButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Direct link'))
      await directLinkButton?.trigger('click')

      expect(writeText).toHaveBeenCalledWith(
        expect.stringContaining('/apps/forum/t/my-thread?page=5&post=10'),
      )
    })

    it('should default to page 1 when currentPage prop is not provided', async () => {
      const writeText = vi.fn().mockResolvedValue(undefined)
      Object.defineProperty(navigator, 'clipboard', {
        value: { writeText },
        writable: true,
        configurable: true,
      })

      const post = createMockPost({ id: 10 })
      const wrapper = mount(PostCard, {
        props: { post },
        global: {
          mocks: {
            $route: { path: '/t/my-thread', query: {} },
          },
        },
      })

      const directLinkButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Direct link'))
      await directLinkButton?.trigger('click')

      expect(writeText).toHaveBeenCalledWith(
        expect.stringContaining('/apps/forum/t/my-thread?page=1&post=10'),
      )
    })

    it('should still show notification when clipboard API fails', async () => {
      Object.defineProperty(navigator, 'clipboard', {
        value: { writeText: vi.fn().mockRejectedValue(new Error('denied')) },
        writable: true,
        configurable: true,
      })

      // Provide execCommand fallback for jsdom
      document.execCommand = vi.fn()

      const post = createMockPost({ id: 7 })
      const wrapper = mount(PostCard, {
        props: { post, currentPage: 2 },
        global: {
          mocks: {
            $route: { path: '/t/fallback-thread', query: {} },
          },
        },
      })

      const directLinkButton = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Direct link'))
      await directLinkButton?.trigger('click')

      // Should still show success notification even with fallback
      const { showSuccess } = await import('@nextcloud/dialogs')
      expect(showSuccess).toHaveBeenCalledWith('Direct link copied to clipboard')
    })
  })

  describe('unauthenticated user', () => {
    it('should not show edit or delete buttons when not logged in', () => {
      mockCurrentUser.mockReturnValue(null)
      const post = createMockPost()
      const wrapper = mount(PostCard, {
        props: { post },
      })
      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Edit'))).toBe(false)
      expect(buttons.some((b) => b.text().includes('Delete'))).toBe(false)
    })
  })

  describe('guest reassignment', () => {
    it('should show assign to account button for guest posts when user has canManageUsers', () => {
      const { setRoles } = useUserRole()
      setRoles('testuser', [createMockRole({ canManageUsers: true })])

      const guestAuthor = createMockUser({
        userId: 'guest:abc123',
        displayName: 'BrightMountain42',
        isGuest: true,
      })
      const post = createMockPost({ authorId: 'guest:abc123', author: guestAuthor })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Assign to account'))).toBe(true)
    })

    it('should not show assign to account button for non-guest posts', () => {
      const { setRoles } = useUserRole()
      setRoles('testuser', [createMockRole({ canManageUsers: true })])

      const author = createMockUser({ userId: 'alice', isGuest: false })
      const post = createMockPost({ authorId: 'alice', author })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Assign to account'))).toBe(false)
    })

    it('should not show assign to account button when user lacks canManageUsers', () => {
      const { setRoles } = useUserRole()
      setRoles('testuser', [createMockRole({ canManageUsers: false })])

      const guestAuthor = createMockUser({ userId: 'guest:abc123', isGuest: true })
      const post = createMockPost({ authorId: 'guest:abc123', author: guestAuthor })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      const buttons = wrapper.findAll('.nc-action-button')
      expect(buttons.some((b) => b.text().includes('Assign to account'))).toBe(false)
    })

    it('should open reassign dialog when button is clicked', async () => {
      const { setRoles } = useUserRole()
      setRoles('testuser', [createMockRole({ canManageUsers: true })])

      const guestAuthor = createMockUser({ userId: 'guest:abc123', isGuest: true })
      const post = createMockPost({ authorId: 'guest:abc123', author: guestAuthor })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      expect(wrapper.find('.guest-reassign-dialog-mock').exists()).toBe(false)

      const button = wrapper
        .findAll('.nc-action-button')
        .find((b) => b.text().includes('Assign to account'))
      await button?.trigger('click')

      expect(wrapper.find('.guest-reassign-dialog-mock').exists()).toBe(true)
    })

    it('should emit reassigned event from dialog', async () => {
      const { setRoles } = useUserRole()
      setRoles('testuser', [createMockRole({ canManageUsers: true })])

      const guestAuthor = createMockUser({ userId: 'guest:abc123', isGuest: true })
      const post = createMockPost({ authorId: 'guest:abc123', author: guestAuthor })
      const wrapper = mount(PostCard, {
        props: { post },
      })

      const vm = wrapper.vm as InstanceType<typeof PostCard>
      vm.handleReassigned({
        guestAuthorId: 'guest:abc123',
        targetUserId: 'alice',
        targetDisplayName: 'Alice',
      })

      expect(wrapper.emitted('reassigned')).toBeTruthy()
      expect(wrapper.emitted('reassigned')![0]).toEqual([
        {
          guestAuthorId: 'guest:abc123',
          targetUserId: 'alice',
          targetDisplayName: 'Alice',
        },
      ])
    })
  })
})
