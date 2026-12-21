<?php

declare(strict_types=1);

namespace OCA\Forum\Tests\Service;

use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadSubscriptionMapper;
use OCA\Forum\Db\UserEvent;
use OCA\Forum\Db\UserEventMapper;
use OCA\Forum\Service\AdminSettingsService;
use OCA\Forum\Service\DigestService;
use OCA\Forum\Service\InboxService;
use OCA\Forum\Service\NotificationService;
use OCA\Forum\Service\PermissionService;
use OCA\Forum\Service\UserPreferencesService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DigestServiceTest extends TestCase {
	private DigestService $service;
	/** @var UserPreferencesService&MockObject */
	private UserPreferencesService $preferences;
	/** @var UserEventMapper&MockObject */
	private UserEventMapper $userEventMapper;
	/** @var ThreadSubscriptionMapper&MockObject */
	private ThreadSubscriptionMapper $subscriptionMapper;
	/** @var InboxService&MockObject */
	private InboxService $inboxService;
	/** @var NotificationService&MockObject */
	private NotificationService $notificationService;
	/** @var PermissionService&MockObject */
	private PermissionService $permissionService;
	/** @var AdminSettingsService&MockObject */
	private AdminSettingsService $adminSettingsService;
	/** @var IConfig&MockObject */
	private IConfig $config;
	/** @var ITimeFactory&MockObject */
	private ITimeFactory $timeFactory;

	/** 2026-12-21 10:00 UTC, a Monday */
	private const NOW = 1797847200;

	/** @var array<string, mixed> */
	private array $prefs = [];
	/** @var array<string, int|null> */
	private array $lastDigestAt = [];

	protected function setUp(): void {
		$this->preferences = $this->createMock(UserPreferencesService::class);
		$this->userEventMapper = $this->createMock(UserEventMapper::class);
		$this->subscriptionMapper = $this->createMock(ThreadSubscriptionMapper::class);
		$this->inboxService = $this->createMock(InboxService::class);
		$this->notificationService = $this->createMock(NotificationService::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->adminSettingsService = $this->createMock(AdminSettingsService::class);
		$this->config = $this->createMock(IConfig::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);

		$this->preferences->method('getPreference')
			->willReturnCallback(fn ($uid, $key) => $this->prefs[$key] ?? match ($key) {
				UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'daily',
				UserPreferencesService::PREF_DIGEST_HOUR => 8,
				UserPreferencesService::PREF_DIGEST_WEEKDAY => 1,
				default => null,
			});
		$this->preferences->method('getLastDigestAt')
			->willReturnCallback(fn ($uid) => $this->lastDigestAt[$uid] ?? null);
		$this->preferences->method('getTimezone')->willReturn(new \DateTimeZone('UTC'));
		$this->permissionService->method('getAccessibleCategories')->willReturn([1, 2]);
		$this->adminSettingsService->method('getSetting')->willReturn('instant');

		$this->service = new DigestService(
			$this->preferences,
			$this->userEventMapper,
			$this->subscriptionMapper,
			$this->inboxService,
			$this->notificationService,
			$this->permissionService,
			$this->adminSettingsService,
			$this->config,
			$this->timeFactory,
			$this->createMock(LoggerInterface::class),
		);
	}

	private static function at(string $time, string $timezone = 'UTC'): int {
		return (new \DateTimeImmutable($time, new \DateTimeZone($timezone)))->getTimestamp();
	}

	public function testDailySlotIsTodayOnceTheHourHasPassed(): void {
		$utc = new \DateTimeZone('UTC');
		$this->assertSame(self::at('2026-12-21 08:00'), DigestService::latestScheduledTime('daily', 8, 1, $utc, self::at('2026-12-21 10:00')));
	}

	public function testDailySlotIsYesterdayBeforeTheHour(): void {
		$utc = new \DateTimeZone('UTC');
		$this->assertSame(self::at('2026-12-20 08:00'), DigestService::latestScheduledTime('daily', 8, 1, $utc, self::at('2026-12-21 07:59')));
	}

	public function testDailySlotUsesTheAccountTimezone(): void {
		// 10:00 UTC is 12:00 in Jerusalem, so a 13:00 digest last ran yesterday
		$tz = new \DateTimeZone('Asia/Jerusalem');
		$this->assertSame(
			self::at('2026-12-20 13:00', 'Asia/Jerusalem'),
			DigestService::latestScheduledTime('daily', 13, 1, $tz, self::at('2026-12-21 10:00')),
		);
	}

	public function testWeeklySlotOnTheChosenDayAfterTheHour(): void {
		$utc = new \DateTimeZone('UTC');
		// Monday 10:00, digest on Monday 08:00
		$this->assertSame(self::at('2026-12-21 08:00'), DigestService::latestScheduledTime('weekly', 8, 1, $utc, self::at('2026-12-21 10:00')));
	}

	public function testWeeklySlotOnTheChosenDayBeforeTheHourIsLastWeek(): void {
		$utc = new \DateTimeZone('UTC');
		$this->assertSame(self::at('2026-12-14 08:00'), DigestService::latestScheduledTime('weekly', 8, 1, $utc, self::at('2026-12-21 07:00')));
	}

	public function testWeeklySlotGoesBackToTheChosenDay(): void {
		$utc = new \DateTimeZone('UTC');
		// Monday, digest on Friday (5) at 18:00
		$this->assertSame(self::at('2026-12-18 18:00'), DigestService::latestScheduledTime('weekly', 18, 5, $utc, self::at('2026-12-21 10:00')));
	}

	public function testReleaseDueSkipsDigestsThatAreNotDueYet(): void {
		$this->userEventMapper->method('findUserIdsWithPending')->willReturn(['alice']);
		$this->config->method('getUsersForUserValue')->willReturn([]);
		// Released after today's 08:00 slot
		$this->lastDigestAt['alice'] = self::at('2026-12-21 08:05');

		$this->notificationService->expects($this->never())->method('sendDigestEvent');
		$this->preferences->expects($this->never())->method('setLastDigestAt');

		$this->assertSame(0, $this->service->releaseDue());
	}

	public function testReleaseDueStartsTheClockOnFirstEncounter(): void {
		$this->userEventMapper->method('findUserIdsWithPending')->willReturn([]);
		$this->config->method('getUsersForUserValue')->willReturnOnConsecutiveCalls(['alice'], []);

		$this->preferences->expects($this->once())->method('setLastDigestAt')->with('alice', self::NOW);
		$this->userEventMapper->expects($this->never())->method('findVisible');

		$this->assertSame(0, $this->service->releaseDue());
	}

	public function testReleaseDueDropsPendingEventsOfAccountsBackOnInstant(): void {
		$this->prefs[UserPreferencesService::PREF_NOTIFY_FREQUENCY] = 'instant';
		$this->userEventMapper->method('findUserIdsWithPending')->willReturn(['alice']);
		$this->config->method('getUsersForUserValue')->willReturn([]);

		$this->userEventMapper->expects($this->once())->method('markPendingNotified')->with('alice', self::NOW);
		$this->notificationService->expects($this->never())->method('sendDigestEvent');

		$this->service->releaseDue();
	}

	public function testReleaseDueIncludesSubscribersWhenTheDefaultIsADigest(): void {
		$admin = $this->createMock(AdminSettingsService::class);
		$admin->method('getSetting')->willReturn('daily');
		$service = new DigestService(
			$this->preferences, $this->userEventMapper, $this->subscriptionMapper, $this->inboxService,
			$this->notificationService, $this->permissionService, $admin,
			$this->config, $this->timeFactory, $this->createMock(LoggerInterface::class),
		);
		$this->userEventMapper->method('findUserIdsWithPending')->willReturn([]);
		$this->subscriptionMapper->expects($this->once())->method('findDistinctUserIds')->willReturn(['bob']);
		$this->config->expects($this->never())->method('getUsersForUserValue');

		$this->preferences->expects($this->once())->method('setLastDigestAt')->with('bob', self::NOW);

		$service->releaseDue();
	}

	public function testReleaseSendsPendingEventsAndThreadsWithNewsSinceLastDigest(): void {
		$lastDigestAt = self::at('2026-12-20 08:00');
		$this->userEventMapper->method('findUserIdsWithPending')->willReturn(['alice']);
		$this->config->method('getUsersForUserValue')->willReturn([]);
		$this->lastDigestAt['alice'] = $lastDigestAt;

		$mention = new UserEvent();
		$mention->setId(1);
		$this->userEventMapper->method('findVisible')
			->with('alice', [1, 2], null, true, true, $this->anything())
			->willReturn([['event' => $mention, 'isRead' => false]]);

		$fresh = $this->makeThread(10, $lastDigestAt + 60, 'bob');
		$stale = $this->makeThread(11, $lastDigestAt - 60, 'bob');
		$ownReply = $this->makeThread(12, $lastDigestAt + 60, 'alice');
		$this->inboxService->method('getUnreadSubscribedThreads')->willReturn([
			['thread' => $fresh, 'unreadCount' => 3],
			['thread' => $stale, 'unreadCount' => 1],
			['thread' => $ownReply, 'unreadCount' => 2],
		]);

		$this->notificationService->expects($this->once())->method('sendDigestEvent')->with($mention);
		$this->notificationService->expects($this->once())->method('sendDigestThread')->with('alice', $fresh, 3);
		$this->userEventMapper->expects($this->once())->method('markPendingNotified')->with('alice', self::NOW);
		$this->preferences->expects($this->once())->method('setLastDigestAt')->with('alice', self::NOW);

		$this->assertSame(1, $this->service->releaseDue());
	}

	private function makeThread(int $id, int $lastReplyAt, string $lastReplyAuthorId): Thread {
		$thread = new Thread();
		$thread->setId($id);
		$thread->setCreatedAt($lastReplyAt - 3600);
		$thread->setLastReplyAt($lastReplyAt);
		$thread->setLastReplyAuthorId($lastReplyAuthorId);
		return $thread;
	}
}
