<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Service;

use OCA\Forum\Db\Bookmark;
use OCA\Forum\Db\BookmarkMapper;
use OCA\Forum\Db\Draft;
use OCA\Forum\Db\DraftMapper;
use OCA\Forum\Db\Post;
use OCA\Forum\Db\PostHistoryMapper;
use OCA\Forum\Db\PostMapper;
use OCA\Forum\Db\ReactionMapper;
use OCA\Forum\Db\ReadMarkerMapper;
use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadBanMapper;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Db\ThreadModeratorMapper;
use OCA\Forum\Db\ThreadSubscriptionMapper;
use OCA\Forum\Db\UserEventMapper;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Service for moderation actions (restore and permanently delete content)
 */
class ModerationService {
	public const REPLIES_KEEP = 'keep';
	public const REPLIES_DELETE = 'delete';

	public function __construct(
		private ThreadMapper $threadMapper,
		private PostMapper $postMapper,
		private StatsService $statsService,
		private ReactionMapper $reactionMapper,
		private PostHistoryMapper $postHistoryMapper,
		private BookmarkMapper $bookmarkMapper,
		private ReadMarkerMapper $readMarkerMapper,
		private ThreadSubscriptionMapper $threadSubscriptionMapper,
		private DraftMapper $draftMapper,
		private ThreadModeratorMapper $threadModeratorMapper,
		private ThreadBanMapper $threadBanMapper,
		private UserEventMapper $userEventMapper,
		private NotificationService $notificationService,
		private IDBConnection $db,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Restore a soft-deleted thread
	 *
	 * @param int $threadId Thread ID to restore
	 * @return Thread The restored thread
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If thread not found
	 * @throws \InvalidArgumentException If thread is not deleted
	 */
	public function restoreThread(int $threadId): Thread {
		$thread = $this->threadMapper->findIncludingDeleted($threadId);

		if ($thread->getDeletedAt() === null) {
			throw new \InvalidArgumentException('Thread is not deleted');
		}

		$thread->setDeletedAt(null);
		$thread->setUpdatedAt(time());
		$this->threadMapper->update($thread);

		// Rebuild stats from scratch — safer than manual increment
		$this->statsService->rebuildCategoryStats($thread->getCategoryId());
		$this->statsService->rebuildThreadStats($threadId);
		$this->statsService->rebuildUserStats($thread->getAuthorId());

		$this->logger->info("Restored deleted thread $threadId");

		return $thread;
	}

	/**
	 * Restore a soft-deleted reply post
	 *
	 * @param int $postId Post ID to restore
	 * @return Post The restored post
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If post not found
	 * @throws \InvalidArgumentException If post is not deleted or is a first post
	 */
	public function restorePost(int $postId): Post {
		$post = $this->postMapper->findIncludingDeleted($postId);

		if ($post->getDeletedAt() === null) {
			throw new \InvalidArgumentException('Post is not deleted');
		}

		if ($post->getIsFirstPost()) {
			throw new \InvalidArgumentException('First posts must be restored via thread restore');
		}

		$post->setDeletedAt(null);
		$post->setUpdatedAt(time());
		$this->postMapper->update($post);

		// Rebuild stats from scratch
		$thread = $this->threadMapper->findIncludingDeleted($post->getThreadId());
		$this->statsService->rebuildThreadStats($post->getThreadId());
		$this->statsService->rebuildCategoryStats($thread->getCategoryId());
		$this->statsService->rebuildUserStats($post->getAuthorId());

		$this->logger->info("Restored deleted post $postId");

		return $post;
	}

	/**
	 * Permanently delete a soft-deleted thread and all of its associated data.
	 *
	 * This removes the thread, every post in it, and all related reactions,
	 * edit history, bookmarks, read markers, subscriptions, thread
	 * co-moderators and bans, inbox events, and reply drafts.
	 * The action cannot be undone.
	 *
	 * @param int $threadId Thread ID to permanently delete
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If thread not found
	 * @throws \InvalidArgumentException If thread is not soft-deleted
	 */
	public function permanentlyDeleteThread(int $threadId): void {
		$thread = $this->threadMapper->findIncludingDeleted($threadId);

		if ($thread->getDeletedAt() === null) {
			throw new \InvalidArgumentException('Thread is not deleted');
		}

		$postIds = $this->postMapper->findIdsByThreadId($threadId);

		$this->db->beginTransaction();
		try {
			// Post-scoped data
			$this->reactionMapper->deleteByPostIds($postIds);
			$this->postHistoryMapper->deleteByPostIds($postIds);
			$this->bookmarkMapper->deleteByEntityTypeAndIds(Bookmark::ENTITY_TYPE_POST, $postIds);

			// Thread-scoped data
			$this->postMapper->deleteByThreadId($threadId);
			$this->bookmarkMapper->deleteByEntity(Bookmark::ENTITY_TYPE_THREAD, $threadId);
			$this->readMarkerMapper->deleteByThreadId($threadId);
			$this->threadSubscriptionMapper->deleteByThreadId($threadId);
			$this->threadModeratorMapper->deleteByThreadId($threadId);
			$this->threadBanMapper->deleteByThreadId($threadId);
			$this->userEventMapper->deleteByThreadId($threadId);
			$this->draftMapper->deleteByEntityTypeAndParentId(Draft::ENTITY_TYPE_POST, $threadId);

			$this->threadMapper->delete($thread);

			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		$this->logger->info("Permanently deleted thread $threadId with " . count($postIds) . ' post(s)');
	}

	/**
	 * Permanently delete a soft-deleted reply post and all of its associated data.
	 *
	 * This removes the post's content and all related reactions, edit history,
	 * bookmarks and inbox events. Nested replies never move up the tree: with
	 * REPLIES_DELETE they are deleted along with the post, and with
	 * REPLIES_KEEP the post stays as an empty placeholder they are shown under.
	 * First posts must be deleted via thread deletion. The action cannot be
	 * undone.
	 *
	 * @param int $postId Post ID to permanently delete
	 * @param string $replies What to do with nested replies: REPLIES_KEEP or REPLIES_DELETE
	 * @return list<int> IDs of the nested replies deleted along with the post
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If post not found
	 * @throws \InvalidArgumentException If post is not soft-deleted or is a first post
	 */
	public function permanentlyDeleteReply(int $postId, string $replies = self::REPLIES_KEEP): array {
		if (!in_array($replies, [self::REPLIES_KEEP, self::REPLIES_DELETE], true)) {
			throw new \InvalidArgumentException('Invalid nested replies mode');
		}

		$post = $this->postMapper->findIncludingDeleted($postId);

		if ($post->getDeletedAt() === null) {
			throw new \InvalidArgumentException('Post is not deleted');
		}

		if ($post->getIsFirstPost()) {
			throw new \InvalidArgumentException('First posts must be deleted via thread deletion');
		}

		$descendants = $this->postMapper->findDescendants($post);
		$deleteDescendants = $replies === self::REPLIES_DELETE && !empty($descendants);
		$removed = $deleteDescendants ? $descendants : [];
		$removedIds = array_merge([$postId], array_map(fn (Post $p) => $p->getId(), $removed));

		$this->db->beginTransaction();
		try {
			$this->reactionMapper->deleteByPostIds($removedIds);
			$this->postHistoryMapper->deleteByPostIds($removedIds);
			$this->bookmarkMapper->deleteByEntityTypeAndIds(Bookmark::ENTITY_TYPE_POST, $removedIds);
			$this->userEventMapper->deleteByPostIds($removedIds);

			if (!empty($descendants) && !$deleteDescendants) {
				$this->postMapper->purge($post);
			} else {
				$this->postMapper->deleteByIds($removedIds);
				$this->postMapper->deletePurgedAncestorsWithoutReplies($post->getParentPostId());
			}

			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		$visibleRemoved = array_filter($removed, fn (Post $p) => $p->getDeletedAt() === null);
		if (!empty($visibleRemoved)) {
			foreach ($visibleRemoved as $reply) {
				try {
					$this->notificationService->dismissAllMentionNotifications($reply->getId(), $reply->getContent(), $reply->getAuthorId());
					$this->notificationService->dismissPostReplyNotification($reply->getId());
				} catch (\Exception $e) {
					$this->logger->warning('Failed to dismiss notifications for post ' . $reply->getId() . ': ' . $e->getMessage());
				}
			}

			$thread = $this->threadMapper->findIncludingDeleted($post->getThreadId());
			$this->statsService->rebuildThreadStats($post->getThreadId());
			$this->statsService->rebuildCategoryStats($thread->getCategoryId());
			foreach (array_unique(array_map(fn (Post $p) => $p->getAuthorId(), $visibleRemoved)) as $authorId) {
				$this->statsService->rebuildUserStats($authorId);
			}
		}

		$this->logger->info("Permanently deleted post $postId and " . count($removed) . ' nested replies');

		return array_map(fn (Post $p) => $p->getId(), $removed);
	}

	/**
	 * Permanently delete multiple soft-deleted threads.
	 *
	 * Each thread is deleted independently; a failure on one does not abort the
	 * rest. Returns the IDs that were deleted and, per failure, the ID and reason.
	 *
	 * @param list<int> $ids Thread IDs to permanently delete
	 * @return array{deleted: list<int>, failed: list<array{id: int, error: string}>}
	 */
	public function permanentlyDeleteThreads(array $ids): array {
		$deleted = [];
		$failed = [];
		foreach ($ids as $id) {
			try {
				$this->permanentlyDeleteThread($id);
				$deleted[] = $id;
			} catch (\Throwable $e) {
				$this->logger->warning("Failed to permanently delete thread $id: " . $e->getMessage());
				$failed[] = ['id' => $id, 'error' => $e->getMessage()];
			}
		}
		return ['deleted' => $deleted, 'failed' => $failed];
	}

	/**
	 * Permanently delete multiple soft-deleted reply posts.
	 *
	 * Each reply is deleted independently; a failure on one does not abort the
	 * rest. A reply already deleted as a nested reply of an earlier one counts
	 * as deleted. Returns the IDs that were deleted and, per failure, the ID
	 * and reason.
	 *
	 * @param list<int> $ids Post IDs to permanently delete
	 * @param string $replies What to do with nested replies: REPLIES_KEEP or REPLIES_DELETE
	 * @return array{deleted: list<int>, failed: list<array{id: int, error: string}>}
	 */
	public function permanentlyDeleteReplies(array $ids, string $replies = self::REPLIES_KEEP): array {
		$deleted = [];
		$failed = [];
		$deletedAsNested = [];
		foreach ($ids as $id) {
			if (isset($deletedAsNested[$id])) {
				$deleted[] = $id;
				continue;
			}
			try {
				foreach ($this->permanentlyDeleteReply($id, $replies) as $nestedId) {
					$deletedAsNested[$nestedId] = true;
				}
				$deleted[] = $id;
			} catch (\Throwable $e) {
				$this->logger->warning("Failed to permanently delete post $id: " . $e->getMessage());
				$failed[] = ['id' => $id, 'error' => $e->getMessage()];
			}
		}
		return ['deleted' => $deleted, 'failed' => $failed];
	}
}
