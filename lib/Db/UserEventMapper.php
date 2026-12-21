<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Db;

use OCA\Forum\AppInfo\Application;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper for the per-account forum inbox
 *
 * The "visible" queries only return events the account can still see: the
 * post and thread exist and are not deleted, and the thread's category is one
 * of the given accessible categories. An event is unread while it has no
 * read_at and its post is past both the account's read marker for the thread
 * and the "mark as read" watermark of the thread's category, the same rule
 * PostMapper::countUnreadByThreads uses.
 *
 * @template-extends QBMapper<UserEvent>
 */
class UserEventMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
	) {
		parent::__construct($db, Application::tableName('forum_user_events'), UserEvent::class);
	}

	/**
	 * @throws DoesNotExistException
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 */
	public function findByUserTypeAndPost(string $userId, string $eventType, int $postId): UserEvent {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('event_type', $qb->createNamedParameter($eventType, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('post_id', $qb->createNamedParameter($postId, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * Record an event, or return the existing one for the same account, type and post
	 */
	public function record(string $userId, string $eventType, int $postId, int $threadId, string $actorId, int $createdAt, ?int $notifiedAt, ?int $readAt = null): UserEvent {
		try {
			return $this->findByUserTypeAndPost($userId, $eventType, $postId);
		} catch (DoesNotExistException) {
		}

		$event = new UserEvent();
		$event->setUserId($userId);
		$event->setEventType($eventType);
		$event->setPostId($postId);
		$event->setThreadId($threadId);
		$event->setActorId($actorId);
		$event->setCreatedAt($createdAt);
		$event->setNotifiedAt($notifiedAt);
		$event->setReadAt($readAt);
		return $this->insert($event);
	}

	public function deleteByUserTypeAndPost(string $userId, string $eventType, int $postId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('event_type', $qb->createNamedParameter($eventType, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('post_id', $qb->createNamedParameter($postId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * @param array<int> $postIds
	 */
	public function deleteByPostIds(array $postIds): int {
		if (empty($postIds)) {
			return 0;
		}
		$deleted = 0;
		foreach (array_chunk($postIds, 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($this->getTableName())
				->where($qb->expr()->in('post_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			$deleted += $qb->executeStatement();
		}
		return $deleted;
	}

	public function deleteByThreadId(int $threadId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('thread_id', $qb->createNamedParameter($threadId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * Mark every event of an account that waits for a digest as notified
	 */
	public function markPendingNotified(string $userId, int $notifiedAt): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('notified_at', $qb->createNamedParameter($notifiedAt, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->isNull('notified_at'));
		return $qb->executeStatement();
	}

	/**
	 * Mark every event of an account as read
	 */
	public function markAllRead(string $userId, int $readAt): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('read_at', $qb->createNamedParameter($readAt, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->isNull('read_at'));
		return $qb->executeStatement();
	}

	/**
	 * Accounts with at least one event waiting for a digest
	 *
	 * @return list<string>
	 */
	public function findUserIdsWithPending(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('user_id')
			->from($this->getTableName())
			->where($qb->expr()->isNull('notified_at'));
		$result = $qb->executeQuery();
		$ids = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (string)$row['user_id'];
		}
		$result->closeCursor();
		return $ids;
	}

	/**
	 * Visible events of an account, newest first
	 *
	 * @param array<int> $categoryIds Categories the account can view
	 * @param string|null $eventType Only this type, or every type when null
	 * @param bool $unreadOnly Only unread events
	 * @param bool $pendingOnly Only events still waiting for a digest
	 * @return list<array{event: UserEvent, isRead: bool}>
	 */
	public function findVisible(string $userId, array $categoryIds, ?string $eventType = null, bool $unreadOnly = false, bool $pendingOnly = false, int $limit = 50, int $offset = 0): array {
		if (empty($categoryIds)) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('e.*')
			->selectAlias($this->unreadExpression($qb), 'is_unread');
		$this->applyVisibility($qb, $userId, $categoryIds, $eventType, $unreadOnly, $pendingOnly);
		$qb->orderBy('e.created_at', 'DESC')
			->addOrderBy('e.id', 'DESC')
			->setFirstResult($offset)
			->setMaxResults($limit);

		$result = $qb->executeQuery();
		$items = [];
		while (($row = $result->fetch()) !== false) {
			$isUnread = (int)$row['is_unread'] === 1;
			unset($row['is_unread']);
			$items[] = [
				'event' => $this->mapRowToEntity($row),
				'isRead' => !$isUnread,
			];
		}
		$result->closeCursor();
		return $items;
	}

	/**
	 * @param array<int> $categoryIds Categories the account can view
	 */
	public function countVisible(string $userId, array $categoryIds, ?string $eventType = null, bool $unreadOnly = false): int {
		if (empty($categoryIds)) {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('e.id', 'count'));
		$this->applyVisibility($qb, $userId, $categoryIds, $eventType, $unreadOnly, false);

		$result = $qb->executeQuery();
		$count = (int)($result->fetchOne() ?: 0);
		$result->closeCursor();
		return $count;
	}

	/**
	 * Unread visible events of an account, counted per type, with the newest one's time
	 *
	 * @param array<int> $categoryIds Categories the account can view
	 * @return array{counts: array<string, int>, newestAt: int|null}
	 */
	public function summarizeUnread(string $userId, array $categoryIds): array {
		$summary = ['counts' => [UserEvent::TYPE_MENTION => 0, UserEvent::TYPE_REPLY => 0], 'newestAt' => null];
		if (empty($categoryIds)) {
			return $summary;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('e.event_type')
			->selectAlias($qb->func()->count('e.id'), 'count')
			->selectAlias($qb->func()->max('e.created_at'), 'newest_at');
		$this->applyVisibility($qb, $userId, $categoryIds, null, true, false);
		$qb->groupBy('e.event_type');

		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$summary['counts'][(string)$row['event_type']] = (int)$row['count'];
			$newest = (int)$row['newest_at'];
			if ($summary['newestAt'] === null || $newest > $summary['newestAt']) {
				$summary['newestAt'] = $newest;
			}
		}
		$result->closeCursor();
		return $summary;
	}

	/**
	 * @param array<int> $categoryIds
	 */
	private function applyVisibility(IQueryBuilder $qb, string $userId, array $categoryIds, ?string $eventType, bool $unreadOnly, bool $pendingOnly): void {
		$markersTable = Application::tableName('forum_read_markers');

		$qb->from($this->getTableName(), 'e')
			->innerJoin('e', Application::tableName('forum_posts'), 'p', $qb->expr()->eq('p.id', 'e.post_id'))
			->innerJoin('e', Application::tableName('forum_threads'), 't', $qb->expr()->eq('t.id', 'e.thread_id'))
			->leftJoin('e', $markersTable, 'rm', $qb->expr()->andX(
				$qb->expr()->eq('rm.entity_id', 'e.thread_id'),
				$qb->expr()->eq('rm.marker_type', $qb->createNamedParameter(ReadMarker::TYPE_THREAD, IQueryBuilder::PARAM_STR)),
				$qb->expr()->eq('rm.user_id', 'e.user_id'),
			))
			->leftJoin('t', $markersTable, 'cm', $qb->expr()->andX(
				$qb->expr()->eq('cm.entity_id', 't.category_id'),
				$qb->expr()->eq('cm.marker_type', $qb->createNamedParameter(ReadMarker::TYPE_CATEGORY, IQueryBuilder::PARAM_STR)),
				$qb->expr()->eq('cm.user_id', 'e.user_id'),
			))
			->where($qb->expr()->eq('e.user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->isNull('p.deleted_at'))
			->andWhere($qb->expr()->isNull('p.purged_at'))
			->andWhere($qb->expr()->isNull('t.deleted_at'))
			->andWhere($qb->expr()->in('t.category_id', $qb->createNamedParameter($categoryIds, IQueryBuilder::PARAM_INT_ARRAY)));

		if ($eventType !== null) {
			$qb->andWhere($qb->expr()->eq('e.event_type', $qb->createNamedParameter($eventType, IQueryBuilder::PARAM_STR)));
		}
		if ($pendingOnly) {
			$qb->andWhere($qb->expr()->isNull('e.notified_at'));
		}
		if ($unreadOnly) {
			$qb->andWhere($this->unreadCondition($qb));
		}
	}

	private function unreadCondition(IQueryBuilder $qb): \OCP\DB\QueryBuilder\ICompositeExpression {
		return $qb->expr()->andX(
			$qb->expr()->isNull('e.read_at'),
			$qb->expr()->orX(
				$qb->expr()->isNull('rm.id'),
				$qb->expr()->gt('e.post_id', 'rm.last_read_post_id'),
			),
			$qb->expr()->orX(
				$qb->expr()->isNull('cm.id'),
				$qb->expr()->gt('p.created_at', 'cm.read_at'),
			),
		);
	}

	private function unreadExpression(IQueryBuilder $qb): \OCP\DB\QueryBuilder\IQueryFunction {
		return $qb->createFunction('CASE WHEN ' . $this->unreadCondition($qb) . ' THEN 1 ELSE 0 END');
	}
}
