<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Service;

use OCA\Forum\Db\ThreadSubscriptionMapper;
use OCA\Forum\Db\UserEventMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * Releases the notifications that wait for an account's daily or weekly digest
 *
 * A release sends one notification per held-back mention and reply that is
 * still unread and visible, plus one per subscribed thread that got a post
 * since the previous digest and still has unread posts. Each carries the time
 * of the activity itself, so the notifications app emails them on its next run
 * instead of waiting another batch interval.
 */
class DigestService {
	/** Held-back events released per digest at most; older ones are marked notified without a notification */
	private const MAX_EVENTS_PER_RELEASE = 200;

	public function __construct(
		private UserPreferencesService $preferences,
		private UserEventMapper $userEventMapper,
		private ThreadSubscriptionMapper $subscriptionMapper,
		private InboxService $inboxService,
		private NotificationService $notificationService,
		private PermissionService $permissionService,
		private AdminSettingsService $adminSettingsService,
		private IConfig $config,
		private ITimeFactory $timeFactory,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Release every digest that is due
	 *
	 * @return int Number of digests released
	 */
	public function releaseDue(): int {
		$now = $this->timeFactory->getTime();
		$released = 0;

		foreach ($this->findCandidateUserIds() as $userId) {
			try {
				$frequency = $this->preferences->getPreference($userId, UserPreferencesService::PREF_NOTIFY_FREQUENCY);
				if ($frequency === UserPreferencesService::FREQUENCY_INSTANT) {
					// Events held back under a digest that the account (or the
					// Administration default) since turned off are never sent
					$this->userEventMapper->markPendingNotified($userId, $now);
					continue;
				}

				$lastDigestAt = $this->preferences->getLastDigestAt($userId);
				if ($lastDigestAt === null) {
					// First time on a digest: start the clock instead of sending
					// everything that ever happened in subscribed threads
					$this->preferences->setLastDigestAt($userId, $now);
					continue;
				}

				if ($lastDigestAt < $this->getLatestScheduledTime($userId, (string)$frequency, $now)) {
					$this->release($userId, $lastDigestAt, $now);
					$released++;
				}
			} catch (\Throwable $e) {
				$this->logger->error('Failed to release forum digest for ' . $userId . ': ' . $e->getMessage(), ['exception' => $e]);
			}
		}

		return $released;
	}

	/**
	 * Send the account's held-back notifications and restart its digest clock
	 */
	public function release(string $userId, int $lastDigestAt, int $now): void {
		$categoryIds = $this->permissionService->getAccessibleCategories($userId);

		$pending = $this->userEventMapper->findVisible($userId, $categoryIds, null, true, true, self::MAX_EVENTS_PER_RELEASE);
		foreach ($pending as $row) {
			try {
				$this->notificationService->sendDigestEvent($row['event']);
			} catch (\Throwable $e) {
				$this->logger->warning('Failed to send digest notification for event ' . $row['event']->getId() . ': ' . $e->getMessage());
			}
		}
		// Includes held-back events the account read or lost access to meanwhile
		$this->userEventMapper->markPendingNotified($userId, $now);

		foreach ($this->inboxService->getUnreadSubscribedThreads($userId, $categoryIds) as $item) {
			$thread = $item['thread'];
			if (InboxService::threadActivityAt($thread) <= $lastDigestAt || $thread->getLastReplyAuthorId() === $userId) {
				continue;
			}
			try {
				$this->notificationService->sendDigestThread($userId, $thread, $item['unreadCount']);
			} catch (\Throwable $e) {
				$this->logger->warning('Failed to send digest notification for thread ' . $thread->getId() . ': ' . $e->getMessage());
			}
		}

		$this->preferences->setLastDigestAt($userId, $now);
	}

	/**
	 * The most recent time at or before $now that the account's digest was scheduled for,
	 * in the account's own timezone
	 */
	public function getLatestScheduledTime(string $userId, string $frequency, int $now): int {
		$hour = (int)$this->preferences->getPreference($userId, UserPreferencesService::PREF_DIGEST_HOUR);
		$weekday = (int)$this->preferences->getPreference($userId, UserPreferencesService::PREF_DIGEST_WEEKDAY);
		return self::latestScheduledTime($frequency, $hour, $weekday, $this->preferences->getTimezone($userId), $now);
	}

	public static function latestScheduledTime(string $frequency, int $hour, int $weekday, \DateTimeZone $timezone, int $now): int {
		$local = (new \DateTimeImmutable('@' . $now))->setTimezone($timezone);
		$slot = $local->setTime($hour, 0);

		if ($frequency === UserPreferencesService::FREQUENCY_WEEKLY) {
			$daysBack = ((int)$local->format('N') - $weekday + 7) % 7;
			$slot = $slot->modify("-$daysBack days");
			if ($slot > $local) {
				$slot = $slot->modify('-7 days');
			}
		} elseif ($slot > $local) {
			$slot = $slot->modify('-1 day');
		}

		return $slot->getTimestamp();
	}

	/**
	 * Accounts that may have a digest to release
	 *
	 * @return list<string>
	 */
	private function findCandidateUserIds(): array {
		$userIds = $this->userEventMapper->findUserIdsWithPending();

		$default = $this->adminSettingsService->getSetting(AdminSettingsService::SETTING_DEFAULT_NOTIFY_FREQUENCY);
		if ($default !== UserPreferencesService::FREQUENCY_INSTANT) {
			// Subscribers who never chose follow the digest default
			$userIds = array_merge($userIds, $this->subscriptionMapper->findDistinctUserIds());
		} else {
			foreach ([UserPreferencesService::FREQUENCY_DAILY, UserPreferencesService::FREQUENCY_WEEKLY] as $frequency) {
				$userIds = array_merge($userIds, $this->config->getUsersForUserValue('forum', UserPreferencesService::PREF_NOTIFY_FREQUENCY, $frequency));
			}
		}

		return array_values(array_unique($userIds));
	}
}
