<?php

declare(strict_types=1);

namespace OCA\Forum\Tests\Listener;

use OCA\Forum\Db\ForumUserMapper;
use OCA\Forum\Db\Role;
use OCA\Forum\Db\RoleMapper;
use OCA\Forum\Listener\UserEventListener;
use OCA\Forum\Service\AdminSettingsService;
use OCA\Forum\Service\StatsService;
use OCA\Forum\Service\UserRoleService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\User\Events\UserCreatedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UserEventListenerTest extends TestCase {
	private UserEventListener $listener;
	/** @var ForumUserMapper&MockObject */
	private ForumUserMapper $forumUserMapper;
	/** @var StatsService&MockObject */
	private StatsService $statsService;
	/** @var UserRoleService&MockObject */
	private UserRoleService $userRoleService;
	/** @var RoleMapper&MockObject */
	private RoleMapper $roleMapper;
	/** @var AdminSettingsService&MockObject */
	private AdminSettingsService $settingsService;
	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->forumUserMapper = $this->createMock(ForumUserMapper::class);
		$this->statsService = $this->createMock(StatsService::class);
		$this->userRoleService = $this->createMock(UserRoleService::class);
		$this->roleMapper = $this->createMock(RoleMapper::class);
		$this->settingsService = $this->createMock(AdminSettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->listener = new UserEventListener(
			$this->forumUserMapper,
			$this->statsService,
			$this->userRoleService,
			$this->roleMapper,
			$this->settingsService,
			$this->logger,
		);
	}

	private function createEvent(string $userId): UserCreatedEvent {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		return new UserCreatedEvent($user, 'password');
	}

	public function testNewUserBeforeSetupLogsNoError(): void {
		$this->roleMapper->method('findDefaultRole')
			->willThrowException(new DoesNotExistException(''));
		$this->settingsService->method('getSetting')
			->with(AdminSettingsService::SETTING_IS_INITIALIZED)
			->willReturn(false);

		$this->logger->expects($this->never())->method('error');
		$this->logger->expects($this->once())->method('debug');
		$this->userRoleService->expects($this->never())->method('assignRole');

		$this->listener->handle($this->createEvent('alice'));
	}

	public function testNewUserWithMissingDefaultRoleLogsErrorAfterSetup(): void {
		$this->roleMapper->method('findDefaultRole')
			->willThrowException(new DoesNotExistException(''));
		$this->settingsService->method('getSetting')
			->with(AdminSettingsService::SETTING_IS_INITIALIZED)
			->willReturn(true);

		$this->logger->expects($this->once())
			->method('error')
			->with($this->stringContains('Default role not found'));
		$this->userRoleService->expects($this->never())->method('assignRole');

		$this->listener->handle($this->createEvent('alice'));
	}

	public function testNewUserGetsDefaultRole(): void {
		$role = new Role();
		$role->setId(3);
		$this->roleMapper->method('findDefaultRole')
			->willReturn($role);

		$this->userRoleService->expects($this->once())
			->method('assignRole')
			->with('alice', 3, true);
		$this->logger->expects($this->never())->method('error');

		$this->listener->handle($this->createEvent('alice'));
	}
}
