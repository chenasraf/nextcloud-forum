/**
 * Forum TypeScript Models
 * These interfaces match the backend JSON responses
 */

export interface Category {
  id: number
  headerId: number | null
  parentId: number | null
  name: string
  description: string | null
  slug: string
  sortOrder: number
  color: string | null
  textColor: 'light' | 'dark' | null
  hideChildrenOnCard: boolean
  attachmentUploadFolderId: number | null
  attachmentUploadResolvedPath?: string | null
  maxReplyDepth: number | null
  /** Whether thread owners moderate their threads here; null follows the forum setting */
  threadOwnerModeration: boolean | null
  threadCount: number
  postCount: number
  createdAt: number
  updatedAt: number
  children?: Category[]
}

export interface CategoryHeader {
  id: number
  name: string
  description: string | null
  sortOrder: number
  createdAt: number
  categories?: Category[]
}

export interface User {
  userId: string
  displayName: string
  isDeleted: boolean
  isGuest?: boolean
  roles: Role[]
  signature: string | null
  signatureRaw: string | null
}

export interface GuestIdentity {
  displayName: string
  guestToken: string
  isGuest: true
}

export interface ThreadViewerPermissions {
  /** Lock the thread, delete its replies and ban people from it */
  canModerate: boolean
  /** Pick co-moderators and hand the thread to someone else */
  canManage: boolean
  isOwner: boolean
  isCoModerator: boolean
  isBanned: boolean
  ownerModerationEnabled: boolean
}

export interface ThreadModerationEntry {
  user: User | null
  userId: string
  createdAt: number
}

export interface ThreadModerationState {
  owner: User
  moderators: Array<ThreadModerationEntry & { addedBy: string }>
  bans: Array<ThreadModerationEntry & { bannedBy: string }>
  thread: Thread
  viewerPermissions: ThreadViewerPermissions
}

export interface Thread {
  id: number
  categoryId: number
  authorId: string
  /** The account that owns the thread: the author unless it was handed over */
  ownerId: string
  title: string
  slug: string
  viewCount: number
  postCount: number
  lastPostId: number | null
  lastReplyAuthorId: string | null
  lastReplyAt: number | null
  isLocked: boolean
  isPinned: boolean
  isHidden: boolean
  createdAt: number
  updatedAt: number
  // Enriched fields
  author?: User
  categorySlug?: string | null
  categoryName?: string | null
  isSubscribed?: boolean
  isBookmarked?: boolean
  /** What the current user may do in the thread, present on single-thread responses */
  viewerPermissions?: ThreadViewerPermissions
  /** Read state, present for signed-in users in thread lists */
  isUnread?: boolean
  /** Unread posts in the thread; null when the user has never seen it */
  unreadReplyCount?: number | null
  lastReply?: {
    postId: number
    author: User | null
    createdAt: number
  } | null
}

export interface Post {
  id: number
  threadId: number
  authorId: string
  content: string
  contentRaw: string
  isEdited: boolean
  isFirstPost: boolean
  editedAt: number | null
  createdAt: number
  updatedAt: number
  // Set on deleted posts kept in a thread as placeholders for their replies
  deletedAt?: number | null
  // Post this one replies to; null for top-level replies
  parentPostId?: number | null
  // Top-level reply this one descends from; null for top-level replies
  rootReplyId?: number | null
  // Enriched fields
  author?: User | null
  // Thread context (added by SearchController for search results)
  threadTitle?: string
  threadSlug?: string
  canViewHistory?: boolean
  // Client-side enrichment
  reactions?: Array<{
    emoji: string
    count: number
    userIds: string[]
    hasReacted: boolean
  }>
}

export interface ForumUser {
  userId: string
  email?: string | null
  postCount: number
  threadCount: number
  lastPostAt: number | null
  deletedAt: number | null
  createdAt: number
  updatedAt: number
}

export interface BBCode {
  id: number
  tag: string
  replacement: string
  example: string
  description: string | null
  enabled: boolean
  parseInner: boolean
  isBuiltin: boolean
  specialHandler: string | null
  createdAt: number
}

export interface ReadMarker {
  id: number
  userId: string
  entityId: number
  markerType: string
  lastReadPostId: number | null
  readAt: number
}

export interface Role {
  id: number
  name: string
  description: string | null
  colorLight: string | null
  colorDark: string | null
  canAccessAdminTools: boolean
  canManageUsers: boolean
  canEditRoles: boolean
  canEditCategories: boolean
  canEditBbcodes: boolean
  canAccessModeration: boolean
  isSystemRole: boolean
  roleType: 'admin' | 'moderator' | 'default' | 'guest' | 'custom'
  createdAt: number
}

export interface UserRole {
  id: number
  userId: string
  roleId: number
  createdAt: number
}

export interface Reaction {
  id: number
  postId: number
  userId: string
  reactionType: string
  createdAt: number
}

export interface CatHeader {
  id: number
  name: string
  description: string | null
  sortOrder: number
  createdAt: number
}

export interface SearchResult {
  threads: Thread[]
  posts: Post[]
  threadCount: number
  postCount: number
  query: string
}

export interface SearchParams {
  q: string
  searchThreads: boolean
  searchPosts: boolean
  categoryId?: number
  limit: number
  offset: number
}

export interface Draft {
  id: number
  userId: string
  entityType: 'thread' | 'post'
  parentId: number
  title: string | null
  content: string
  createdAt: number
  updatedAt: number
}

export interface PostHistoryEntry {
  id: number
  postId: number
  content: string
  editedBy: string
  editedAt: number
  // Enriched fields
  editor?: User
}

export interface PostHistoryResponse {
  current: Post
  history: PostHistoryEntry[]
}

export interface CategoryPerm {
  id: number
  categoryId: number
  targetType: 'role' | 'team'
  targetId: string
  canView: boolean
  canPost: boolean
  canReply: boolean
  canModerate: boolean
}

export interface Team {
  id: string
  displayName: string
  owner: string
  ownerDisplayName: string
  memberCount: number
}

export interface Template {
  id: number
  userId: string
  name: string
  content: string
  visibility: 'threads' | 'replies' | 'both' | 'neither'
  sortOrder: number
  createdAt: number
  updatedAt: number
}

export type ForYouItemType = 'mention' | 'reply' | 'thread'

export type ForYouFilter = 'all' | 'mentions' | 'replies' | 'threads'

/** An entry on the "For you" page */
export interface ForYouItem {
  key: string
  type: ForYouItemType
  createdAt: number
  isRead: boolean
  thread: { id: number; title: string; slug: string }
  /** The post mentioning or replying to you, or the newest post of a subscribed thread */
  postId: number | null
  actor: User | null
  /** Plain-text start of the post; null for subscribed threads */
  excerpt: string | null
  /** Unread posts of a subscribed thread; null for mentions and replies */
  unreadCount: number | null
}

export interface ForYouSummary {
  mentions: number
  replies: number
  threads: number
  total: number
  newestAt: number | null
}
