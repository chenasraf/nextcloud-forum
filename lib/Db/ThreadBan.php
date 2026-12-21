<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Someone who may no longer reply in a thread
 *
 * @method int getId()
 * @method void setId(int $value)
 * @method int getThreadId()
 * @method void setThreadId(int $value)
 * @method string getUserId()
 * @method void setUserId(string $value)
 * @method string getBannedBy()
 * @method void setBannedBy(string $value)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $value)
 */
class ThreadBan extends Entity implements JsonSerializable {
	protected $threadId;
	protected $userId;
	protected $bannedBy;
	protected $createdAt;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('threadId', 'integer');
		$this->addType('userId', 'string');
		$this->addType('bannedBy', 'string');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'threadId' => $this->getThreadId(),
			'userId' => $this->getUserId(),
			'bannedBy' => $this->getBannedBy(),
			'createdAt' => $this->getCreatedAt(),
		];
	}
}
