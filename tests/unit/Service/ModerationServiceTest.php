<?php

declare(strict_types=1);

namespace OCA\Forum\Tests\Service;

use OCA\Forum\Db\Bookmark;
use OCA\Forum\Db\BookmarkMapper;
use OCA\Forum\Db\Draft;
use OCA\Forum\Db\DraftMapper;
use OCA\Forum\Db\Post;
use OCA\Forum\Db\PostHistoryMapper;
use OCA\Forum\Db\PostMapper;
use OCA\Forum\Db\ReactionMapper;
use OCA\Forum\Db\ReadMarkerMapper;
use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadBanMapper;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Db\ThreadModeratorMapper;
use OCA\Forum\Db\ThreadSubscriptionMapper;
use OCA\Forum\Db\UserEventMapper;
use OCA\Forum\Service\ModerationService;
use OCA\Forum\Service\NotificationService;
use OCA\Forum\Service\StatsService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ModerationServiceTest extends TestCase {
	private ModerationService $service;

	/** @var ThreadMapper&MockObject */
	private ThreadMapper $threadMapper;
	/** @var PostMapper&MockObject */
	private PostMapper $postMapper;
	/** @var StatsService&MockObject */
	private StatsService $statsService;
	/** @var ReactionMapper&MockObject */
	private ReactionMapper $reactionMapper;
	/** @var PostHistoryMapper&MockObject */
	private PostHistoryMapper $postHistoryMapper;
	/** @var BookmarkMapper&MockObject */
	private BookmarkMapper $bookmarkMapper;
	/** @var ReadMarkerMapper&MockObject */
	private ReadMarkerMapper $readMarkerMapper;
	/** @var ThreadSubscriptionMapper&MockObject */
	private ThreadSubscriptionMapper $threadSubscriptionMapper;
	/** @var DraftMapper&MockObject */
	private DraftMapper $draftMapper;
	/** @var ThreadModeratorMapper&MockObject */
	private ThreadModeratorMapper $threadModeratorMapper;
	/** @var ThreadBanMapper&MockObject */
	private ThreadBanMapper $threadBanMapper;
	/** @var UserEventMapper&MockObject */
	private UserEventMapper $userEventMapper;
	/** @var NotificationService&MockObject */
	private NotificationService $notificationService;
	/** @var IDBConnection&MockObject */
	private IDBConnection $db;
	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->threadMapper = $this->createMock(ThreadMapper::class);
		$this->postMapper = $this->createMock(PostMapper::class);
		$this->statsService = $this->createMock(StatsService::class);
		$this->reactionMapper = $this->createMock(ReactionMapper::class);
		$this->postHistoryMapper = $this->createMock(PostHistoryMapper::class);
		$this->bookmarkMapper = $this->createMock(BookmarkMapper::class);
		$this->readMarkerMapper = $this->createMock(ReadMarkerMapper::class);
		$this->threadSubscriptionMapper = $this->createMock(ThreadSubscriptionMapper::class);
		$this->draftMapper = $this->createMock(DraftMapper::class);
		$this->threadModeratorMapper = $this->createMock(ThreadModeratorMapper::class);
		$this->threadBanMapper = $this->createMock(ThreadBanMapper::class);
		$this->userEventMapper = $this->createMock(UserEventMapper::class);
		$this->notificationService = $this->createMock(NotificationService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new ModerationService(
			$this->threadMapper,
			$this->postMapper,
			$this->statsService,
			$this->reactionMapper,
			$this->postHistoryMapper,
			$this->bookmarkMapper,
			$this->readMarkerMapper,
			$this->threadSubscriptionMapper,
			$this->draftMapper,
			$this->threadModeratorMapper,
			$this->threadBanMapper,
			$this->userEventMapper,
			$this->notificationService,
			$this->db,
			$this->logger,
		);
	}

	public function testRestoreThreadSuccess(): void {
		$thread = new Thread();
		$thread->setId(1);
		$thread->setCategoryId(5);
		$thread->setAuthorId('alice');
		$thread->setDeletedAt(1000);

		$this->threadMapper->expects($this->once())
			->method('findIncludingDeleted')
			->with(1)
			->willReturn($thread);

		$this->threadMapper->expects($this->once())
			->method('update')
			->willReturnCallback(function ($t) {
				$this->assertNull($t->getDeletedAt());
				$this->assertNotNull($t->getUpdatedAt());
				return $t;
			});

		$this->statsService->expects($this->once())->method('rebuildCategoryStats')->with(5);
		$this->statsService->expects($this->once())->method('rebuildThreadStats')->with(1);
		$this->statsService->expects($this->once())->method('rebuildUserStats')->with('alice');

		$result = $this->service->restoreThread(1);
		$this->assertNull($result->getDeletedAt());
	}

	public function testRestoreThreadAlreadyActiveThrows(): void {
		$thread = new Thread();
		$thread->setId(1);
		$thread->setDeletedAt(null);

		$this->threadMapper->method('findIncludingDeleted')->willReturn($thread);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Thread is not deleted');
		$this->service->restoreThread(1);
	}

	public function testRestoreThreadNotFoundThrows(): void {
		$this->threadMapper->method('findIncludingDeleted')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException(''));

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);
		$this->service->restoreThread(999);
	}

	public function testRestorePostSuccess(): void {
		$post = new Post();
		$post->setId(10);
		$post->setThreadId(1);
		$post->setAuthorId('bob');
		$post->setIsFirstPost(false);
		$post->setDeletedAt(2000);

		$thread = new Thread();
		$thread->setId(1);
		$thread->setCategoryId(5);

		$this->postMapper->expects($this->once())
			->method('findIncludingDeleted')
			->with(10)
			->willReturn($post);

		$this->postMapper->expects($this->once())
			->method('update')
			->willReturnCallback(function ($p) {
				$this->assertNull($p->getDeletedAt());
				return $p;
			});

		$this->threadMapper->expects($this->once())
			->method('findIncludingDeleted')
			->with(1)
			->willReturn($thread);

		$this->statsService->expects($this->once())->method('rebuildThreadStats')->with(1);
		$this->statsService->expects($this->once())->method('rebuildCategoryStats')->with(5);
		$this->statsService->expects($this->once())->method('rebuildUserStats')->with('bob');

		$result = $this->service->restorePost(10);
		$this->assertNull($result->getDeletedAt());
	}

	public function testRestorePostAlreadyActiveThrows(): void {
		$post = new Post();
		$post->setId(10);
		$post->setDeletedAt(null);

		$this->postMapper->method('findIncludingDeleted')->willReturn($post);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Post is not deleted');
		$this->service->restorePost(10);
	}

	public function testRestorePostFirstPostThrows(): void {
		$post = new Post();
		$post->setId(10);
		$post->setIsFirstPost(true);
		$post->setDeletedAt(2000);

		$this->postMapper->method('findIncludingDeleted')->willReturn($post);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('First posts must be restored via thread restore');
		$this->service->restorePost(10);
	}

	public function testPermanentlyDeleteThreadSuccess(): void {
		$thread = new Thread();
		$thread->setId(1);
		$thread->setCategoryId(5);
		$thread->setAuthorId('alice');
		$thread->setDeletedAt(1000);

		$this->threadMapper->expects($this->once())
			->method('findIncludingDeleted')
			->with(1)
			->willReturn($thread);

		$this->postMapper->expects($this->once())
			->method('findIdsByThreadId')
			->with(1)
			->willReturn([10, 11]);

		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$this->reactionMapper->expects($this->once())->method('deleteByPostIds')->with([10, 11]);
		$this->postHistoryMapper->expects($this->once())->method('deleteByPostIds')->with([10, 11]);
		$this->bookmarkMapper->expects($this->once())
			->method('deleteByEntityTypeAndIds')
			->with(Bookmark::ENTITY_TYPE_POST, [10, 11]);
		$this->postMapper->expects($this->once())->method('deleteByThreadId')->with(1);
		$this->bookmarkMapper->expects($this->once())
			->method('deleteByEntity')
			->with(Bookmark::ENTITY_TYPE_THREAD, 1);
		$this->readMarkerMapper->expects($this->once())->method('deleteByThreadId')->with(1);
		$this->threadSubscriptionMapper->expects($this->once())->method('deleteByThreadId')->with(1);
		$this->userEventMapper->expects($this->once())->method('deleteByThreadId')->with(1);
		$this->draftMapper->expects($this->once())
			->method('deleteByEntityTypeAndParentId')
			->with(Draft::ENTITY_TYPE_POST, 1);
		$this->threadMapper->expects($this->once())->method('delete')->with($thread);

		$this->service->permanentlyDeleteThread(1);
	}

	public function testPermanentlyDeleteThreadNotDeletedThrows(): void {
		$thread = new Thread();
		$thread->setId(1);
		$thread->setDeletedAt(null);

		$this->threadMapper->method('findIncludingDeleted')->willReturn($thread);
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Thread is not deleted');
		$this->service->permanentlyDeleteThread(1);
	}

	public function testPermanentlyDeleteThreadNotFoundThrows(): void {
		$this->threadMapper->method('findIncludingDeleted')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException(''));

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);
		$this->service->permanentlyDeleteThread(999);
	}

	public function testPermanentlyDeleteThreadRollsBackOnError(): void {
		$thread = new Thread();
		$thread->setId(1);
		$thread->setDeletedAt(1000);

		$this->threadMapper->method('findIncludingDeleted')->willReturn($thread);
		$this->postMapper->method('findIdsByThreadId')->willReturn([]);

		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->once())->method('rollBack');

		$this->postMapper->method('deleteByThreadId')
			->willThrowException(new \RuntimeException('db error'));

		$this->expectException(\RuntimeException::class);
		$this->service->permanentlyDeleteThread(1);
	}

	public function testPermanentlyDeleteReplySuccess(): void {
		$post = new Post();
		$post->setId(10);
		$post->setThreadId(1);
		$post->setIsFirstPost(false);
		$post->setDeletedAt(2000);

		$this->postMapper->expects($this->once())
			->method('findIncludingDeleted')
			->with(10)
			->willReturn($post);

		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');

		$this->postMapper->method('findDescendants')->willReturn([]);

		$this->reactionMapper->expects($this->once())->method('deleteByPostIds')->with([10]);
		$this->postHistoryMapper->expects($this->once())->method('deleteByPostIds')->with([10]);
		$this->bookmarkMapper->expects($this->once())
			->method('deleteByEntityTypeAndIds')
			->with(Bookmark::ENTITY_TYPE_POST, [10]);
		$this->userEventMapper->expects($this->once())->method('deleteByPostIds')->with([10]);
		$this->postMapper->expects($this->once())->method('deleteByIds')->with([10]);
		$this->postMapper->expects($this->never())->method('purge');
		$this->statsService->expects($this->never())->method('rebuildThreadStats');

		$this->service->permanentlyDeleteReply(10);
	}

	public function testPermanentlyDeleteReplyCleansUpChildlessPurgedParent(): void {
		$post = $this->makeDeletedReply(10, parentPostId: 5);
		$this->postMapper->method('findIncludingDeleted')->willReturn($post);
		$this->postMapper->method('findDescendants')->willReturn([]);

		$this->postMapper->expects($this->once())
			->method('deletePurgedAncestorsWithoutReplies')
			->with(5);

		$this->service->permanentlyDeleteReply(10);
	}

	public function testPermanentlyDeleteReplyKeepsNestedRepliesUnderPurgedPost(): void {
		$post = $this->makeDeletedReply(10);
		$child = $this->makeReply(11, 10, 'bob');

		$this->postMapper->method('findIncludingDeleted')->willReturn($post);
		$this->postMapper->method('findDescendants')->with($post)->willReturn([$child]);

		$this->reactionMapper->expects($this->once())->method('deleteByPostIds')->with([10]);
		$this->postHistoryMapper->expects($this->once())->method('deleteByPostIds')->with([10]);
		$this->postMapper->expects($this->once())->method('purge')->with($post);
		$this->postMapper->expects($this->never())->method('deleteByIds');
		$this->statsService->expects($this->never())->method('rebuildThreadStats');
		$this->notificationService->expects($this->never())->method('dismissPostReplyNotification');

		$this->service->permanentlyDeleteReply(10, ModerationService::REPLIES_KEEP);
	}

	public function testPermanentlyDeleteReplyDeletesNestedReplies(): void {
		$post = $this->makeDeletedReply(10);
		$child = $this->makeReply(11, 10, 'bob');
		$deletedGrandchild = $this->makeReply(12, 11, 'carol');
		$deletedGrandchild->setDeletedAt(3000);
		$grandchild = $this->makeReply(13, 11, 'bob');

		$thread = new Thread();
		$thread->setId(1);
		$thread->setCategoryId(5);

		$this->postMapper->method('findIncludingDeleted')->willReturn($post);
		$this->postMapper->method('findDescendants')->willReturn([$child, $deletedGrandchild, $grandchild]);
		$this->threadMapper->method('findIncludingDeleted')->with(1)->willReturn($thread);

		$this->reactionMapper->expects($this->once())->method('deleteByPostIds')->with([10, 11, 12, 13]);
		$this->postHistoryMapper->expects($this->once())->method('deleteByPostIds')->with([10, 11, 12, 13]);
		$this->bookmarkMapper->expects($this->once())
			->method('deleteByEntityTypeAndIds')
			->with(Bookmark::ENTITY_TYPE_POST, [10, 11, 12, 13]);
		$this->postMapper->expects($this->once())->method('deleteByIds')->with([10, 11, 12, 13]);
		$this->postMapper->expects($this->never())->method('purge');

		$dismissed = [];
		$this->notificationService->method('dismissPostReplyNotification')
			->willReturnCallback(function (int $id) use (&$dismissed): void {
				$dismissed[] = $id;
			});

		$this->statsService->expects($this->once())->method('rebuildThreadStats')->with(1);
		$this->statsService->expects($this->once())->method('rebuildCategoryStats')->with(5);
		$this->statsService->expects($this->once())->method('rebuildUserStats')->with('bob');

		$this->service->permanentlyDeleteReply(10, ModerationService::REPLIES_DELETE);

		// Soft-deleted replies already had their notifications dismissed
		$this->assertSame([11, 13], $dismissed);
	}

	public function testPermanentlyDeleteRepliesCountsNestedSelectionAsDeleted(): void {
		$parent = $this->makeDeletedReply(10);
		$child = $this->makeReply(11, 10, 'bob');
		$child->setDeletedAt(3000);
		$thread = new Thread();
		$thread->setId(1);
		$thread->setCategoryId(5);

		$this->postMapper->expects($this->once())
			->method('findIncludingDeleted')
			->with(10)
			->willReturn($parent);
		$this->postMapper->method('findDescendants')->willReturn([$child]);
		$this->threadMapper->method('findIncludingDeleted')->willReturn($thread);

		$result = $this->service->permanentlyDeleteReplies([10, 11], ModerationService::REPLIES_DELETE);

		$this->assertSame([10, 11], $result['deleted']);
		$this->assertSame([], $result['failed']);
	}

	public function testPermanentlyDeleteReplyInvalidModeThrows(): void {
		$this->postMapper->expects($this->never())->method('findIncludingDeleted');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->permanentlyDeleteReply(10, 'reparent');
	}

	private function makeDeletedReply(int $id, ?int $parentPostId = null): Post {
		$post = $this->makeReply($id, $parentPostId, 'alice');
		$post->setDeletedAt(2000);
		return $post;
	}

	private function makeReply(int $id, ?int $parentPostId, string $authorId): Post {
		$post = new Post();
		$post->setId($id);
		$post->setThreadId(1);
		$post->setAuthorId($authorId);
		$post->setContent("post $id");
		$post->setIsFirstPost(false);
		$post->setParentPostId($parentPostId);
		return $post;
	}

	public function testPermanentlyDeleteReplyNotDeletedThrows(): void {
		$post = new Post();
		$post->setId(10);
		$post->setDeletedAt(null);

		$this->postMapper->method('findIncludingDeleted')->willReturn($post);
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Post is not deleted');
		$this->service->permanentlyDeleteReply(10);
	}

	public function testPermanentlyDeleteReplyFirstPostThrows(): void {
		$post = new Post();
		$post->setId(10);
		$post->setIsFirstPost(true);
		$post->setDeletedAt(2000);

		$this->postMapper->method('findIncludingDeleted')->willReturn($post);
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('First posts must be deleted via thread deletion');
		$this->service->permanentlyDeleteReply(10);
	}

	public function testPermanentlyDeleteThreadsAllSucceed(): void {
		$this->threadMapper->method('findIncludingDeleted')
			->willReturnCallback(function (int $id) {
				$thread = new Thread();
				$thread->setId($id);
				$thread->setCategoryId(5);
				$thread->setDeletedAt(1000);
				return $thread;
			});
		$this->postMapper->method('findIdsByThreadId')->willReturn([]);

		$result = $this->service->permanentlyDeleteThreads([1, 2]);

		$this->assertSame([1, 2], $result['deleted']);
		$this->assertSame([], $result['failed']);
	}

	public function testPermanentlyDeleteThreadsPartialFailure(): void {
		// Thread 1 is soft-deleted (succeeds); thread 2 does not exist (fails).
		$this->threadMapper->method('findIncludingDeleted')
			->willReturnCallback(function (int $id) {
				if ($id === 2) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('missing');
				}
				$thread = new Thread();
				$thread->setId($id);
				$thread->setCategoryId(5);
				$thread->setDeletedAt(1000);
				return $thread;
			});
		$this->postMapper->method('findIdsByThreadId')->willReturn([]);

		$result = $this->service->permanentlyDeleteThreads([1, 2]);

		$this->assertSame([1], $result['deleted']);
		$this->assertCount(1, $result['failed']);
		$this->assertSame(2, $result['failed'][0]['id']);
	}

	public function testPermanentlyDeleteThreadsEmptyList(): void {
		$result = $this->service->permanentlyDeleteThreads([]);
		$this->assertSame(['deleted' => [], 'failed' => []], $result);
	}

	public function testPermanentlyDeleteRepliesPartialFailure(): void {
		// Post 10 is a deleted reply (succeeds); post 11 is a first post (fails).
		$this->postMapper->method('findIncludingDeleted')
			->willReturnCallback(function (int $id) {
				$post = new Post();
				$post->setId($id);
				$post->setThreadId(1);
				$post->setDeletedAt(2000);
				$post->setIsFirstPost($id === 11);
				return $post;
			});

		$result = $this->service->permanentlyDeleteReplies([10, 11]);

		$this->assertSame([10], $result['deleted']);
		$this->assertCount(1, $result['failed']);
		$this->assertSame(11, $result['failed'][0]['id']);
	}
}
