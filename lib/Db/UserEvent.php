<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: Chen Asraf <contact@casraf.dev>
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Forum\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * An entry in an account's forum inbox: someone mentioned them, or replied to
 * one of their posts
 *
 * @method int getId()
 * @method void setId(int $value)
 * @method string getUserId()
 * @method void setUserId(string $value)
 * @method string getEventType()
 * @method void setEventType(string $value)
 * @method int getPostId()
 * @method void setPostId(int $value)
 * @method int getThreadId()
 * @method void setThreadId(int $value)
 * @method string getActorId()
 * @method void setActorId(string $value)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $value)
 * @method int|null getReadAt()
 * @method void setReadAt(?int $value)
 * @method int|null getNotifiedAt()
 * @method void setNotifiedAt(?int $value)
 */
class UserEvent extends Entity implements JsonSerializable {
	public const TYPE_MENTION = 'mention';
	public const TYPE_REPLY = 'reply';

	protected $userId;
	protected $eventType;
	protected $postId;
	protected $threadId;
	protected $actorId;
	protected $createdAt;
	protected $readAt;
	protected $notifiedAt;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('userId', 'string');
		$this->addType('eventType', 'string');
		$this->addType('postId', 'integer');
		$this->addType('threadId', 'integer');
		$this->addType('actorId', 'string');
		$this->addType('createdAt', 'integer');
		$this->addType('readAt', 'integer');
		$this->addType('notifiedAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'userId' => $this->getUserId(),
			'eventType' => $this->getEventType(),
			'postId' => $this->getPostId(),
			'threadId' => $this->getThreadId(),
			'actorId' => $this->getActorId(),
			'createdAt' => $this->getCreatedAt(),
			'readAt' => $this->getReadAt(),
			'notifiedAt' => $this->getNotifiedAt(),
		];
	}
}
