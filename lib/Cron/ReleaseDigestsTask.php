<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Cron;

use OCA\Forum\Service\DigestService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Releases the notification digests that are due
 *
 * Digests are scheduled on the hour, so a 15 minute interval delivers them
 * within a quarter of an hour of the chosen time.
 */
class ReleaseDigestsTask extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private DigestService $digestService,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(900);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	protected function run(mixed $argument): void {
		$released = $this->digestService->releaseDue();
		if ($released > 0) {
			$this->logger->info("Released $released forum notification digest(s)");
		}
	}
}
