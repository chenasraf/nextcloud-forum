<?php

declare(strict_types=1);

namespace OCA\Forum\Tests\Service;

use OCA\Forum\Db\Post;
use OCA\Forum\Db\PostMapper;
use OCA\Forum\Db\ReadMarkerMapper;
use OCA\Forum\Db\Thread;
use OCA\Forum\Db\ThreadMapper;
use OCA\Forum\Db\ThreadSubscription;
use OCA\Forum\Db\ThreadSubscriptionMapper;
use OCA\Forum\Db\UserEvent;
use OCA\Forum\Db\UserEventMapper;
use OCA\Forum\Service\NotificationService;
use OCA\Forum\Service\UserPreferencesService;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class NotificationServiceTest extends TestCase {
	private NotificationService $service;
	/** @var INotificationManager&MockObject */
	private INotificationManager $notificationManager;
	/** @var ThreadSubscriptionMapper&MockObject */
	private ThreadSubscriptionMapper $subscriptionMapper;
	/** @var ThreadMapper&MockObject */
	private ThreadMapper $threadMapper;
	/** @var PostMapper&MockObject */
	private PostMapper $postMapper;
	/** @var UserPreferencesService&MockObject */
	private UserPreferencesService $preferences;
	/** @var UserEventMapper&MockObject */
	private UserEventMapper $userEventMapper;

	/** @var array<string, array<string, mixed>> Preferences per account */
	private array $prefs = [];
	/** @var list<INotification> */
	private array $sent = [];

	protected function setUp(): void {
		$this->notificationManager = $this->createMock(INotificationManager::class);
		$this->notificationManager->method('createNotification')
			->willReturnCallback(fn () => $this->makeNotification());
		$this->notificationManager->method('notify')
			->willReturnCallback(function (INotification $n) {
				$this->sent[] = $n;
			});

		$this->subscriptionMapper = $this->createMock(ThreadSubscriptionMapper::class);
		$this->threadMapper = $this->createMock(ThreadMapper::class);
		$this->postMapper = $this->createMock(PostMapper::class);
		$this->preferences = $this->createMock(UserPreferencesService::class);
		$this->userEventMapper = $this->createMock(UserEventMapper::class);

		$thread = new Thread();
		$thread->setId(5);
		$thread->setTitle('Hello');
		$thread->setSlug('hello');
		$thread->setCreatedAt(1000);
		$thread->setLastReplyAt(2000);
		$thread->setLastPostId(99);
		$this->threadMapper->method('find')->willReturn($thread);

		$post = new Post();
		$post->setId(42);
		$post->setIsFirstPost(true);
		$post->setParentPostId(41);
		$this->postMapper->method('find')->willReturn($post);

		$this->preferences->method('getPreference')
			->willReturnCallback(fn ($uid, $key) => $this->prefs[$uid][$key] ?? match ($key) {
				UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'instant',
				UserPreferencesService::PREF_NOTIFY_MENTIONS_INSTANTLY => true,
				UserPreferencesService::PREF_NOTIFY_POST_REPLIES => true,
				default => null,
			});

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturn(true);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturn('https://cloud/apps/forum/');
		$urlGenerator->method('imagePath')->willReturn('/icon.svg');
		$urlGenerator->method('getAbsoluteURL')->willReturn('https://cloud/icon.svg');

		$this->service = new NotificationService(
			$this->notificationManager,
			$this->subscriptionMapper,
			$this->threadMapper,
			$this->postMapper,
			$this->createMock(ReadMarkerMapper::class),
			$urlGenerator,
			$userManager,
			$this->preferences,
			$this->userEventMapper,
			$this->createMock(LoggerInterface::class),
		);
	}

	/**
	 * A notification stub that remembers what it was given
	 */
	private function makeNotification(): INotification {
		$data = [];
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setObject', 'setSubject', 'setLink', 'setIcon', 'setDateTime'] as $method) {
			$notification->method($method)->willReturnCallback(function (...$args) use ($method, &$data, &$notification) {
				$data[$method] = $args;
				return $notification;
			});
		}
		$notification->method('getUser')->willReturnCallback(function () use (&$data) {
			return $data['setUser'][0] ?? '';
		});
		$notification->method('getSubject')->willReturnCallback(function () use (&$data) {
			return $data['setSubject'][0] ?? '';
		});
		$notification->method('getDateTime')->willReturnCallback(function () use (&$data) {
			return $data['setDateTime'][0] ?? new \DateTime();
		});
		return $notification;
	}

	private function makePost(int $id, string $authorId, int $threadId = 5): Post {
		$post = new Post();
		$post->setId($id);
		$post->setAuthorId($authorId);
		$post->setThreadId($threadId);
		return $post;
	}

	public function testMentionIsDeliveredAndRecordedAsNotifiedWhenInstant(): void {
		$this->userEventMapper->expects($this->once())
			->method('record')
			->with('alice', UserEvent::TYPE_MENTION, 42, 5, 'bob', $this->isType('int'), $this->isType('int'));

		$this->service->notifyMentionedUsers(42, 5, 'bob', ['alice']);

		$this->assertCount(1, $this->sent);
		$this->assertSame('mention', $this->sent[0]->getSubject());
	}

	public function testMentionWaitsForDigestWhenMentionsAreNotInstant(): void {
		$this->prefs['alice'] = [
			UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'daily',
			UserPreferencesService::PREF_NOTIFY_MENTIONS_INSTANTLY => false,
		];
		$this->userEventMapper->expects($this->once())
			->method('record')
			->with('alice', UserEvent::TYPE_MENTION, 42, 5, 'bob', $this->isType('int'), null);

		$this->service->notifyMentionedUsers(42, 5, 'bob', ['alice']);

		$this->assertCount(0, $this->sent);
	}

	public function testMentionStaysInstantUnderADigestByDefault(): void {
		$this->prefs['alice'] = [UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'weekly'];

		$this->service->notifyMentionedUsers(42, 5, 'bob', ['alice']);

		$this->assertCount(1, $this->sent);
	}

	public function testSelfMentionIsIgnored(): void {
		$this->userEventMapper->expects($this->never())->method('record');

		$this->service->notifyMentionedUsers(42, 5, 'bob', ['bob']);

		$this->assertCount(0, $this->sent);
	}

	public function testReplyWaitsForDigest(): void {
		$this->prefs['alice'] = [UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'daily'];
		$this->userEventMapper->expects($this->once())
			->method('record')
			->with('alice', UserEvent::TYPE_REPLY, 43, 5, 'bob', $this->isType('int'), null);

		$this->service->notifyPostReply($this->makePost(43, 'bob'), $this->makePost(41, 'alice'), []);

		$this->assertCount(0, $this->sent);
	}

	public function testReplyIsRecordedButNeverSentWhenRepliesAreOff(): void {
		$this->prefs['alice'] = [
			UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'daily',
			UserPreferencesService::PREF_NOTIFY_POST_REPLIES => false,
		];
		$this->userEventMapper->expects($this->once())
			->method('record')
			->with('alice', UserEvent::TYPE_REPLY, 43, 5, 'bob', $this->isType('int'), $this->isType('int'));

		$this->service->notifyPostReply($this->makePost(43, 'bob'), $this->makePost(41, 'alice'), []);

		$this->assertCount(0, $this->sent);
	}

	public function testReplyCoveredByAMentionIsNotRecorded(): void {
		$this->userEventMapper->expects($this->never())->method('record');

		$this->service->notifyPostReply($this->makePost(43, 'bob'), $this->makePost(41, 'alice'), ['alice']);
	}

	public function testThreadSubscribersOnADigestAreSkipped(): void {
		$this->prefs['carol'] = [UserPreferencesService::PREF_NOTIFY_FREQUENCY => 'daily'];
		$subscriptions = [];
		foreach (['alice', 'carol'] as $userId) {
			$s = new ThreadSubscription();
			$s->setUserId($userId);
			$s->setThreadId(5);
			$subscriptions[] = $s;
		}
		$this->subscriptionMapper->method('findByThread')->willReturn($subscriptions);
		$this->postMapper->method('countUnreadInThread')->willReturn(1);

		$this->service->notifyThreadSubscribers(5, 43, 'bob');

		$this->assertSame(['alice'], array_map(fn ($n) => $n->getUser(), $this->sent));
	}

	public function testRemovingAMentionDeletesTheInboxEvent(): void {
		$this->userEventMapper->expects($this->once())
			->method('deleteByUserTypeAndPost')
			->with('alice', UserEvent::TYPE_MENTION, 42);

		$this->service->handleMentionChanges(42, 5, 'bob', 'hi @alice', 'hi there');
	}

	public function testDigestEventCarriesTheTimeItHappened(): void {
		$event = new UserEvent();
		$event->setId(1);
		$event->setUserId('alice');
		$event->setEventType(UserEvent::TYPE_REPLY);
		$event->setPostId(42);
		$event->setThreadId(5);
		$event->setActorId('bob');
		$event->setCreatedAt(1500);

		$this->service->sendDigestEvent($event);

		$this->assertCount(1, $this->sent);
		$this->assertSame('post_reply', $this->sent[0]->getSubject());
		$this->assertSame(1500, $this->sent[0]->getDateTime()->getTimestamp());
	}

	public function testDigestThreadCarriesTheTimeOfItsNewestPost(): void {
		$thread = $this->threadMapper->find(5);

		$this->service->sendDigestThread('alice', $thread, 4);

		$this->assertCount(1, $this->sent);
		$this->assertSame('new_posts', $this->sent[0]->getSubject());
		$this->assertSame(2000, $this->sent[0]->getDateTime()->getTimestamp());
	}
}
