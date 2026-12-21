<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\BackgroundJob;

use OCA\Forum\Db\PostMapper;
use OCA\Forum\Db\UserEvent;
use OCA\Forum\Db\UserEventMapper;
use OCA\Forum\Service\NotificationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Fills the forum inbox with the mentions and replies of the last 90 days
 *
 * Mentions and replies were only ever sent as notifications, so the "For you"
 * page would otherwise start empty. Backfilled events are created read and
 * notified: they never trigger a notification or count as unread. The job
 * handles one batch of posts per run and queues itself again with the last
 * post it handled, so large forums are filled over several cron runs.
 */
class BackfillUserEventsJob extends QueuedJob {
	private const DAYS = 90;
	private const BATCH_SIZE = 500;

	public function __construct(
		ITimeFactory $time,
		private PostMapper $postMapper,
		private UserEventMapper $userEventMapper,
		private NotificationService $notificationService,
		private IUserManager $userManager,
		private IJobList $jobList,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
	}

	/**
	 * @param array{since?: int, afterId?: int}|null $argument
	 */
	protected function run($argument): void {
		$now = $this->time->getTime();
		$since = (int)($argument['since'] ?? $now - self::DAYS * 86400);
		$afterId = (int)($argument['afterId'] ?? 0);

		$posts = $this->postMapper->findCreatedSince($since, $afterId, self::BATCH_SIZE);
		$parentIds = array_values(array_unique(array_filter(array_map(fn ($p) => $p->getParentPostId(), $posts))));
		$parentAuthors = [];
		foreach ($this->postMapper->findByIds($parentIds) as $parent) {
			$parentAuthors[$parent->getId()] = $parent->getAuthorId();
		}

		foreach ($posts as $post) {
			$authorId = $post->getAuthorId();
			try {
				$mentioned = $this->notificationService->extractMentions($post->getContent());
				foreach ($mentioned as $userId) {
					if ($userId !== $authorId) {
						$this->userEventMapper->record($userId, UserEvent::TYPE_MENTION, $post->getId(), $post->getThreadId(), $authorId, $post->getCreatedAt(), $now, $now);
					}
				}

				$recipientId = $parentAuthors[$post->getParentPostId() ?? 0] ?? null;
				if ($recipientId !== null && $recipientId !== $authorId
					&& !in_array($recipientId, $mentioned, true)
					&& $this->userManager->userExists($recipientId)) {
					$this->userEventMapper->record($recipientId, UserEvent::TYPE_REPLY, $post->getId(), $post->getThreadId(), $authorId, $post->getCreatedAt(), $now, $now);
				}
			} catch (\Throwable $e) {
				$this->logger->warning('Failed to backfill forum inbox for post ' . $post->getId() . ': ' . $e->getMessage());
			}
		}

		if (count($posts) === self::BATCH_SIZE) {
			$this->jobList->add(self::class, ['since' => $since, 'afterId' => end($posts)->getId()]);
		}
	}
}
