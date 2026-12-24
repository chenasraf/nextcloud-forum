<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Config;

use OCP\Config\Lexicon\Entry;
use OCP\Config\Lexicon\ILexicon;
use OCP\Config\Lexicon\Strictness;
use OCP\Config\ValueType;

class ConfigLexicon implements ILexicon {
	/**
	 * Other apps read keys from the forum's config that it cannot declare, such as Custom Menu's
	 * `app.navigation.name` (lexicon keys cannot contain dots). WARNING would log every such read
	 * in the forum's name.
	 */
	public function getStrictness(): Strictness {
		return Strictness::NOTICE;
	}

	public function getAppConfigs(): array {
		return [
			new Entry('title', ValueType::STRING, 'Forum', 'Forum title displayed at the top of the page', lazy: true),
			new Entry('subtitle', ValueType::STRING, 'Welcome to the forum!', 'Forum subtitle displayed below the title', lazy: true),
			new Entry('allow_guest_access', ValueType::BOOL, false, 'Whether unauthenticated users can access the forum', lazy: true),
			new Entry('is_initialized', ValueType::BOOL, false, 'Whether the forum has been initialized with seed data', lazy: true),
			new Entry('public_edit_history', ValueType::BOOL, true, 'Whether all users can view edit history of posts', lazy: true),
			new Entry('allow_edit_history_user_override', ValueType::BOOL, false, 'Whether users can hide their own edit history from others', lazy: true),
			new Entry('enable_signatures', ValueType::BOOL, true, 'Whether signatures are displayed on posts', lazy: true),
			new Entry('count_subcategory_in_category_counts', ValueType::BOOL, true, 'Whether category counts include threads/replies from subcategories', lazy: true),
			new Entry('max_reply_depth', ValueType::INT, 5, 'How many levels replies can nest below a top-level reply (0 disables nested replies)', lazy: true),
			new Entry('enable_thread_summaries', ValueType::BOOL, true, 'Whether people can summarize threads with the AI provider configured in Nextcloud', lazy: true),
			new Entry('thread_owner_moderation', ValueType::BOOL, false, 'Whether thread owners can lock their threads, delete replies, ban people and pick co-moderators in categories that do not set it themselves', lazy: true),
			new Entry('default_notify_frequency', ValueType::STRING, 'instant', 'How often forum notifications are delivered to accounts that have not chosen: instant, daily or weekly', lazy: true),
		];
	}

	public function getUserConfigs(): array {
		return [
			new Entry('auto_subscribe_created_threads', ValueType::BOOL, true, 'Automatically subscribe to threads the user creates'),
			new Entry('auto_subscribe_replied_threads', ValueType::BOOL, false, 'Automatically subscribe to threads the user replies to'),
			new Entry('upload_directory', ValueType::STRING, 'Forum', 'Directory in user storage for forum file uploads'),
			new Entry('upload_directory_folder_id', ValueType::INT, null, 'Nextcloud file ID of the user upload directory (authoritative)'),
			new Entry('use_category_upload_path', ValueType::BOOL, true, 'Whether to honour category-specific attachment upload paths'),
			new Entry('upload_behavior', ValueType::STRING, 'configured', 'Upload routing behavior: configured or prompt'),
			new Entry('hide_edit_history', ValueType::BOOL, false, 'Whether to hide edit history from other users'),
			new Entry('notify_post_replies', ValueType::BOOL, true, 'Notify the user when someone replies directly to one of their posts'),
			new Entry('show_unread_counts', ValueType::STRING, 'threads', 'What the unread counters next to categories and threads count: off or threads'),
			new Entry('notify_frequency', ValueType::STRING, '', 'How often forum notifications are delivered: instant, daily or weekly; empty follows the forum default'),
			new Entry('digest_hour', ValueType::INT, 8, 'Hour of the day (0-23, in the account timezone) a notification digest is released'),
			new Entry('digest_weekday', ValueType::INT, 1, 'ISO weekday (1 = Monday, 7 = Sunday) a weekly notification digest is released'),
			new Entry('notify_mentions_instantly', ValueType::BOOL, true, 'Deliver mentions instantly even when other notifications wait for a digest'),
			new Entry('for_you_banner_dismissed_at', ValueType::INT, 0, 'Time of the newest "For you" item the banner was hidden for'),
			new Entry('last_digest_at', ValueType::INT, null, 'When the last notification digest was released'),
		];
	}
}
