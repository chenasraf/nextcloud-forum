<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Service;

use OCA\Forum\AppInfo\Application;
use OCA\Forum\Db\ForumUserMapper;
use OCA\Forum\Db\UserEventMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

class UserPreferencesService {
	/** Preference key for auto-subscribing to created threads */
	public const PREF_AUTO_SUBSCRIBE_CREATED_THREADS = 'auto_subscribe_created_threads';

	/** Preference key for auto-subscribing to threads when replying */
	public const PREF_AUTO_SUBSCRIBE_REPLIED_THREADS = 'auto_subscribe_replied_threads';

	/** Preference key for upload directory path (legacy, kept as a fallback label) */
	public const PREF_UPLOAD_DIRECTORY = 'upload_directory';

	/** Preference key for the upload directory's Nextcloud file ID (authoritative) */
	public const PREF_UPLOAD_DIRECTORY_FOLDER_ID = 'upload_directory_folder_id';

	/** Preference key for user signature (stored in forum_users table) */
	public const PREF_SIGNATURE = 'signature';

	/** Preference key for hiding edit history from others */
	public const PREF_HIDE_EDIT_HISTORY = 'hide_edit_history';

	/** Preference key for honouring category-specific attachment upload paths */
	public const PREF_USE_CATEGORY_UPLOAD_PATH = 'use_category_upload_path';

	/** Preference key for upload routing behavior — 'configured' or 'prompt' */
	public const PREF_UPLOAD_BEHAVIOR = 'upload_behavior';

	/** Preference key for being notified about direct replies to one's posts */
	public const PREF_NOTIFY_POST_REPLIES = 'notify_post_replies';

	/** Preference key for what the unread counters next to categories and threads count: 'off' or 'threads' */
	public const PREF_SHOW_UNREAD_COUNTS = 'show_unread_counts';

	/** Preference key for how often forum notifications are delivered: 'instant', 'daily' or 'weekly' */
	public const PREF_NOTIFY_FREQUENCY = 'notify_frequency';

	/** Preference key for the hour (0-23, in the account's timezone) a digest is released */
	public const PREF_DIGEST_HOUR = 'digest_hour';

	/** Preference key for the ISO weekday (1 = Monday … 7 = Sunday) a weekly digest is released */
	public const PREF_DIGEST_WEEKDAY = 'digest_weekday';

	/** Preference key for delivering mentions instantly even when other notifications wait for a digest */
	public const PREF_NOTIFY_MENTIONS_INSTANTLY = 'notify_mentions_instantly';

	/** Preference key for the time of the newest "For you" item the banner was hidden for */
	public const PREF_FOR_YOU_BANNER_DISMISSED_AT = 'for_you_banner_dismissed_at';

	public const FREQUENCY_INSTANT = 'instant';
	public const FREQUENCY_DAILY = 'daily';
	public const FREQUENCY_WEEKLY = 'weekly';
	public const FREQUENCIES = [self::FREQUENCY_INSTANT, self::FREQUENCY_DAILY, self::FREQUENCY_WEEKLY];

	/** Config key (not a preference) for when the account's last digest was released */
	public const CONFIG_LAST_DIGEST_AT = 'last_digest_at';

	/** @var array<string, list<string>> Allowed values for preferences restricted to a fixed set */
	private const ALLOWED_VALUES = [
		self::PREF_SHOW_UNREAD_COUNTS => ['off', 'threads'],
		self::PREF_NOTIFY_FREQUENCY => self::FREQUENCIES,
	];

	/** @var array<string, array{int, int}> Inclusive ranges for integer preferences */
	private const INT_RANGES = [
		self::PREF_DIGEST_HOUR => [0, 23],
		self::PREF_DIGEST_WEEKDAY => [1, 7],
		self::PREF_FOR_YOU_BANNER_DISMISSED_AT => [0, PHP_INT_MAX],
	];

	/** @var array<string, mixed> Default preference values */
	private const DEFAULTS = [
		self::PREF_AUTO_SUBSCRIBE_CREATED_THREADS => true,
		self::PREF_AUTO_SUBSCRIBE_REPLIED_THREADS => false,
		self::PREF_UPLOAD_DIRECTORY => 'Forum',
		self::PREF_UPLOAD_DIRECTORY_FOLDER_ID => null,
		self::PREF_SIGNATURE => '',
		self::PREF_HIDE_EDIT_HISTORY => false,
		self::PREF_USE_CATEGORY_UPLOAD_PATH => true,
		self::PREF_UPLOAD_BEHAVIOR => 'configured',
		self::PREF_NOTIFY_POST_REPLIES => true,
		self::PREF_SHOW_UNREAD_COUNTS => 'threads',
		// Resolved from the Administration default when the account has not chosen
		self::PREF_NOTIFY_FREQUENCY => null,
		self::PREF_DIGEST_HOUR => 8,
		self::PREF_DIGEST_WEEKDAY => 1,
		self::PREF_NOTIFY_MENTIONS_INSTANTLY => true,
		self::PREF_FOR_YOU_BANNER_DISMISSED_AT => 0,
	];

	/** @var array<string> List of valid preference keys */
	public const VALID_KEYS = [
		self::PREF_AUTO_SUBSCRIBE_CREATED_THREADS,
		self::PREF_AUTO_SUBSCRIBE_REPLIED_THREADS,
		self::PREF_UPLOAD_DIRECTORY,
		self::PREF_UPLOAD_DIRECTORY_FOLDER_ID,
		self::PREF_SIGNATURE,
		self::PREF_HIDE_EDIT_HISTORY,
		self::PREF_USE_CATEGORY_UPLOAD_PATH,
		self::PREF_UPLOAD_BEHAVIOR,
		self::PREF_NOTIFY_POST_REPLIES,
		self::PREF_SHOW_UNREAD_COUNTS,
		self::PREF_NOTIFY_FREQUENCY,
		self::PREF_DIGEST_HOUR,
		self::PREF_DIGEST_WEEKDAY,
		self::PREF_NOTIFY_MENTIONS_INSTANTLY,
		self::PREF_FOR_YOU_BANNER_DISMISSED_AT,
	];

	/** @var array<string> Keys stored in forum_users table instead of config */
	private const FORUM_USER_KEYS = [
		self::PREF_SIGNATURE,
	];

	public function __construct(
		private IConfig $config,
		private ForumUserMapper $forumUserMapper,
		private IRootFolder $rootFolder,
		private AdminSettingsService $adminSettingsService,
		private UserEventMapper $userEventMapper,
		private ITimeFactory $timeFactory,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Get all user preferences
	 *
	 * @param string $userId The user ID
	 * @return array<string, mixed> All user preferences
	 */
	public function getAllPreferences(string $userId): array {
		$preferences = [];

		foreach (self::VALID_KEYS as $key) {
			$preferences[$key] = $this->getPreference($userId, $key);
		}

		// Derived field: resolve the upload directory's file ID against the
		// requesting user's folder so each user gets their own path. Falls
		// back to the legacy string path when no ID is set or the ID is not
		// accessible to this user. Read-only — not writable via PUT.
		$preferences['upload_directory_resolved_path'] = $this->resolveUploadDirectory(
			$userId,
			$preferences[self::PREF_UPLOAD_DIRECTORY_FOLDER_ID] ?? null,
			(string)($preferences[self::PREF_UPLOAD_DIRECTORY] ?? self::DEFAULTS[self::PREF_UPLOAD_DIRECTORY]),
		);

		// Derived field: the timezone digest times are in. Read-only.
		$preferences['digest_timezone'] = $this->getTimezone($userId)->getName();

		return $preferences;
	}

	/**
	 * Resolve the active upload-directory path for the given user.
	 *
	 * Preference order:
	 *   1. If a folder file ID is stored and accessible to the user, use the
	 *      relative path of that node in the user's folder.
	 *   2. Otherwise (no ID, lookup fails, or no access), fall back to the
	 *      legacy `upload_directory` string value — which always exists with
	 *      a sensible default of 'Forum'.
	 */
	public function resolveUploadDirectory(string $userId, mixed $folderId, string $fallback): string {
		if ($folderId !== null && $folderId !== '' && (is_int($folderId) || ctype_digit((string)$folderId))) {
			try {
				$userFolder = $this->rootFolder->getUserFolder($userId);
				$nodes = $userFolder->getById((int)$folderId);
				if (!empty($nodes)) {
					$relPath = $userFolder->getRelativePath($nodes[0]->getPath());
					if ($relPath !== null && $relPath !== '') {
						return ltrim($relPath, '/');
					}
				}
			} catch (\Exception $e) {
				$this->logger->debug('Could not resolve upload folder ' . (string)$folderId . ' for user ' . $userId . ': ' . $e->getMessage());
			}
		}
		return $fallback !== '' ? $fallback : self::DEFAULTS[self::PREF_UPLOAD_DIRECTORY];
	}

	/**
	 * Get a single user preference
	 *
	 * @param string $userId The user ID
	 * @param string $key The preference key
	 * @return bool|float|int|string|null The preference value
	 * @throws \InvalidArgumentException If the preference key is invalid
	 */
	public function getPreference(string $userId, string $key): bool|float|int|string|null {
		if (!in_array($key, self::VALID_KEYS, true)) {
			throw new \InvalidArgumentException("Invalid preference key: $key");
		}

		// Handle keys stored in forum_users table
		if (in_array($key, self::FORUM_USER_KEYS, true)) {
			return $this->getForumUserValue($userId, $key);
		}

		if ($key === self::PREF_NOTIFY_FREQUENCY) {
			$value = $this->config->getUserValue($userId, Application::APP_ID, $key, '');
			return in_array($value, self::FREQUENCIES, true)
				? $value
				: (string)$this->adminSettingsService->getSetting(AdminSettingsService::SETTING_DEFAULT_NOTIFY_FREQUENCY);
		}

		$default = self::DEFAULTS[$key] ?? null;
		// getUserValue() returns the default verbatim when nothing is stored, so
		// it must be handed a string — otherwise raw bool/null defaults leak out.
		$value = $this->config->getUserValue(
			$userId,
			Application::APP_ID,
			$key,
			$default === null ? '' : $this->stringifyValue($default),
		);

		if ($default === null && $value === '') {
			return null;
		}

		return $this->parseValue($value);
	}

	/**
	 * Update multiple user preferences
	 *
	 * @param string $userId The user ID
	 * @param array<string, mixed> $preferences Key-value pairs of preferences to update
	 * @return array<string, mixed> All user preferences after update
	 * @throws \InvalidArgumentException If any preference key is invalid
	 */
	public function updatePreferences(string $userId, array $preferences): array {
		// Validate all keys and values before updating
		foreach (array_keys($preferences) as $key) {
			if (!in_array($key, self::VALID_KEYS, true)) {
				throw new \InvalidArgumentException("Invalid preference key: $key");
			}
			$this->assertAllowedValue($key, $preferences[$key]);
		}

		// Update each preference
		foreach (array_keys($preferences) as $key) {
			$this->setPreference($userId, $key, $preferences[$key]);
		}

		// Return all preferences after update
		return $this->getAllPreferences($userId);
	}

	/**
	 * Set a single user preference
	 *
	 * @param string $userId The user ID
	 * @param string $key The preference key
	 * @param mixed $value The preference value
	 * @throws \InvalidArgumentException If the preference key is invalid
	 */
	public function setPreference(string $userId, string $key, mixed $value): void {
		if (!in_array($key, self::VALID_KEYS, true)) {
			throw new \InvalidArgumentException("Invalid preference key: $key");
		}
		$this->assertAllowedValue($key, $value);

		// Handle keys stored in forum_users table
		if (in_array($key, self::FORUM_USER_KEYS, true)) {
			$this->setForumUserValue($userId, $key, $value);
			return;
		}

		if (isset(self::INT_RANGES[$key])) {
			$value = (int)$value;
		}

		if ($key === self::PREF_NOTIFY_FREQUENCY) {
			$this->changeNotifyFrequency($userId, (string)$value);
			return;
		}

		$stringValue = $this->stringifyValue($value);
		$this->config->setUserValue($userId, Application::APP_ID, $key, $stringValue);
	}

	/**
	 * Store a new notification frequency
	 *
	 * Any change restarts the digest clock, so the first digest after the change
	 * only covers what happened since. Switching to instant also drops whatever
	 * was waiting for a digest: it stays on the "For you" page but is never
	 * sent as a notification.
	 */
	private function changeNotifyFrequency(string $userId, string $frequency): void {
		$previous = $this->getPreference($userId, self::PREF_NOTIFY_FREQUENCY);
		$this->config->setUserValue($userId, Application::APP_ID, self::PREF_NOTIFY_FREQUENCY, $frequency);
		if ($previous === $frequency) {
			return;
		}

		$now = $this->timeFactory->getTime();
		$this->setLastDigestAt($userId, $now);
		if ($frequency === self::FREQUENCY_INSTANT) {
			$this->userEventMapper->markPendingNotified($userId, $now);
		}
	}

	/**
	 * The timezone Nextcloud recorded from the account's browser, or the server's when there is none
	 */
	public function getTimezone(string $userId): \DateTimeZone {
		$name = $this->config->getUserValue($userId, 'core', 'timezone', '');
		try {
			return new \DateTimeZone($name !== '' ? $name : date_default_timezone_get());
		} catch (\Exception) {
			return new \DateTimeZone(date_default_timezone_get());
		}
	}

	/**
	 * When the account's last digest was released, or null if none was yet
	 */
	public function getLastDigestAt(string $userId): ?int {
		$value = $this->config->getUserValue($userId, Application::APP_ID, self::CONFIG_LAST_DIGEST_AT, '');
		return $value === '' ? null : (int)$value;
	}

	public function setLastDigestAt(string $userId, int $timestamp): void {
		$this->config->setUserValue($userId, Application::APP_ID, self::CONFIG_LAST_DIGEST_AT, (string)$timestamp);
	}

	/**
	 * @throws \InvalidArgumentException If the preference only allows a fixed set of values and the value is not one of them
	 */
	private function assertAllowedValue(string $key, mixed $value): void {
		$allowed = self::ALLOWED_VALUES[$key] ?? null;
		if ($allowed !== null && !in_array($value, $allowed, true)) {
			throw new \InvalidArgumentException("Invalid value for preference $key");
		}

		$range = self::INT_RANGES[$key] ?? null;
		if ($range !== null) {
			$isInteger = is_int($value) || (is_string($value) && preg_match('/^\d+$/', $value) === 1);
			if (!$isInteger || (int)$value < $range[0] || (int)$value > $range[1]) {
				throw new \InvalidArgumentException("Invalid value for preference $key");
			}
		}
	}

	/**
	 * Parse a stored value back to its proper type
	 *
	 * @param mixed $value The value to parse
	 * @return bool|float|int|string|null The parsed value
	 */
	private function parseValue(mixed $value): bool|float|int|string|null {
		if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
			return $value;
		}
		if (!is_string($value)) {
			return null;
		}
		if ($value === 'true') {
			return true;
		}
		if ($value === 'false') {
			return false;
		}
		if (is_numeric($value)) {
			return strpos($value, '.') !== false ? (float)$value : (int)$value;
		}
		return $value;
	}

	/**
	 * Convert a value to string for storage
	 *
	 * @param mixed $value The value to stringify
	 * @return string The stringified value
	 */
	private function stringifyValue(mixed $value): string {
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}
		return (string)$value;
	}

	/**
	 * Get a value from forum_users table
	 *
	 * @param string $userId The user ID
	 * @param string $key The preference key
	 * @return bool|string|null The value
	 */
	private function getForumUserValue(string $userId, string $key): bool|string|null {
		try {
			$forumUser = $this->forumUserMapper->find($userId);
			return match ($key) {
				self::PREF_SIGNATURE => $forumUser->getSignature() ?? '',
				default => self::DEFAULTS[$key] ?? null,
			};
		} catch (DoesNotExistException $e) {
			return self::DEFAULTS[$key] ?? null;
		}
	}

	/**
	 * Set a value in forum_users table
	 *
	 * @param string $userId The user ID
	 * @param string $key The preference key
	 * @param mixed $value The value to set
	 */
	private function setForumUserValue(string $userId, string $key, mixed $value): void {
		$forumUser = $this->forumUserMapper->createOrUpdate($userId);

		match ($key) {
			self::PREF_SIGNATURE => $forumUser->setSignature((string)$value),
			default => null,
		};

		$forumUser->setUpdatedAt(time());
		$this->forumUserMapper->update($forumUser);
	}
}
