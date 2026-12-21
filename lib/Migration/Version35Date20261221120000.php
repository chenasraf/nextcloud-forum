<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Migration;

use Closure;
use OCA\Forum\BackgroundJob\BackfillUserEventsJob;
use OCP\BackgroundJob\IJobList;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Version 35 Migration:
 * forum_user_events is each account's forum inbox: the mentions of them and the
 * replies to their posts. It feeds the "For you" page and the notification
 * digest. notified_at is null while the event waits for the next digest;
 * read_at is set when the account marks the event read from the "For you"
 * page (reading the post itself counts as read without touching the row).
 *
 * After the table is created, a background job fills it with the last 90 days
 * of mentions and replies.
 */
class Version35Date20261221120000 extends SimpleMigrationStep {
	public function __construct(
		private IJobList $jobList,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('forum_user_events')) {
			return null;
		}

		$table = $schema->createTable('forum_user_events');
		$table->addColumn('id', 'bigint', [
			'autoincrement' => true,
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('user_id', 'string', [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('event_type', 'string', [
			'notnull' => true,
			'length' => 16,
		]);
		$table->addColumn('post_id', 'bigint', [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('thread_id', 'bigint', [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('actor_id', 'string', [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('created_at', 'integer', [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('read_at', 'integer', [
			'notnull' => false,
			'unsigned' => true,
			'default' => null,
		]);
		$table->addColumn('notified_at', 'integer', [
			'notnull' => false,
			'unsigned' => true,
			'default' => null,
		]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['user_id', 'event_type', 'post_id'], 'user_events_uniq');
		$table->addIndex(['user_id', 'created_at'], 'user_events_user_idx');
		$table->addIndex(['post_id'], 'user_events_post_idx');
		$table->addIndex(['thread_id'], 'user_events_thread_idx');

		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		if (!$this->jobList->has(BackfillUserEventsJob::class, null)) {
			$this->jobList->add(BackfillUserEventsJob::class);
		}
	}
}
