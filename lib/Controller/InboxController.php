<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Controller;

use OCA\Forum\Service\InboxService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The "For you" page: mentions, replies to your posts and subscribed threads with unread posts
 */
class InboxController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private InboxService $inboxService,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Get a page of the "For you" timeline, newest first
	 *
	 * @param 'all'|'mentions'|'replies'|'threads' $filter Which kind of items to list
	 * @param bool $unreadOnly Only list unread items
	 * @param int $page Page number (1-indexed)
	 * @param int $perPage Number of items per page (1-100)
	 * @return DataResponse<Http::STATUS_OK, array{items: list<array<string, mixed>>, pagination: array{page: int, perPage: int, total: int, totalPages: int}}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_INTERNAL_SERVER_ERROR, array{error: string}, array{}>
	 *
	 * 200: Timeline returned
	 * 400: Invalid filter
	 * 401: User not authenticated
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/for-you')]
	public function index(string $filter = InboxService::FILTER_ALL, bool $unreadOnly = false, int $page = 1, int $perPage = 20): DataResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => 'User not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		if (!in_array($filter, InboxService::FILTERS, true)) {
			return new DataResponse(['error' => 'Invalid filter'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$perPage = max(1, min(100, $perPage));
			return new DataResponse($this->inboxService->getTimeline($user->getUID(), $filter, $unreadOnly, $page, $perPage));
		} catch (\Exception $e) {
			$this->logger->error('Error fetching "For you" timeline: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['error' => 'Failed to fetch timeline'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Get the unread counts shown on the navigation badge and the banner
	 *
	 * @return DataResponse<Http::STATUS_OK, array{mentions: int, replies: int, threads: int, total: int, newestAt: int|null}, array{}>|DataResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_INTERNAL_SERVER_ERROR, array{error: string}, array{}>
	 *
	 * 200: Summary returned
	 * 401: User not authenticated
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/for-you/summary')]
	public function summary(): DataResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => 'User not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			return new DataResponse($this->inboxService->getSummary($user->getUID()));
		} catch (\Exception $e) {
			$this->logger->error('Error fetching "For you" summary: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['error' => 'Failed to fetch summary'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Mark every mention and reply on the "For you" page as read
	 *
	 * Subscribed threads stay unread until their posts are read.
	 *
	 * @return DataResponse<Http::STATUS_OK, array{success: bool}, array{}>|DataResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_INTERNAL_SERVER_ERROR, array{error: string}, array{}>
	 *
	 * 200: Items marked read
	 * 401: User not authenticated
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/for-you/read')]
	public function markAllRead(): DataResponse {
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => 'User not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->inboxService->markAllRead($user->getUID());
			return new DataResponse(['success' => true]);
		} catch (\Exception $e) {
			$this->logger->error('Error marking "For you" items read: ' . $e->getMessage(), ['exception' => $e]);
			return new DataResponse(['error' => 'Failed to mark items read'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
