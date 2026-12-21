<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Version 34 Migration:
 * Thread owner moderation.
 * forum_threads.owner_id is the account that owns a thread, or null while the
 * author owns it; ownership can be handed to someone else without changing who
 * wrote the opening post.
 * forum_categories.thread_owner_moderation is a category's own setting for
 * whether thread owners moderate their threads, or null to use the forum-wide
 * setting.
 * forum_thread_mods holds the co-moderators a thread owner picked, and
 * forum_thread_bans the people who may no longer reply in a thread.
 */
class Version34Date20261221000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if ($schema->hasTable('forum_threads')) {
			$threads = $schema->getTable('forum_threads');
			if (!$threads->hasColumn('owner_id')) {
				$threads->addColumn('owner_id', 'string', [
					'notnull' => false,
					'length' => 64,
					'default' => null,
				]);
				$changed = true;
			}
		}

		if ($schema->hasTable('forum_categories')) {
			$categories = $schema->getTable('forum_categories');
			if (!$categories->hasColumn('thread_owner_moderation')) {
				$categories->addColumn('thread_owner_moderation', 'boolean', [
					'notnull' => false,
					'default' => null,
				]);
				$changed = true;
			}
		}

		if (!$schema->hasTable('forum_thread_mods')) {
			$this->createThreadUserTable($schema, 'forum_thread_mods', 'added_by', 'thread_mods');
			$changed = true;
		}

		if (!$schema->hasTable('forum_thread_bans')) {
			$this->createThreadUserTable($schema, 'forum_thread_bans', 'banned_by', 'thread_bans');
			$changed = true;
		}

		return $changed ? $schema : null;
	}

	private function createThreadUserTable(ISchemaWrapper $schema, string $name, string $actorColumn, string $indexPrefix): void {
		$table = $schema->createTable($name);
		$table->addColumn('id', 'bigint', [
			'autoincrement' => true,
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('thread_id', 'bigint', [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('user_id', 'string', [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn($actorColumn, 'string', [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('created_at', 'integer', [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['thread_id', 'user_id'], $indexPrefix . '_thread_user_uniq');
		$table->addIndex(['user_id'], $indexPrefix . '_user_idx');
	}
}
