<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Controller;

use OCA\Forum\Attribute\RequirePermission;
use OCA\Forum\Db\CategoryMapper;
use OCA\Forum\Db\ForumUserMapper;
use OCA\Forum\Db\PostMapper;
use OCA\Forum\Db\RoleMapper;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Service\AdminSettingsService;
use OCA\Forum\Service\GuestService;
use OCA\Forum\Service\UserRoleService;
use OCA\Forum\Service\UserService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class AdminController extends OCSController {

	public function __construct(
		string $appName,
		IRequest $request,
		private ForumUserMapper $forumUserMapper,
		private UserService $userService,
		private ThreadMapper $threadMapper,
		private PostMapper $postMapper,
		private CategoryMapper $categoryMapper,
		private RoleMapper $roleMapper,
		private UserRoleService $userRoleService,
		private IUserManager $userManager,
		private IUserSession $userSession,
		private AdminSettingsService $settingsService,
		private GuestService $guestService,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Get dashboard statistics
	 *
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Dashboard stats returned
	 */
	#[NoAdminRequired]
	#[RequirePermission('canAccessAdminTools')]
	#[ApiRoute(verb: 'GET', url: '/api/admin/dashboard')]
	public function dashboard(): DataResponse {
		try {
			$user = $this->userSession->getUser();
			if (!$user) {
				return new DataResponse(['error' => 'User not authenticated'], Http::STATUS_UNAUTHORIZED);
			}

			// Get total counts
			$totalUsers = $this->forumUserMapper->countAll();
			$totalThreads = $this->threadMapper->countAll();
			$totalPosts = $this->postMapper->countAll();
			$totalCategories = $this->categoryMapper->countAll();

			// Get recent activity (last 7 days)
			$weekAgo = time() - (7 * 24 * 60 * 60);
			$recentUsers = $this->forumUserMapper->countSince($weekAgo);
			$recentThreads = $this->threadMapper->countSince($weekAgo);
			$recentPosts = $this->postMapper->countSince($weekAgo);

			// Get top contributors (users with most posts)
			$topContributorsAllTime = $this->forumUserMapper->getTopContributors(5);
			$topContributorsRecent = $this->forumUserMapper->getTopContributorsSince($weekAgo, 5);

			// Enrich contributors with display names
			$allContributorIds = array_unique(array_merge(
				array_map(fn ($c) => $c['userId'], $topContributorsAllTime),
				array_map(fn ($c) => $c['userId'], $topContributorsRecent),
			));
			$enrichedUsers = $this->userService->enrichMultipleUsers($allContributorIds);

			/**
			 * @param array<array{userId: string, postCount: int, threadCount: int}> $contributors
			 * @return list<array<string, mixed>>
			 */
			$enrichContributors = function (array $contributors) use ($enrichedUsers): array {
				return array_map(
					/**
					 * @param array{userId: string, postCount: int, threadCount: int} $c
					 * @return array<string, mixed>
					 */
					function (array $c) use ($enrichedUsers): array {
						$userData = $enrichedUsers[$c['userId']] ?? [];
						$c['displayName'] = $userData['displayName'] ?? $c['userId'];
						$c['isGuest'] = $userData['isGuest'] ?? false;
						$c['roles'] = $userData['roles'] ?? [];
						return $c;
					},
					$contributors,
				);
			};

			return new DataResponse([
				'totals' => [
					'users' => $totalUsers,
					'threads' => $totalThreads,
					'posts' => $totalPosts,
					'categories' => $totalCategories,
				],
				'recent' => [
					'users' => $recentUsers,
					'threads' => $recentThreads,
					'posts' => $recentPosts,
				],
				'topContributorsAllTime' => $enrichContributors($topContributorsAllTime),
				'topContributorsRecent' => $enrichContributors($topContributorsRecent),
			]);
		} catch (\Exception $e) {
			$this->logger->error('Error fetching dashboard stats: ' . $e->getMessage());
			return new DataResponse(['error' => 'Failed to fetch dashboard stats'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Get all forum users with their roles
	 *
	 * @return DataResponse<Http::STATUS_OK, array{users: list<array<string, mixed>>}, array{}>
	 *
	 * 200: Users list returned
	 */
	#[NoAdminRequired]
	#[RequirePermission('canManageUsers')]
	#[ApiRoute(verb: 'GET', url: '/api/admin/users')]
	public function users(): DataResponse {
		try {
			// Get all forum users indexed by userId for quick lookup
			$allForumUsers = $this->forumUserMapper->findAll();
			$forumUsersByUserId = [];
			foreach ($allForumUsers as $forumUser) {
				$forumUsersByUserId[$forumUser->getUserId()] = $forumUser;
			}

			// Collect all user IDs and emails first (the IUser is only
			// available inside this callback)
			$userIds = [];
			$emailsByUserId = [];
			$this->userManager->callForAllUsers(function ($user) use (&$userIds, &$emailsByUserId) {
				$userIds[] = $user->getUID();
				$emailsByUserId[$user->getUID()] = $this->userService->getUserEmail($user);
			});

			// Enrich all users at once for performance (includes roles)
			$enrichedUserData = $this->userService->enrichMultipleUsers($userIds);

			// Build final user list with forum user data
			$enrichedUsers = [];
			foreach ($userIds as $userId) {
				$userInfo = $enrichedUserData[$userId];
				$forumUser = $forumUsersByUserId[$userId] ?? null;

				$userData = [
					'userId' => $userId,
					'displayName' => $userInfo['displayName'],
					'email' => $emailsByUserId[$userId] ?? null,
					'postCount' => $forumUser ? $forumUser->getPostCount() : 0,
					'threadCount' => $forumUser ? $forumUser->getThreadCount() : 0,
					'createdAt' => $forumUser ? $forumUser->getCreatedAt() : 0,
					'updatedAt' => $forumUser ? $forumUser->getUpdatedAt() : 0,
					'deletedAt' => $forumUser ? $forumUser->getDeletedAt() : null,
					'isDeleted' => $userInfo['isDeleted'],
					'roles' => $userInfo['roles'],
				];

				$enrichedUsers[] = $userData;
			}

			return new DataResponse(['users' => $enrichedUsers]);
		} catch (\Exception $e) {
			$this->logger->error('Error fetching users list: ' . $e->getMessage());
			return new DataResponse(['error' => 'Failed to fetch users list'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Get general forum settings
	 *
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Settings returned
	 */
	#[NoAdminRequired]
	#[RequirePermission('canAccessAdminTools')]
	#[ApiRoute(verb: 'GET', url: '/api/admin/settings')]
	public function getSettings(): DataResponse {
		try {
			$settings = $this->settingsService->getAllSettings();
			return new DataResponse($settings);
		} catch (\Exception $e) {
			$this->logger->error('Error fetching settings: ' . $e->getMessage());
			return new DataResponse(['error' => 'Failed to fetch settings'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Update general forum settings
	 *
	 * @param string|null $title Forum title
	 * @param string|null $subtitle Forum subtitle
	 * @param bool|null $allow_guest_access Allow unauthenticated users to view forum content
	 * @param bool|null $public_edit_history Whether all users can view edit history of posts
	 * @param bool|null $allow_edit_history_user_override Whether users can hide their own edit history from others
	 * @param bool|null $enable_signatures Whether signatures are displayed on posts
	 * @param bool|null $count_subcategory_in_category_counts Whether to include subcategory threads/replies in parent category counts
	 * @param int|null $max_reply_depth How many levels replies can nest below a top-level reply (0-10, 0 disables nested replies)
	 * @param bool|null $enable_thread_summaries Whether people can summarize threads with the AI provider configured in Nextcloud
	 * @param bool|null $thread_owner_moderation Whether thread owners moderate their own threads in categories that do not set it themselves
	 * @param 'instant'|'daily'|'weekly'|null $default_notify_frequency How often forum notifications are delivered to accounts that have not chosen
	 * @return DataResponse<Http::STATUS_OK, array<string, mixed>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, array{error: string}, array{}>
	 *
	 * 200: Settings updated
	 * 400: Invalid setting value
	 */
	#[NoAdminRequired]
	#[RequirePermission('canAccessAdminTools')]
	#[ApiRoute(verb: 'PUT', url: '/api/admin/settings')]
	public function updateSettings(?string $title = null, ?string $subtitle = null, ?bool $allow_guest_access = null, ?bool $public_edit_history = null, ?bool $allow_edit_history_user_override = null, ?bool $enable_signatures = null, ?bool $count_subcategory_in_category_counts = null, ?int $max_reply_depth = null, ?bool $enable_thread_summaries = null, ?bool $thread_owner_moderation = null, ?string $default_notify_frequency = null): DataResponse {
		try {
			// Build settings array with only non-null values
			$settingsToUpdate = [];
			if ($title !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_TITLE] = $title;
			}
			if ($subtitle !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_SUBTITLE] = $subtitle;
			}
			if ($allow_guest_access !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_ALLOW_GUEST_ACCESS] = $allow_guest_access;
			}
			if ($public_edit_history !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_PUBLIC_EDIT_HISTORY] = $public_edit_history;
			}
			if ($allow_edit_history_user_override !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_ALLOW_EDIT_HISTORY_USER_OVERRIDE] = $allow_edit_history_user_override;
			}
			if ($enable_signatures !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_ENABLE_SIGNATURES] = $enable_signatures;
			}
			if ($count_subcategory_in_category_counts !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_COUNT_SUBCATEGORY_IN_CATEGORY_COUNTS] = $count_subcategory_in_category_counts;
			}
			if ($max_reply_depth !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_MAX_REPLY_DEPTH] = $max_reply_depth;
			}
			if ($enable_thread_summaries !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_ENABLE_THREAD_SUMMARIES] = $enable_thread_summaries;
			}
			if ($thread_owner_moderation !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_THREAD_OWNER_MODERATION] = $thread_owner_moderation;
			}
			if ($default_notify_frequency !== null) {
				$settingsToUpdate[AdminSettingsService::SETTING_DEFAULT_NOTIFY_FREQUENCY] = $default_notify_frequency;
			}

			// Update settings and return all settings
			$settings = $this->settingsService->updateSettings($settingsToUpdate);
			return new DataResponse($settings);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Exception $e) {
			$this->logger->error('Error updating settings: ' . $e->getMessage());
			return new DataResponse(['error' => 'Failed to update settings'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Get all available roles
	 *
	 * @return DataResponse<Http::STATUS_OK, array{roles: list<array<string, mixed>>}, array{}>
	 *
	 * 200: Roles list returned
	 */
	#[NoAdminRequired]
	#[RequirePermission('canManageUsers', orGroup: 'access')]
	#[RequirePermission('canEditRoles', orGroup: 'access')]
	#[ApiRoute(verb: 'GET', url: '/api/admin/roles')]
	public function getRoles(): DataResponse {
		try {
			$roles = $this->roleMapper->findAll();
			$rolesData = array_map(fn ($role) => [
				'id' => $role->getId(),
				'name' => $role->getName(),
				'roleType' => $role->getRoleType(),
			], $roles);
			return new DataResponse(['roles' => $rolesData]);
		} catch (\Exception $e) {
			$this->logger->error('Error fetching roles: ' . $e->getMessage());
			return new DataResponse(['error' => 'Failed to fetch roles'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Assign a role to a user
	 *
	 * @param string $userId The user ID
	 * @param int $roleId The role ID to assign
	 * @return DataResponse<Http::STATUS_OK, array{success: bool, message: string}, array{}>
	 *
	 * 200: Role assigned successfully
	 */
	#[NoAdminRequired]
	#[RequirePermission('canManageUsers')]
	#[ApiRoute(verb: 'POST', url: '/api/admin/users/{userId}/roles')]
	public function assignRole(string $userId, int $roleId): DataResponse {
		try {
			// Check if user exists
			$user = $this->userManager->get($userId);
			if ($user === null) {
				return new DataResponse([
					'success' => false,
					'message' => "User '$userId' does not exist.",
				], Http::STATUS_NOT_FOUND);
			}

			// Check if role exists
			try {
				$role = $this->roleMapper->find($roleId);
			} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
				return new DataResponse([
					'success' => false,
					'message' => "Role with ID '$roleId' does not exist.",
				], Http::STATUS_NOT_FOUND);
			}

			// Check if user already has this role
			if ($this->userRoleService->hasRole($userId, $roleId)) {
				return new DataResponse([
					'success' => true,
					'message' => "User '$userId' already has the role '{$role->getName()}'.",
				]);
			}

			// Assign the role
			$this->userRoleService->assignRole($userId, $roleId, skipIfExists: false);
			$this->logger->info("Assigned role '{$role->getName()}' to user '$userId'");

			return new DataResponse([
				'success' => true,
				'message' => "Successfully assigned role '{$role->getName()}' to user '$userId'.",
			]);
		} catch (\Exception $e) {
			$this->logger->error('Error assigning role: ' . $e->getMessage());
			return new DataResponse([
				'success' => false,
				'message' => 'Failed to assign role: ' . $e->getMessage(),
			], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Remove a role from a user
	 *
	 * @param string $userId The user ID
	 * @param int $roleId The role ID to remove
	 * @return DataResponse<Http::STATUS_OK, array{success: bool, message: string}, array{}>
	 *
	 * 200: Role removed successfully
	 */
	#[NoAdminRequired]
	#[RequirePermission('canManageUsers')]
	#[ApiRoute(verb: 'DELETE', url: '/api/admin/users/{userId}/roles/{roleId}')]
	public function removeRole(string $userId, int $roleId): DataResponse {
		try {
			// Check if user exists
			$user = $this->userManager->get($userId);
			if ($user === null) {
				return new DataResponse([
					'success' => false,
					'message' => "User '$userId' does not exist.",
				], Http::STATUS_NOT_FOUND);
			}

			// Check if role exists
			try {
				$role = $this->roleMapper->find($roleId);
			} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
				return new DataResponse([
					'success' => false,
					'message' => "Role with ID '$roleId' does not exist.",
				], Http::STATUS_NOT_FOUND);
			}

			// Remove the role
			$removed = $this->userRoleService->removeRole($userId, $roleId);
			if (!$removed) {
				return new DataResponse([
					'success' => true,
					'message' => "User '$userId' does not have the role '{$role->getName()}'.",
				]);
			}

			$this->logger->info("Removed role '{$role->getName()}' from user '$userId'");
			return new DataResponse([
				'success' => true,
				'message' => "Successfully removed role '{$role->getName()}' from user '$userId'.",
			]);
		} catch (\Exception $e) {
			$this->logger->error('Error removing role: ' . $e->getMessage());
			return new DataResponse([
				'success' => false,
				'message' => 'Failed to remove role: ' . $e->getMessage(),
			], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Reassign all posts and threads from a guest to a registered user
	 *
	 * @param string $guestAuthorId The guest author ID (format: "guest:<token>")
	 * @param string $targetUserId The target Nextcloud user ID to assign posts to
	 * @return DataResponse<Http::STATUS_OK, array{success: bool, postsReassigned: int, threadsReassigned: int}, array{}>
	 *
	 * 200: Posts reassigned successfully
	 */
	#[NoAdminRequired]
	#[RequirePermission('canManageUsers')]
	#[ApiRoute(verb: 'POST', url: '/api/admin/guests/reassign')]
	public function reassignGuestPosts(string $guestAuthorId, string $targetUserId): DataResponse {
		try {
			// Validate guest author ID format
			if (!GuestService::isGuestAuthor($guestAuthorId)) {
				return new DataResponse(['error' => 'Invalid guest author ID format'], Http::STATUS_BAD_REQUEST);
			}

			// Validate target user exists
			$targetUser = $this->userManager->get($targetUserId);
			if ($targetUser === null) {
				return new DataResponse(['error' => 'Target user does not exist'], Http::STATUS_NOT_FOUND);
			}

			// Count posts before reassignment for forum user stats
			$postCounts = $this->postMapper->countByAuthorId($guestAuthorId);

			// Reassign posts, threads, and last_reply_author_id references
			$postsReassigned = $this->postMapper->reassignAuthor($guestAuthorId, $targetUserId);
			$threadsReassigned = $this->threadMapper->reassignAuthor($guestAuthorId, $targetUserId);
			$this->threadMapper->reassignLastReplyAuthor($guestAuthorId, $targetUserId);

			// Update the target user's forum user stats
			if ($postCounts['replies'] > 0) {
				$this->forumUserMapper->incrementPostCount($targetUserId, (int)$postCounts['replies']);
			}
			if ($postCounts['threads'] > 0) {
				$this->forumUserMapper->incrementThreadCount($targetUserId, (int)$postCounts['threads']);
			}

			$this->logger->info("Reassigned {$postsReassigned} posts and {$threadsReassigned} threads from guest '{$guestAuthorId}' to user '{$targetUserId}'");

			return new DataResponse([
				'success' => true,
				'postsReassigned' => $postsReassigned,
				'threadsReassigned' => $threadsReassigned,
			]);
		} catch (\Exception $e) {
			$this->logger->error('Error reassigning guest posts: ' . $e->getMessage());
			return new DataResponse(['error' => 'Failed to reassign guest posts'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
