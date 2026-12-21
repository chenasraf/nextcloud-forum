<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Controller;

use OCA\Forum\Attribute\RequirePermission;
use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Service\ThreadEnrichmentService;
use OCA\Forum\Service\ThreadModerationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * A thread's owner, co-moderators and bans
 */
class ThreadModerationController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private ThreadMapper $threadMapper,
		private ThreadModerationService $threadModerationService,
		private ThreadEnrichmentService $threadEnrichmentService,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Get a thread's owner, co-moderators and banned people
	 *
	 * @param int $id Thread ID
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Moderation state returned
	 */
	#[NoAdminRequired]
	#[RequirePermission('canView', resourceType: 'category', resourceIdFromThreadId: 'id')]
	#[ApiRoute(verb: 'GET', url: '/api/threads/{id}/moderation')]
	public function show(int $id): DataResponse {
		return $this->withThread($id, false, function (Thread $thread) {
			return new DataResponse($this->buildState($thread));
		});
	}

	/**
	 * Add a co-moderator to a thread
	 *
	 * @param int $id Thread ID
	 * @param string $userId Account to add
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Co-moderator added
	 */
	#[NoAdminRequired]
	#[RequirePermission('canView', resourceType: 'category', resourceIdFromThreadId: 'id')]
	#[ApiRoute(verb: 'POST', url: '/api/threads/{id}/moderators')]
	public function addModerator(int $id, string $userId): DataResponse {
		return $this->withThread($id, true, function (Thread $thread, string $actorId) use ($userId) {
			$this->threadModerationService->addModerator($thread, $userId, $actorId);
			return new DataResponse($this->buildState($thread));
		});
	}

	/**
	 * Remove a co-moderator from a thread
	 *
	 * Co-moderators can remove themselves.
	 *
	 * @param int $id Thread ID
	 * @param string $userId Account to remove
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Co-moderator removed
	 */
	#[NoAdminRequired]
	#[RequirePermission('canView', resourceType: 'category', resourceIdFromThreadId: 'id')]
	#[ApiRoute(verb: 'DELETE', url: '/api/threads/{id}/moderators/{userId}')]
	public function removeModerator(int $id, string $userId): DataResponse {
		$currentUserId = $this->userSession->getUser()?->getUID();
		$stepsDown = $currentUserId !== null && $currentUserId === $userId;
		return $this->withThread($id, $stepsDown ? null : true, function (Thread $thread) use ($userId) {
			$this->threadModerationService->removeModerator($thread, $userId);
			return new DataResponse($this->buildState($thread));
		});
	}

	/**
	 * Ban someone from replying in a thread
	 *
	 * @param int $id Thread ID
	 * @param string $userId Account or guest author ID to ban
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Banned
	 */
	#[NoAdminRequired]
	#[RequirePermission('canView', resourceType: 'category', resourceIdFromThreadId: 'id')]
	#[ApiRoute(verb: 'POST', url: '/api/threads/{id}/bans')]
	public function ban(int $id, string $userId): DataResponse {
		return $this->withThread($id, false, function (Thread $thread, string $actorId) use ($userId) {
			$this->threadModerationService->ban($thread, $userId, $actorId);
			return new DataResponse($this->buildState($thread));
		});
	}

	/**
	 * Lift someone's ban from a thread
	 *
	 * @param int $id Thread ID
	 * @param string $userId Account or guest author ID to unban
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Ban lifted
	 */
	#[NoAdminRequired]
	#[RequirePermission('canView', resourceType: 'category', resourceIdFromThreadId: 'id')]
	#[ApiRoute(verb: 'DELETE', url: '/api/threads/{id}/bans/{userId}')]
	public function unban(int $id, string $userId): DataResponse {
		return $this->withThread($id, false, function (Thread $thread) use ($userId) {
			$this->threadModerationService->unban($thread, $userId);
			return new DataResponse($this->buildState($thread));
		});
	}

	/**
	 * Hand a thread to another account
	 *
	 * @param int $id Thread ID
	 * @param string $userId Account that becomes the owner
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Ownership transferred
	 */
	#[NoAdminRequired]
	#[RequirePermission('canView', resourceType: 'category', resourceIdFromThreadId: 'id')]
	#[ApiRoute(verb: 'PUT', url: '/api/threads/{id}/owner')]
	public function transferOwnership(int $id, string $userId): DataResponse {
		return $this->withThread($id, true, function (Thread $thread) use ($userId) {
			$updated = $this->threadModerationService->transferOwnership($thread, $userId);
			return new DataResponse($this->buildState($updated));
		});
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildState(Thread $thread): array {
		$userId = $this->userSession->getUser()?->getUID();
		return array_merge($this->threadModerationService->getModerationState($thread), [
			'thread' => $this->threadEnrichmentService->enrichThread($thread),
			'viewerPermissions' => $this->threadModerationService->getViewerPermissions($userId, $thread),
		]);
	}

	/**
	 * Run an action on a thread the current user may moderate (false), manage
	 * (true), or act on without either (null)
	 *
	 * @param callable(Thread, string): DataResponse $action
	 */
	private function withThread(int $id, ?bool $requireManage, callable $action): DataResponse {
		try {
			$userId = $this->userSession->getUser()?->getUID();
			if ($userId === null) {
				return new DataResponse(['error' => 'User not authenticated'], Http::STATUS_UNAUTHORIZED);
			}

			$thread = $this->threadMapper->find($id);
			$allowed = match ($requireManage) {
				null => true,
				true => $this->threadModerationService->canManage($userId, $thread),
				false => $this->threadModerationService->canModerate($userId, $thread),
			};
			if (!$allowed) {
				$error = $requireManage
					? 'Only the thread owner can manage co-moderators and ownership'
					: 'You do not have permission to moderate this thread';
				return new DataResponse(['error' => $error], Http::STATUS_FORBIDDEN);
			}

			return $action($thread, $userId);
		} catch (DoesNotExistException $e) {
			return new DataResponse(['error' => 'Thread not found'], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Exception $e) {
			$this->logger->error('Error moderating thread: ' . $e->getMessage());
			return new DataResponse(['error' => 'Failed to moderate thread'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
