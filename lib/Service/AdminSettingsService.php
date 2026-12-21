<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Service;

use OCA\Forum\Db\Category;
use OCP\AppFramework\Services\IAppConfig;
use OCP\IL10N;

class AdminSettingsService {
	/** Setting key for forum title */
	public const SETTING_TITLE = 'title';

	/** Setting key for forum subtitle */
	public const SETTING_SUBTITLE = 'subtitle';

	/** Setting key for guest access */
	public const SETTING_ALLOW_GUEST_ACCESS = 'allow_guest_access';

	/** Setting key for initialization status */
	public const SETTING_IS_INITIALIZED = 'is_initialized';

	/** Setting key for public edit history */
	public const SETTING_PUBLIC_EDIT_HISTORY = 'public_edit_history';

	/** Setting key for allowing user override of edit history visibility */
	public const SETTING_ALLOW_EDIT_HISTORY_USER_OVERRIDE = 'allow_edit_history_user_override';

	/** Setting key for enabling signatures on posts */
	public const SETTING_ENABLE_SIGNATURES = 'enable_signatures';

	/** Setting key for whether category counts include subcategory threads/replies */
	public const SETTING_COUNT_SUBCATEGORY_IN_CATEGORY_COUNTS = 'count_subcategory_in_category_counts';

	/** Setting key for how many levels replies can nest below a top-level reply (0 disables nesting) */
	public const SETTING_MAX_REPLY_DEPTH = 'max_reply_depth';

	/** Setting key for whether people can summarize threads with the configured AI provider */
	public const SETTING_ENABLE_THREAD_SUMMARIES = 'enable_thread_summaries';

	/** Setting key for whether thread owners moderate their own threads */
	public const SETTING_THREAD_OWNER_MODERATION = 'thread_owner_moderation';

	/** Setting key for the notification frequency of accounts that have not chosen one: 'instant', 'daily' or 'weekly' */
	public const SETTING_DEFAULT_NOTIFY_FREQUENCY = 'default_notify_frequency';

	public const MAX_REPLY_DEPTH_LIMIT = 10;

	/** @var array<string> List of valid setting keys */
	private const VALID_KEYS = [
		self::SETTING_TITLE,
		self::SETTING_SUBTITLE,
		self::SETTING_ALLOW_GUEST_ACCESS,
		self::SETTING_IS_INITIALIZED,
		self::SETTING_PUBLIC_EDIT_HISTORY,
		self::SETTING_ALLOW_EDIT_HISTORY_USER_OVERRIDE,
		self::SETTING_ENABLE_SIGNATURES,
		self::SETTING_COUNT_SUBCATEGORY_IN_CATEGORY_COUNTS,
		self::SETTING_MAX_REPLY_DEPTH,
		self::SETTING_ENABLE_THREAD_SUMMARIES,
		self::SETTING_THREAD_OWNER_MODERATION,
		self::SETTING_DEFAULT_NOTIFY_FREQUENCY,
	];

	public function __construct(
		private IAppConfig $config,
		private IL10N $l10n,
	) {
	}

	/**
	 * Get default value for a setting
	 *
	 * @param string $key The setting key
	 * @return mixed The default value
	 */
	private function getDefault(string $key): mixed {
		return match ($key) {
			self::SETTING_TITLE => $this->l10n->t('Forum'),
			self::SETTING_SUBTITLE => $this->l10n->t('Welcome to the forum!'),
			self::SETTING_ALLOW_GUEST_ACCESS => false,
			self::SETTING_IS_INITIALIZED => false,
			self::SETTING_PUBLIC_EDIT_HISTORY => true,
			self::SETTING_ALLOW_EDIT_HISTORY_USER_OVERRIDE => false,
			self::SETTING_ENABLE_SIGNATURES => true,
			self::SETTING_COUNT_SUBCATEGORY_IN_CATEGORY_COUNTS => true,
			self::SETTING_MAX_REPLY_DEPTH => 5,
			self::SETTING_ENABLE_THREAD_SUMMARIES => true,
			self::SETTING_THREAD_OWNER_MODERATION => false,
			self::SETTING_DEFAULT_NOTIFY_FREQUENCY => UserPreferencesService::FREQUENCY_INSTANT,
			default => null,
		};
	}

	/**
	 * Get all settings
	 *
	 * @return array<string, mixed> All settings
	 */
	public function getAllSettings(): array {
		$settings = [];

		foreach (self::VALID_KEYS as $key) {
			$settings[$key] = $this->getSetting($key);
		}

		return $settings;
	}

	/**
	 * Get a single setting
	 *
	 * @param string $key The setting key
	 * @return bool|int|string The setting value
	 * @throws \InvalidArgumentException If the setting key is invalid
	 */
	public function getSetting(string $key): bool|int|string {
		if (!in_array($key, self::VALID_KEYS, true)) {
			throw new \InvalidArgumentException("Invalid setting key: $key");
		}

		return match ($key) {
			self::SETTING_MAX_REPLY_DEPTH => self::clampReplyDepth($this->config->getAppValueInt($key, (int)$this->getDefault($key), true)),
			self::SETTING_ALLOW_GUEST_ACCESS,
			self::SETTING_IS_INITIALIZED,
			self::SETTING_PUBLIC_EDIT_HISTORY,
			self::SETTING_ALLOW_EDIT_HISTORY_USER_OVERRIDE,
			self::SETTING_ENABLE_SIGNATURES,
			self::SETTING_COUNT_SUBCATEGORY_IN_CATEGORY_COUNTS,
			self::SETTING_ENABLE_THREAD_SUMMARIES,
			self::SETTING_THREAD_OWNER_MODERATION => $this->config->getAppValueBool($key, (bool)$this->getDefault($key), true),
			default => $this->config->getAppValueString($key, (string)$this->getDefault($key), true),
		};
	}

	/**
	 * Update multiple settings
	 *
	 * @param array<string, mixed> $settings Key-value pairs of settings to update
	 * @return array<string, mixed> All settings after update
	 * @throws \InvalidArgumentException If any setting key is invalid
	 */
	public function updateSettings(array $settings): array {
		// Validate all keys before updating
		foreach (array_keys($settings) as $key) {
			if (!in_array($key, self::VALID_KEYS, true)) {
				throw new \InvalidArgumentException("Invalid setting key: $key");
			}
			$this->assertValidValue($key, $settings[$key]);
		}

		// Update each setting
		foreach (array_keys($settings) as $key) {
			$this->setSetting($key, $settings[$key]);
		}

		// Return all settings after update
		return $this->getAllSettings();
	}

	/**
	 * Set a single setting
	 *
	 * @param string $key The setting key
	 * @param mixed $value The setting value
	 * @throws \InvalidArgumentException If the setting key is invalid
	 */
	public function setSetting(string $key, mixed $value): void {
		if (!in_array($key, self::VALID_KEYS, true)) {
			throw new \InvalidArgumentException("Invalid setting key: $key");
		}

		$this->assertValidValue($key, $value);

		if ($key === self::SETTING_MAX_REPLY_DEPTH) {
			$this->config->setAppValueInt($key, self::clampReplyDepth((int)$value), true);
		} elseif ($key === self::SETTING_ALLOW_GUEST_ACCESS || $key === self::SETTING_IS_INITIALIZED
			|| $key === self::SETTING_PUBLIC_EDIT_HISTORY || $key === self::SETTING_ALLOW_EDIT_HISTORY_USER_OVERRIDE
			|| $key === self::SETTING_ENABLE_SIGNATURES
			|| $key === self::SETTING_COUNT_SUBCATEGORY_IN_CATEGORY_COUNTS
			|| $key === self::SETTING_ENABLE_THREAD_SUMMARIES
			|| $key === self::SETTING_THREAD_OWNER_MODERATION) {
			$this->config->setAppValueBool($key, (bool)$value, true);
		} else {
			$this->config->setAppValueString($key, (string)$value, true);
		}
	}

	/**
	 * @throws \InvalidArgumentException If the setting only allows a fixed set of values and the value is not one of them
	 */
	private function assertValidValue(string $key, mixed $value): void {
		if ($key === self::SETTING_DEFAULT_NOTIFY_FREQUENCY && !in_array($value, UserPreferencesService::FREQUENCIES, true)) {
			throw new \InvalidArgumentException("Invalid value for setting $key");
		}
	}

	/**
	 * How many levels replies can nest below a top-level reply in a category:
	 * the category's own depth, or the forum-wide setting when it has none
	 */
	public function getMaxReplyDepth(?Category $category = null): int {
		$override = $category?->getMaxReplyDepth();
		if ($override !== null) {
			return self::clampReplyDepth($override);
		}
		return (int)$this->getSetting(self::SETTING_MAX_REPLY_DEPTH);
	}

	/**
	 * Whether thread owners moderate their own threads in a category: the
	 * category's own setting, or the forum-wide setting when it has none
	 */
	public function isThreadOwnerModerationEnabled(?Category $category = null): bool {
		$override = $category?->getThreadOwnerModeration();
		if ($override !== null) {
			return $override;
		}
		return (bool)$this->getSetting(self::SETTING_THREAD_OWNER_MODERATION);
	}

	public static function clampReplyDepth(int $depth): int {
		return max(0, min(self::MAX_REPLY_DEPTH_LIMIT, $depth));
	}
}
