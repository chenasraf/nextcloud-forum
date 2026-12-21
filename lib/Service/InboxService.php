<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Service;

use OCA\Forum\Db\Post;
use OCA\Forum\Db\PostMapper;
use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Db\ThreadSubscriptionMapper;
use OCA\Forum\Db\UserEvent;
use OCA\Forum\Db\UserEventMapper;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * An account's "For you" view of the forum: the mentions of them and replies
 * to their posts from the inbox, plus the subscribed threads that have unread
 * posts. Subscribed threads are worked out from read state rather than stored,
 * so they only ever appear while they have unread posts.
 */
class InboxService {
	public const FILTER_ALL = 'all';
	public const FILTER_MENTIONS = 'mentions';
	public const FILTER_REPLIES = 'replies';
	public const FILTER_THREADS = 'threads';
	public const FILTERS = [self::FILTER_ALL, self::FILTER_MENTIONS, self::FILTER_REPLIES, self::FILTER_THREADS];

	private const EXCERPT_LENGTH = 200;

	public function __construct(
		private UserEventMapper $userEventMapper,
		private ThreadSubscriptionMapper $subscriptionMapper,
		private ThreadMapper $threadMapper,
		private PostMapper $postMapper,
		private PermissionService $permissionService,
		private UserService $userService,
		private ITimeFactory $timeFactory,
	) {
	}

	/**
	 * Subscribed threads in the given categories that have unread posts, most recently active first
	 *
	 * @param array<int> $categoryIds
	 * @return list<array{thread: Thread, unreadCount: int}>
	 */
	public function getUnreadSubscribedThreads(string $userId, array $categoryIds): array {
		$threadIds = array_map(fn ($s) => $s->getThreadId(), $this->subscriptionMapper->findByUserId($userId));
		if (empty($threadIds) || empty($categoryIds)) {
			return [];
		}

		$allowed = array_flip($categoryIds);
		$threads = array_filter(
			$this->threadMapper->findByIds($threadIds),
			fn (Thread $t) => isset($allowed[$t->getCategoryId()]),
		);
		$unread = $this->postMapper->countUnreadByThreads($userId, array_map(fn (Thread $t) => $t->getId(), $threads));

		$items = [];
		foreach ($threads as $thread) {
			$count = $unread[$thread->getId()] ?? 0;
			if ($count > 0) {
				$items[] = ['thread' => $thread, 'unreadCount' => $count];
			}
		}
		usort($items, fn ($a, $b) => self::threadActivityAt($b['thread']) <=> self::threadActivityAt($a['thread']));
		return $items;
	}

	public static function threadActivityAt(Thread $thread): int {
		return $thread->getLastReplyAt() ?? $thread->getCreatedAt();
	}

	/**
	 * One page of the "For you" timeline, newest first
	 *
	 * @return array{items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, totalPages: int}}
	 */
	public function getTimeline(string $userId, string $filter, bool $unreadOnly, int $page, int $perPage): array {
		$categoryIds = $this->permissionService->getAccessibleCategories($userId);
		$eventType = match ($filter) {
			self::FILTER_MENTIONS => UserEvent::TYPE_MENTION,
			self::FILTER_REPLIES => UserEvent::TYPE_REPLY,
			default => null,
		};
		$withEvents = $filter !== self::FILTER_THREADS;
		$withThreads = $filter === self::FILTER_ALL || $filter === self::FILTER_THREADS;

		$threadItems = $withThreads ? $this->getUnreadSubscribedThreads($userId, $categoryIds) : [];
		$eventTotal = $withEvents ? $this->userEventMapper->countVisible($userId, $categoryIds, $eventType, $unreadOnly) : 0;
		$total = $eventTotal + count($threadItems);
		$totalPages = max(1, (int)ceil($total / $perPage));
		$page = max(1, min($page, $totalPages));
		$offset = ($page - 1) * $perPage;

		// Both sources are sorted newest first, so the first offset + perPage
		// of each is enough to fill this page of the merged timeline
		$events = $withEvents
			? $this->userEventMapper->findVisible($userId, $categoryIds, $eventType, $unreadOnly, false, $offset + $perPage, 0)
			: [];

		$entries = [];
		foreach ($events as $row) {
			$entries[] = ['at' => $row['event']->getCreatedAt(), 'event' => $row['event'], 'isRead' => $row['isRead']];
		}
		foreach ($threadItems as $item) {
			$entries[] = ['at' => self::threadActivityAt($item['thread']), 'thread' => $item['thread'], 'unreadCount' => $item['unreadCount']];
		}
		usort($entries, fn ($a, $b) => $b['at'] <=> $a['at']);
		$entries = array_slice($entries, $offset, $perPage);

		return [
			'items' => $this->serialize($entries),
			'pagination' => [
				'page' => $page,
				'perPage' => $perPage,
				'total' => $total,
				'totalPages' => $totalPages,
			],
		];
	}

	/**
	 * Unread counts for the navigation badge and the banner
	 *
	 * @return array{mentions: int, replies: int, threads: int, total: int, newestAt: int|null}
	 */
	public function getSummary(string $userId): array {
		$categoryIds = $this->permissionService->getAccessibleCategories($userId);
		$events = $this->userEventMapper->summarizeUnread($userId, $categoryIds);
		$threads = $this->getUnreadSubscribedThreads($userId, $categoryIds);

		$newestAt = $events['newestAt'];
		if (!empty($threads)) {
			$threadNewest = self::threadActivityAt($threads[0]['thread']);
			$newestAt = $newestAt === null ? $threadNewest : max($newestAt, $threadNewest);
		}

		$mentions = $events['counts'][UserEvent::TYPE_MENTION] ?? 0;
		$replies = $events['counts'][UserEvent::TYPE_REPLY] ?? 0;
		return [
			'mentions' => $mentions,
			'replies' => $replies,
			'threads' => count($threads),
			'total' => $mentions + $replies + count($threads),
			'newestAt' => $newestAt,
		];
	}

	/**
	 * Mark every mention and reply in the account's inbox as read
	 */
	public function markAllRead(string $userId): void {
		$this->userEventMapper->markAllRead($userId, $this->timeFactory->getTime());
	}

	/**
	 * @param list<array<string, mixed>> $entries
	 * @return list<array<string, mixed>>
	 */
	private function serialize(array $entries): array {
		$threadIds = [];
		$postIds = [];
		$actorIds = [];
		foreach ($entries as $entry) {
			if (isset($entry['event'])) {
				/** @var UserEvent $event */
				$event = $entry['event'];
				$threadIds[] = $event->getThreadId();
				$postIds[] = $event->getPostId();
				$actorIds[] = $event->getActorId();
			} else {
				/** @var Thread $thread */
				$thread = $entry['thread'];
				if ($thread->getLastReplyAuthorId() !== null) {
					$actorIds[] = $thread->getLastReplyAuthorId();
				}
			}
		}

		$threads = [];
		foreach ($this->threadMapper->findByIds(array_values(array_unique($threadIds))) as $thread) {
			$threads[$thread->getId()] = $thread;
		}
		$posts = [];
		foreach ($this->postMapper->findByIds(array_values(array_unique($postIds))) as $post) {
			$posts[$post->getId()] = $post;
		}
		$actors = $this->userService->enrichMultipleUsers(array_values(array_unique($actorIds)));

		$items = [];
		foreach ($entries as $entry) {
			if (isset($entry['event'])) {
				/** @var UserEvent $event */
				$event = $entry['event'];
				$thread = $threads[$event->getThreadId()] ?? null;
				$post = $posts[$event->getPostId()] ?? null;
				if ($thread === null || $post === null) {
					continue;
				}
				$items[] = [
					'key' => $event->getEventType() . '-' . $event->getId(),
					'type' => $event->getEventType(),
					'createdAt' => $event->getCreatedAt(),
					'isRead' => $entry['isRead'],
					'thread' => ['id' => $thread->getId(), 'title' => $thread->getTitle(), 'slug' => $thread->getSlug()],
					'postId' => $event->getPostId(),
					'actor' => $actors[$event->getActorId()] ?? null,
					'excerpt' => $this->excerpt($post),
					'unreadCount' => null,
				];
			} else {
				/** @var Thread $thread */
				$thread = $entry['thread'];
				$lastAuthor = $thread->getLastReplyAuthorId();
				$items[] = [
					'key' => 'thread-' . $thread->getId(),
					'type' => 'thread',
					'createdAt' => $entry['at'],
					'isRead' => false,
					'thread' => ['id' => $thread->getId(), 'title' => $thread->getTitle(), 'slug' => $thread->getSlug()],
					'postId' => $thread->getLastPostId(),
					'actor' => $lastAuthor !== null ? ($actors[$lastAuthor] ?? null) : null,
					'excerpt' => null,
					'unreadCount' => $entry['unreadCount'],
				];
			}
		}
		return $items;
	}

	private function excerpt(Post $post): string {
		// Drop BBCode tags and quoted posts; the excerpt is plain text
		$text = preg_replace('/\[quote[^\]]*\].*?\[\/quote\]/is', '', $post->getContent()) ?? '';
		$text = preg_replace('/\[\/?[a-z*]+[^\]]*\]/i', '', $text) ?? '';
		$text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
		return mb_strlen($text) > self::EXCERPT_LENGTH
			? rtrim(mb_substr($text, 0, self::EXCERPT_LENGTH)) . '…'
			: $text;
	}
}
