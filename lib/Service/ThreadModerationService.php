<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Service;

use OCA\Forum\Db\CategoryMapper;
use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadBanMapper;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Db\ThreadModeratorMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserManager;

/**
 * Thread owner moderation: what a thread's owner and the co-moderators they
 * pick may do in that thread.
 *
 * Category moderators can always moderate every thread in their categories.
 * Where thread owner moderation is enabled (per category, falling back to the
 * forum-wide setting), the owner and co-moderators can also lock the thread,
 * delete replies in it and ban people from replying. Only the owner (or a
 * category moderator) can pick co-moderators and hand the thread to someone
 * else.
 */
class ThreadModerationService {
	public function __construct(
		private ThreadMapper $threadMapper,
		private CategoryMapper $categoryMapper,
		private ThreadModeratorMapper $threadModeratorMapper,
		private ThreadBanMapper $threadBanMapper,
		private PermissionService $permissionService,
		private AdminSettingsService $adminSettingsService,
		private UserService $userService,
		private IUserManager $userManager,
	) {
	}

	public function isOwnerModerationEnabled(Thread $thread): bool {
		try {
			$category = $this->categoryMapper->find($thread->getCategoryId());
		} catch (DoesNotExistException $e) {
			$category = null;
		}
		return $this->adminSettingsService->isThreadOwnerModerationEnabled($category);
	}

	public function isCategoryModerator(?string $userId, Thread $thread): bool {
		if ($userId === null || GuestService::isGuestAuthor($userId)) {
			return false;
		}
		return $this->permissionService->hasCategoryPermission($userId, $thread->getCategoryId(), 'canModerate');
	}

	public function isOwner(?string $userId, Thread $thread): bool {
		return $userId !== null && $thread->getEffectiveOwnerId() === $userId;
	}

	public function isCoModerator(?string $userId, Thread $thread): bool {
		return $userId !== null && $this->threadModeratorMapper->isModerator($thread->getId(), $userId);
	}

	public function isBanned(?string $authorId, Thread $thread): bool {
		return $authorId !== null && $this->threadBanMapper->isBanned($thread->getId(), $authorId);
	}

	/**
	 * Whether someone can lock the thread, delete replies in it and ban people
	 * from it
	 */
	public function canModerate(?string $userId, Thread $thread): bool {
		return $this->getViewerPermissions($userId, $thread)['canModerate'];
	}

	/**
	 * Whether someone can pick the thread's co-moderators and hand it to
	 * someone else
	 */
	public function canManage(?string $userId, Thread $thread): bool {
		return $this->getViewerPermissions($userId, $thread)['canManage'];
	}

	/**
	 * What the viewer may do in the thread
	 *
	 * @return array{canModerate: bool, canManage: bool, isOwner: bool, isCoModerator: bool, isBanned: bool, ownerModerationEnabled: bool}
	 */
	public function getViewerPermissions(?string $userId, Thread $thread): array {
		$enabled = $this->isOwnerModerationEnabled($thread);
		$isCategoryModerator = $this->isCategoryModerator($userId, $thread);
		$isOwner = $this->isOwner($userId, $thread);
		$isCoModerator = $this->isCoModerator($userId, $thread);
		$isBanned = $this->isBanned($userId, $thread);

		$ownerActive = $enabled && !$isBanned && $userId !== null && !GuestService::isGuestAuthor($userId);

		return [
			'canModerate' => $isCategoryModerator || ($ownerActive && ($isOwner || $isCoModerator)),
			'canManage' => $isCategoryModerator || ($ownerActive && $isOwner),
			'isOwner' => $isOwner,
			'isCoModerator' => $isCoModerator,
			'isBanned' => $isBanned,
			'ownerModerationEnabled' => $enabled,
		];
	}

	/**
	 * The thread's owner, co-moderators and banned people
	 *
	 * @return array{owner: array<string, mixed>, moderators: list<array<string, mixed>>, bans: list<array<string, mixed>>}
	 */
	public function getModerationState(Thread $thread): array {
		$moderators = $this->threadModeratorMapper->findByThread($thread->getId());
		$bans = $this->threadBanMapper->findByThread($thread->getId());

		$userIds = [$thread->getEffectiveOwnerId()];
		foreach ($moderators as $moderator) {
			$userIds[] = $moderator->getUserId();
		}
		foreach ($bans as $ban) {
			$userIds[] = $ban->getUserId();
		}
		$users = $this->userService->enrichMultipleUsers(array_values(array_unique($userIds)));

		return [
			'owner' => $users[$thread->getEffectiveOwnerId()] ?? $this->userService->enrichUserData($thread->getEffectiveOwnerId()),
			'moderators' => array_map(fn ($m) => [
				'user' => $users[$m->getUserId()] ?? null,
				'userId' => $m->getUserId(),
				'addedBy' => $m->getAddedBy(),
				'createdAt' => $m->getCreatedAt(),
			], $moderators),
			'bans' => array_map(fn ($b) => [
				'user' => $users[$b->getUserId()] ?? null,
				'userId' => $b->getUserId(),
				'bannedBy' => $b->getBannedBy(),
				'createdAt' => $b->getCreatedAt(),
			], $bans),
		];
	}

	/**
	 * @throws \InvalidArgumentException When the account cannot be a co-moderator
	 */
	public function addModerator(Thread $thread, string $userId, string $actorId): void {
		$this->assertAccountExists($userId);
		if ($this->isOwner($userId, $thread)) {
			throw new \InvalidArgumentException('The thread owner already moderates this thread');
		}
		if ($this->isBanned($userId, $thread)) {
			throw new \InvalidArgumentException('Banned people cannot moderate this thread');
		}
		$this->threadModeratorMapper->add($thread->getId(), $userId, $actorId);
	}

	public function removeModerator(Thread $thread, string $userId): void {
		$this->threadModeratorMapper->remove($thread->getId(), $userId);
	}

	/**
	 * Ban someone from replying in the thread. A banned co-moderator stops
	 * being one.
	 *
	 * @throws \InvalidArgumentException When the person cannot be banned by the actor
	 */
	public function ban(Thread $thread, string $userId, string $actorId): void {
		if (!GuestService::isGuestAuthor($userId)) {
			$this->assertAccountExists($userId);
		}
		if ($userId === $actorId) {
			throw new \InvalidArgumentException('You cannot ban yourself');
		}
		if ($this->isOwner($userId, $thread)) {
			throw new \InvalidArgumentException('The thread owner cannot be banned');
		}
		if ($this->isCategoryModerator($userId, $thread)) {
			throw new \InvalidArgumentException('Category moderators cannot be banned from threads');
		}
		if ($this->isCoModerator($userId, $thread)) {
			if (!$this->canManage($actorId, $thread)) {
				throw new \InvalidArgumentException('Only the thread owner can ban a co-moderator');
			}
			$this->threadModeratorMapper->remove($thread->getId(), $userId);
		}
		$this->threadBanMapper->ban($thread->getId(), $userId, $actorId);
	}

	public function unban(Thread $thread, string $userId): void {
		$this->threadBanMapper->unban($thread->getId(), $userId);
	}

	/**
	 * Hand the thread to someone else. The new owner stops being a
	 * co-moderator, since owning the thread covers it.
	 *
	 * @throws \InvalidArgumentException When the account cannot own the thread
	 */
	public function transferOwnership(Thread $thread, string $newOwnerId): Thread {
		$this->assertAccountExists($newOwnerId);
		if ($this->isOwner($newOwnerId, $thread)) {
			throw new \InvalidArgumentException('This account already owns the thread');
		}
		if ($this->isBanned($newOwnerId, $thread)) {
			throw new \InvalidArgumentException('Banned people cannot own this thread');
		}
		if (!$this->permissionService->hasCategoryPermission($newOwnerId, $thread->getCategoryId(), 'canView')) {
			throw new \InvalidArgumentException('This account cannot view the thread');
		}

		$this->threadModeratorMapper->remove($thread->getId(), $newOwnerId);
		// The author owns the thread without a stored owner
		$thread->setOwnerId($newOwnerId === $thread->getAuthorId() ? null : $newOwnerId);
		$thread->setUpdatedAt(time());
		return $this->threadMapper->update($thread);
	}

	public function deleteByThreadId(int $threadId): void {
		$this->threadModeratorMapper->deleteByThreadId($threadId);
		$this->threadBanMapper->deleteByThreadId($threadId);
	}

	private function assertAccountExists(string $userId): void {
		if (GuestService::isGuestAuthor($userId) || !$this->userManager->userExists($userId)) {
			throw new \InvalidArgumentException('Account not found');
		}
	}
}
