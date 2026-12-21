<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Tests\Service;

use OCA\Forum\Db\Category;
use OCA\Forum\Db\CategoryMapper;
use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadBanMapper;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Db\ThreadModeratorMapper;
use OCA\Forum\Service\AdminSettingsService;
use OCA\Forum\Service\PermissionService;
use OCA\Forum\Service\ThreadModerationService;
use OCA\Forum\Service\UserService;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ThreadModerationServiceTest extends TestCase {
	private ThreadModerationService $service;
	/** @var ThreadMapper&MockObject */
	private ThreadMapper $threadMapper;
	/** @var CategoryMapper&MockObject */
	private CategoryMapper $categoryMapper;
	/** @var ThreadModeratorMapper&MockObject */
	private ThreadModeratorMapper $moderatorMapper;
	/** @var ThreadBanMapper&MockObject */
	private ThreadBanMapper $banMapper;
	/** @var PermissionService&MockObject */
	private PermissionService $permissionService;
	/** @var AdminSettingsService&MockObject */
	private AdminSettingsService $adminSettingsService;
	/** @var IUserManager&MockObject */
	private IUserManager $userManager;

	/** @var list<string> */
	private array $categoryModerators = [];
	/** @var list<string> */
	private array $coModerators = [];
	/** @var list<string> */
	private array $banned = [];

	protected function setUp(): void {
		$this->threadMapper = $this->createMock(ThreadMapper::class);
		$this->categoryMapper = $this->createMock(CategoryMapper::class);
		$this->moderatorMapper = $this->createMock(ThreadModeratorMapper::class);
		$this->banMapper = $this->createMock(ThreadBanMapper::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->adminSettingsService = $this->createMock(AdminSettingsService::class);
		$this->userManager = $this->createMock(IUserManager::class);

		$this->categoryMapper->method('find')->willReturn(new Category());
		$this->permissionService->method('hasCategoryPermission')
			->willReturnCallback(fn (?string $userId, int $categoryId, string $permission)
				=> $permission === 'canView' || in_array($userId, $this->categoryModerators, true));
		$this->moderatorMapper->method('isModerator')
			->willReturnCallback(fn (int $threadId, string $userId) => in_array($userId, $this->coModerators, true));
		$this->banMapper->method('isBanned')
			->willReturnCallback(fn (int $threadId, string $userId) => in_array($userId, $this->banned, true));
		$this->userManager->method('userExists')->willReturn(true);

		$this->service = new ThreadModerationService(
			$this->threadMapper,
			$this->categoryMapper,
			$this->moderatorMapper,
			$this->banMapper,
			$this->permissionService,
			$this->adminSettingsService,
			$this->createMock(UserService::class),
			$this->userManager,
		);
	}

	private function thread(?string $ownerId = null): Thread {
		$thread = new Thread();
		$thread->setId(1);
		$thread->setCategoryId(2);
		$thread->setAuthorId('author');
		$thread->setOwnerId($ownerId);
		return $thread;
	}

	private function enableOwnerModeration(bool $enabled): void {
		$this->adminSettingsService->method('isThreadOwnerModerationEnabled')->willReturn($enabled);
	}

	public function testOwnerCannotModerateWhenDisabled(): void {
		$this->enableOwnerModeration(false);
		$permissions = $this->service->getViewerPermissions('author', $this->thread());

		$this->assertTrue($permissions['isOwner']);
		$this->assertFalse($permissions['canModerate']);
		$this->assertFalse($permissions['canManage']);
	}

	public function testOwnerModeratesAndManagesWhenEnabled(): void {
		$this->enableOwnerModeration(true);
		$permissions = $this->service->getViewerPermissions('author', $this->thread());

		$this->assertTrue($permissions['canModerate']);
		$this->assertTrue($permissions['canManage']);
	}

	public function testCoModeratorModeratesButDoesNotManage(): void {
		$this->enableOwnerModeration(true);
		$this->coModerators = ['helper'];
		$permissions = $this->service->getViewerPermissions('helper', $this->thread());

		$this->assertTrue($permissions['canModerate']);
		$this->assertFalse($permissions['canManage']);
	}

	public function testCategoryModeratorModeratesWhenDisabled(): void {
		$this->enableOwnerModeration(false);
		$this->categoryModerators = ['mod'];
		$permissions = $this->service->getViewerPermissions('mod', $this->thread());

		$this->assertTrue($permissions['canModerate']);
		$this->assertTrue($permissions['canManage']);
	}

	public function testTransferredOwnerReplacesAuthor(): void {
		$this->enableOwnerModeration(true);
		$thread = $this->thread('heir');

		$this->assertTrue($this->service->canManage('heir', $thread));
		$this->assertFalse($this->service->canModerate('author', $thread));
	}

	public function testGuestsNeverModerate(): void {
		$this->enableOwnerModeration(true);
		$this->assertFalse($this->service->canModerate(null, $this->thread()));
	}

	public function testBanRejectsOwner(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service->ban($this->thread(), 'author', 'mod');
	}

	public function testBanRejectsCategoryModerator(): void {
		$this->categoryModerators = ['mod'];
		$this->expectException(\InvalidArgumentException::class);
		$this->service->ban($this->thread(), 'mod', 'author');
	}

	public function testBanRejectsSelf(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service->ban($this->thread(), 'helper', 'helper');
	}

	public function testCoModeratorCannotBanAnotherCoModerator(): void {
		$this->enableOwnerModeration(true);
		$this->coModerators = ['helper', 'other'];
		$this->banMapper->expects($this->never())->method('ban');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->ban($this->thread(), 'other', 'helper');
	}

	public function testOwnerBanningCoModeratorRemovesThem(): void {
		$this->enableOwnerModeration(true);
		$this->coModerators = ['helper'];
		$this->moderatorMapper->expects($this->once())->method('remove')->with(1, 'helper');
		$this->banMapper->expects($this->once())->method('ban')->with(1, 'helper', 'author');

		$this->service->ban($this->thread(), 'helper', 'author');
	}

	public function testBanAcceptsGuestAuthors(): void {
		$this->banMapper->expects($this->once())->method('ban')->with(1, 'guest:abc', 'author');
		$this->service->ban($this->thread(), 'guest:abc', 'author');
	}

	public function testAddModeratorRejectsBannedAccount(): void {
		$this->banned = ['troll'];
		$this->expectException(\InvalidArgumentException::class);
		$this->service->addModerator($this->thread(), 'troll', 'author');
	}

	public function testAddModeratorRejectsOwner(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service->addModerator($this->thread(), 'author', 'mod');
	}

	public function testTransferOwnershipStoresNewOwnerAndDropsTheirCoModeration(): void {
		$this->moderatorMapper->expects($this->once())->method('remove')->with(1, 'heir');
		$this->threadMapper->expects($this->once())->method('update')->willReturnArgument(0);

		$updated = $this->service->transferOwnership($this->thread(), 'heir');

		$this->assertSame('heir', $updated->getOwnerId());
		$this->assertSame('heir', $updated->getEffectiveOwnerId());
		$this->assertSame('author', $updated->getAuthorId());
	}

	public function testTransferOwnershipBackToAuthorClearsOwner(): void {
		$this->threadMapper->method('update')->willReturnArgument(0);

		$updated = $this->service->transferOwnership($this->thread('heir'), 'author');

		$this->assertNull($updated->getOwnerId());
		$this->assertSame('author', $updated->getEffectiveOwnerId());
	}

	public function testTransferOwnershipRejectsBannedAccount(): void {
		$this->banned = ['troll'];
		$this->expectException(\InvalidArgumentException::class);
		$this->service->transferOwnership($this->thread(), 'troll');
	}
}
