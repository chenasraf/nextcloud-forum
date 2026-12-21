<?php

declare(strict_types=1);

namespace OCA\Forum\Tests\Service;

use OCA\Forum\AppInfo\Application;
use OCA\Forum\Db\ForumUserMapper;
use OCA\Forum\Db\UserEventMapper;
use OCA\Forum\Service\AdminSettingsService;
use OCA\Forum\Service\UserPreferencesService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UserPreferencesServiceTest extends TestCase {
	private UserPreferencesService $service;
	/** @var IConfig&MockObject */
	private IConfig $config;
	/** @var ForumUserMapper&MockObject */
	private ForumUserMapper $forumUserMapper;
	/** @var IRootFolder&MockObject */
	private IRootFolder $rootFolder;
	/** @var AdminSettingsService&MockObject */
	private AdminSettingsService $adminSettingsService;
	/** @var UserEventMapper&MockObject */
	private UserEventMapper $userEventMapper;
	/** @var ITimeFactory&MockObject */
	private ITimeFactory $timeFactory;
	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->config = $this->createMock(IConfig::class);
		$this->forumUserMapper = $this->createMock(ForumUserMapper::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->adminSettingsService = $this->createMock(AdminSettingsService::class);
		$this->adminSettingsService->method('getSetting')
			->with(AdminSettingsService::SETTING_DEFAULT_NOTIFY_FREQUENCY)
			->willReturn(UserPreferencesService::FREQUENCY_INSTANT);
		$this->userEventMapper = $this->createMock(UserEventMapper::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getTime')->willReturn(1700000000);
		$this->logger = $this->createMock(LoggerInterface::class);

		// By default, mock no forum user (no signature)
		$this->forumUserMapper->method('find')
			->willThrowException(new DoesNotExistException(''));

		$this->service = new UserPreferencesService(
			$this->config,
			$this->forumUserMapper,
			$this->rootFolder,
			$this->adminSettingsService,
			$this->userEventMapper,
			$this->timeFactory,
			$this->logger
		);
	}

	public function testGetAllPreferencesReturnsAllPreferences(): void {
		$userId = 'user1';

		// Only config-based preferences (signature is from forum_users)
		$this->config->expects($this->exactly(15))
			->method('getUserValue')
			->willReturnCallback(function ($uid, $appId, $key, $default) use ($userId) {
				$this->assertEquals($userId, $uid);
				if ($appId === 'core') {
					$this->assertSame('timezone', $key);
					return 'Europe/Paris';
				}
				$this->assertEquals(Application::APP_ID, $appId);

				return match ($key) {
					UserPreferencesService::PREF_NOTIFY_POST_REPLIES => 'false',
					UserPreferencesService::PREF_SHOW_UNREAD_COUNTS => 'off',
					UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS => 'true',
					UserPreferencesService::PREF_AUTO_SUBSCRIBE_REPLIED_THREADS => 'false',
					UserPreferencesService::PREF_UPLOAD_DIRECTORY => 'Forum',
					UserPreferencesService::PREF_UPLOAD_DIRECTORY_FOLDER_ID => '',
					UserPreferencesService::PREF_HIDE_EDIT_HISTORY => 'false',
					UserPreferencesService::PREF_USE_CATEGORY_UPLOAD_PATH => 'true',
					UserPreferencesService::PREF_UPLOAD_BEHAVIOR => 'configured',
					default => $default,
				};
			});

		$result = $this->service->getAllPreferences($userId);

		$this->assertIsArray($result);
		// 15 stored keys + derived `upload_directory_resolved_path` and `digest_timezone` = 17
		$this->assertCount(17, $result);
		$this->assertSame('Europe/Paris', $result['digest_timezone']);
		$this->assertFalse($result[UserPreferencesService::PREF_NOTIFY_POST_REPLIES]);
		$this->assertSame('off', $result[UserPreferencesService::PREF_SHOW_UNREAD_COUNTS]);
		$this->assertTrue($result[UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS]);
		$this->assertFalse($result[UserPreferencesService::PREF_AUTO_SUBSCRIBE_REPLIED_THREADS]);
		$this->assertEquals('Forum', $result[UserPreferencesService::PREF_UPLOAD_DIRECTORY]);
		$this->assertEquals('', $result[UserPreferencesService::PREF_SIGNATURE]);
		$this->assertFalse($result[UserPreferencesService::PREF_HIDE_EDIT_HISTORY]);
		$this->assertTrue($result[UserPreferencesService::PREF_USE_CATEGORY_UPLOAD_PATH]);
		$this->assertEquals('configured', $result[UserPreferencesService::PREF_UPLOAD_BEHAVIOR]);
		$this->assertEquals('Forum', $result['upload_directory_resolved_path']);
	}

	public function testGetPreferenceReturnsCorrectValue(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS;

		$this->config->expects($this->once())
			->method('getUserValue')
			->with($userId, Application::APP_ID, $key, 'true')
			->willReturn('false');

		$result = $this->service->getPreference($userId, $key);

		$this->assertFalse($result);
	}

	public function testGetPreferenceStringifiesBooleanDefault(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS;

		// Nothing stored: getUserValue() hands back the default verbatim, so the
		// default must already be a string.
		$this->config->expects($this->once())
			->method('getUserValue')
			->willReturnCallback(function ($uid, $appId, $k, $default) {
				$this->assertIsString($default);
				return $default;
			});

		$this->assertTrue($this->service->getPreference($userId, $key));
	}

	public function testGetPreferenceReturnsNullForUnsetNullDefault(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_UPLOAD_DIRECTORY_FOLDER_ID;

		$this->config->expects($this->once())
			->method('getUserValue')
			->with($userId, Application::APP_ID, $key, '')
			->willReturnArgument(3);

		$this->assertNull($this->service->getPreference($userId, $key));
	}

	public function testGetPreferenceReturnsDefaultWhenNotSet(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_UPLOAD_DIRECTORY;

		$this->config->expects($this->once())
			->method('getUserValue')
			->with($userId, Application::APP_ID, $key, 'Forum')
			->willReturn('Forum');

		$result = $this->service->getPreference($userId, $key);

		$this->assertEquals('Forum', $result);
	}

	public function testGetPreferenceThrowsExceptionForInvalidKey(): void {
		$userId = 'user1';
		$invalidKey = 'invalid_key';

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Invalid preference key: $invalidKey");

		$this->service->getPreference($userId, $invalidKey);
	}

	public function testSetPreferenceSetsValue(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS;
		$value = false;

		$this->config->expects($this->once())
			->method('setUserValue')
			->with($userId, Application::APP_ID, $key, 'false');

		$this->service->setPreference($userId, $key, $value);
	}

	public function testSetPreferenceThrowsExceptionForInvalidKey(): void {
		$userId = 'user1';
		$invalidKey = 'invalid_key';

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Invalid preference key: $invalidKey");

		$this->service->setPreference($userId, $invalidKey, 'value');
	}

	public function testUpdatePreferencesUpdatesMultipleValues(): void {
		$userId = 'user1';
		$preferences = [
			UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS => false,
			UserPreferencesService::PREF_UPLOAD_DIRECTORY => 'Documents',
		];

		$this->config->expects($this->exactly(2))
			->method('setUserValue')
			->willReturnCallback(function ($uid, $appId, $key, $value) use ($userId, $preferences) {
				$this->assertEquals($userId, $uid);
				$this->assertEquals(Application::APP_ID, $appId);

				if ($key === UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS) {
					$this->assertEquals('false', $value);
				} elseif ($key === UserPreferencesService::PREF_UPLOAD_DIRECTORY) {
					$this->assertEquals('Documents', $value);
				}
			});

		$this->config->expects($this->exactly(15))
			->method('getUserValue')
			->willReturnCallback(function ($uid, $appId, $key, $default) use ($userId) {
				$this->assertEquals($userId, $uid);
				if ($appId === 'core') {
					$this->assertSame('timezone', $key);
					return 'Europe/Paris';
				}
				$this->assertEquals(Application::APP_ID, $appId);

				return match ($key) {
					UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS => 'false',
					UserPreferencesService::PREF_AUTO_SUBSCRIBE_REPLIED_THREADS => 'false',
					UserPreferencesService::PREF_UPLOAD_DIRECTORY => 'Documents',
					UserPreferencesService::PREF_UPLOAD_DIRECTORY_FOLDER_ID => '',
					UserPreferencesService::PREF_HIDE_EDIT_HISTORY => 'false',
					UserPreferencesService::PREF_USE_CATEGORY_UPLOAD_PATH => 'true',
					UserPreferencesService::PREF_UPLOAD_BEHAVIOR => 'configured',
					default => $default,
				};
			});

		$result = $this->service->updatePreferences($userId, $preferences);

		$this->assertIsArray($result);
		$this->assertCount(17, $result);
		$this->assertTrue($result[UserPreferencesService::PREF_NOTIFY_POST_REPLIES]);
		$this->assertSame('threads', $result[UserPreferencesService::PREF_SHOW_UNREAD_COUNTS]);
		$this->assertFalse($result[UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS]);
		$this->assertFalse($result[UserPreferencesService::PREF_AUTO_SUBSCRIBE_REPLIED_THREADS]);
		$this->assertEquals('Documents', $result[UserPreferencesService::PREF_UPLOAD_DIRECTORY]);
		$this->assertEquals('', $result[UserPreferencesService::PREF_SIGNATURE]);
		$this->assertFalse($result[UserPreferencesService::PREF_HIDE_EDIT_HISTORY]);
		$this->assertTrue($result[UserPreferencesService::PREF_USE_CATEGORY_UPLOAD_PATH]);
		$this->assertEquals('configured', $result[UserPreferencesService::PREF_UPLOAD_BEHAVIOR]);
		$this->assertEquals('Documents', $result['upload_directory_resolved_path']);
	}

	public function testUpdatePreferencesThrowsExceptionForInvalidKey(): void {
		$userId = 'user1';
		$preferences = [
			'invalid_key' => 'value',
		];

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid preference key: invalid_key');

		$this->service->updatePreferences($userId, $preferences);
	}

	public function testParseValueHandlesBooleans(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS;

		// Test 'true'
		$this->config->expects($this->once())
			->method('getUserValue')
			->with($userId, Application::APP_ID, $key, true)
			->willReturn('true');

		$result = $this->service->getPreference($userId, $key);
		$this->assertTrue($result);
	}

	public function testParseValueHandlesStrings(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_UPLOAD_DIRECTORY;

		$this->config->expects($this->once())
			->method('getUserValue')
			->with($userId, Application::APP_ID, $key, 'Forum')
			->willReturn('MyFolder');

		$result = $this->service->getPreference($userId, $key);
		$this->assertEquals('MyFolder', $result);
	}

	public function testStringifyValueHandlesBooleans(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_AUTO_SUBSCRIBE_CREATED_THREADS;

		// Test true
		$this->config->expects($this->once())
			->method('setUserValue')
			->with($userId, Application::APP_ID, $key, 'true');

		$this->service->setPreference($userId, $key, true);
	}

	public function testStringifyValueHandlesStrings(): void {
		$userId = 'user1';
		$key = UserPreferencesService::PREF_UPLOAD_DIRECTORY;

		$this->config->expects($this->once())
			->method('setUserValue')
			->with($userId, Application::APP_ID, $key, 'Documents');

		$this->service->setPreference($userId, $key, 'Documents');
	}

	public function testSetPreferenceAcceptsAllowedUnreadCountsValue(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('user1', Application::APP_ID, UserPreferencesService::PREF_SHOW_UNREAD_COUNTS, 'off');

		$this->service->setPreference('user1', UserPreferencesService::PREF_SHOW_UNREAD_COUNTS, 'off');
	}

	public function testSetPreferenceRejectsUnknownUnreadCountsValue(): void {
		$this->config->expects($this->never())->method('setUserValue');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->setPreference('user1', UserPreferencesService::PREF_SHOW_UNREAD_COUNTS, 'posts');
	}

	public function testUpdatePreferencesRejectsUnknownValueBeforeWritingAnything(): void {
		$this->config->expects($this->never())->method('setUserValue');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->updatePreferences('user1', [
			UserPreferencesService::PREF_HIDE_EDIT_HISTORY => true,
			UserPreferencesService::PREF_SHOW_UNREAD_COUNTS => true,
		]);
	}

	/**
	 * @param array<string, string> $stored
	 */
	private function storeUserValues(array $stored): void {
		$this->config->method('getUserValue')
			->willReturnCallback(fn ($uid, $appId, $key, $default) => $stored[$key] ?? $default);
	}

	public function testNotifyFrequencyFollowsAdministrationDefaultWhenUnset(): void {
		$admin = $this->createMock(AdminSettingsService::class);
		$admin->method('getSetting')->willReturn(UserPreferencesService::FREQUENCY_WEEKLY);
		$service = new UserPreferencesService($this->config, $this->forumUserMapper, $this->rootFolder, $admin, $this->userEventMapper, $this->timeFactory, $this->logger);
		$this->storeUserValues([]);

		$this->assertSame('weekly', $service->getPreference('user1', UserPreferencesService::PREF_NOTIFY_FREQUENCY));
	}

	public function testTimezoneComesFromTheAccount(): void {
		$this->config->method('getUserValue')
			->with('user1', 'core', 'timezone', '')
			->willReturn('Asia/Jerusalem');

		$this->assertSame('Asia/Jerusalem', $this->service->getTimezone('user1')->getName());
	}

	public function testTimezoneFallsBackToServerWhenAccountHasNone(): void {
		$this->config->method('getUserValue')->willReturn('');

		$this->assertSame(date_default_timezone_get(), $this->service->getTimezone('user1')->getName());
	}

	public function testNotifyFrequencyPrefersAccountChoice(): void {
		$this->storeUserValues([UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'daily']);

		$this->assertSame('daily', $this->service->getPreference('user1', UserPreferencesService::PREF_NOTIFY_FREQUENCY));
	}

	public function testSwitchingToDigestRestartsClockWithoutDroppingPending(): void {
		$this->storeUserValues([]);
		$written = [];
		$this->config->method('setUserValue')
			->willReturnCallback(function ($uid, $appId, $key, $value) use (&$written) {
				$written[$key] = $value;
			});
		$this->userEventMapper->expects($this->never())->method('markPendingNotified');

		$this->service->setPreference('user1', UserPreferencesService::PREF_NOTIFY_FREQUENCY, 'daily');

		$this->assertSame('daily', $written[UserPreferencesService::PREF_NOTIFY_FREQUENCY]);
		$this->assertSame('1700000000', $written[UserPreferencesService::CONFIG_LAST_DIGEST_AT]);
	}

	public function testSwitchingToInstantDropsPendingEvents(): void {
		$this->storeUserValues([UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'weekly']);
		$this->userEventMapper->expects($this->once())
			->method('markPendingNotified')
			->with('user1', 1700000000);

		$this->service->setPreference('user1', UserPreferencesService::PREF_NOTIFY_FREQUENCY, 'instant');
	}

	public function testKeepingTheSameFrequencyLeavesTheClockAlone(): void {
		$this->storeUserValues([UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'daily']);
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('user1', Application::APP_ID, UserPreferencesService::PREF_NOTIFY_FREQUENCY, 'daily');
		$this->userEventMapper->expects($this->never())->method('markPendingNotified');

		$this->service->setPreference('user1', UserPreferencesService::PREF_NOTIFY_FREQUENCY, 'daily');
	}

	public function testRejectsUnknownNotifyFrequency(): void {
		$this->config->expects($this->never())->method('setUserValue');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->setPreference('user1', UserPreferencesService::PREF_NOTIFY_FREQUENCY, 'hourly');
	}

	public function testStoresDigestHourFromNumericString(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('user1', Application::APP_ID, UserPreferencesService::PREF_DIGEST_HOUR, '18');

		$this->service->setPreference('user1', UserPreferencesService::PREF_DIGEST_HOUR, '18');
	}

	/**
	 * @return array<string, array{string, mixed}>
	 */
	public static function outOfRangeProvider(): array {
		return [
			'hour 24' => [UserPreferencesService::PREF_DIGEST_HOUR, 24],
			'negative hour' => [UserPreferencesService::PREF_DIGEST_HOUR, -1],
			'weekday 0' => [UserPreferencesService::PREF_DIGEST_WEEKDAY, 0],
			'weekday 8' => [UserPreferencesService::PREF_DIGEST_WEEKDAY, 8],
			'non-numeric hour' => [UserPreferencesService::PREF_DIGEST_HOUR, 'noon'],
			'fractional hour' => [UserPreferencesService::PREF_DIGEST_HOUR, 8.5],
		];
	}

	/**
	 * @dataProvider outOfRangeProvider
	 */
	public function testRejectsOutOfRangeDigestSchedule(string $key, mixed $value): void {
		$this->config->expects($this->never())->method('setUserValue');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->setPreference('user1', $key, $value);
	}
}
