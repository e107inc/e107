<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The forum's notifications, whose HTML body names the thread each one is about.
 */
class e_notifyTest extends \Codeception\Test\Unit
{
	use \Test\ForumRows;

	/** @var int */
	private $forumId;

	/** @var int */
	private $threadId;

	/** @var int */
	private $postId;

	protected function _before()
	{
		$this->haveForumTables();

		$category = $this->haveForum('e107help probe category');
		$this->forumId = $this->haveForum('e107help probe forum', $category);
		$this->threadId = $this->haveForumThread($this->storedMarkupName(), $this->forumId);
		$this->postId = $this->haveForumPost('e107help probe post', $this->threadId, $this->forumId);

		require_once(e_HANDLER.'notify_class.php');
		require_once(e_PLUGIN.'forum/e_notify.php');

		if(property_exists('forum_notify', 'mailed'))
		{
			(new \e107\Reflection\ReflectionProperty('forum_notify', 'mailed'))->setValue(null, array());
		}
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	/**
	 * @return array each event that names a thread, and what its caller passes it
	 */
	public function events()
	{
		return array(
			array('user_forum_topic_created', 'post'),
			array('user_forum_topic_created_probationary', 'post'),
			array('user_forum_topic_moved', 'moved'),
			array('user_forum_topic_deleted', 'row'),
			array('user_forum_topic_updated', 'thread'),
			array('user_forum_post_created', 'post'),
			array('user_forum_post_updated', 'post'),
			array('user_forum_post_deleted', 'thread'),
		);
	}

	/**
	 * @dataProvider events
	 * @param string $event
	 * @param string $shape
	 */
	public function testANotificationPrintsTheThreadNameAsText($event, $shape)
	{
		$message = '';
		$notify = $this->make('forum_notify', array('sendForAuthor' => function ($author, $id, $subject, $body) use (&$message)
		{
			$message = $body;
		}));
		$notify->$event($this->eventData($shape));

		$this->assertNamePrintedAsText($message);
	}

	/**
	 * @return array[] the event that gives way, the one of the same save that names its topic, and whether that one fires first
	 */
	public function companions()
	{
		return array(
			'a new topic'                  => array('user_forum_post_created', 'user_forum_topic_created', false),
			'a new topic by a new member'  => array('user_forum_post_created', 'user_forum_topic_created_probationary', false),
			'a reply'                      => array('user_forum_topic_updated', 'user_forum_post_created', true),
			'an edit of the first post'    => array('user_forum_post_updated', 'user_forum_topic_updated', true),
		);
	}

	/**
	 * @dataProvider companions
	 * @param string $event
	 * @param string $companion
	 * @param bool $companionFirst
	 */
	public function testAnEventIsNotMailedToThoseItsCompanionTells($event, $companion, $companionFirst)
	{
		foreach(array(
			'a class'              => array(array('class' => '254'), array('class' => '254')),
			'a class, stale email' => array(array('class' => '254', 'email' => 'old@example.com'), array('class' => 254, 'email' => '')),
			'an address'           => array(array('class' => 'email', 'email' => 'a@example.com'), array('class' => 'email', 'email' => 'a@example.com')),
			'a router'             => array(array('class' => 'probe::send', 'recipient' => '#a'), array('class' => 'probe::send', 'recipient' => '#a')),
		) as $told => $settings)
		{
			self::assertSame(array(), $this->mailed($event, $settings[0], $companion, $settings[1], $companionFirst), $told);
		}
	}

	/**
	 * @dataProvider companions
	 * @param string $event
	 * @param string $companion
	 * @param bool $companionFirst
	 */
	public function testAnEventIsStillMailedToThoseItsCompanionDoesNotTell($event, $companion, $companionFirst)
	{
		foreach(array(
			'the companion tells nobody'      => array(array('class' => '254'), array('class' => '255')),
			'the companion was never set'     => array(array('class' => '254'), null),
			'the companion tells a class'     => array(array('class' => '254'), array('class' => '253')),
			'the companion tells an address'  => array(array('class' => 'email', 'email' => 'a@example.com'), array('class' => 'email', 'email' => 'b@example.com')),
			'the companion tells a recipient' => array(array('class' => 'probe::send', 'recipient' => '#a'), array('class' => 'probe::send', 'recipient' => '#b')),
		) as $told => $settings)
		{
			self::assertSame(array($event), $this->mailed($event, $settings[0], $companion, $settings[1], $companionFirst), $told);
		}
	}

	/**
	 * A listener of a plugin's can stop the companion event before its mail, and a companion mailed for one save says nothing of the next.
	 */
	public function testAnEventIsMailedWhenItsCompanionWasStoppedBeforeItsMail()
	{
		$toMembers = array('class' => '254');

		foreach(array('user_forum_topic_updated' => 'user_forum_post_created', 'user_forum_post_updated' => 'user_forum_topic_updated') as $event => $companion)
		{
			self::assertSame(array($event), $this->mailed($event, $toMembers, $companion, $toMembers), $event);
			self::assertSame(array(), $this->mailed($event, $toMembers, $companion, $toMembers, true), $event);
			self::assertSame(array($event), $this->mailed($event, $toMembers, $companion, $toMembers), $event);
		}
	}

	/**
	 * Admin > Notify keeps one entry for each event, whichever plugin offers it, and that plugin may be gone.
	 */
	public function testANewTopicsPostIsMailedWhenTheTopicEventIsSetForAnotherPlugin()
	{
		$toMembers = array('class' => '254');

		foreach(array('user_forum_topic_created', 'user_forum_topic_created_probationary') as $companion)
		{
			self::assertSame(array('user_forum_post_created'), $this->mailed('user_forum_post_created', $toMembers, $companion, $toMembers + array('include' => 'probe')), $companion);
		}
	}

	/**
	 * A router answers false for a message that it could not send.
	 */
	public function testAnEventIsSentWhenTheRouterRefusedItsCompanion()
	{
		$toRouter = array('class' => 'probe::send', 'recipient' => '#a');

		foreach(array('user_forum_topic_updated' => 'user_forum_post_created', 'user_forum_post_updated' => 'user_forum_topic_updated') as $event => $companion)
		{
			self::assertSame(array($event), $this->mailed($event, $toRouter, $companion, $toRouter, true, false), $event);
		}
	}

	/**
	 * @dataProvider companions
	 * @param string $event
	 */
	public function testAnEventWithoutACompanionIsMailed($event)
	{
		self::assertSame(array($event), $this->mailed($event, array('class' => '254')));
	}

	/**
	 * @param string $event the event fired
	 * @param array $eventSet what Admin > Notify holds for $event
	 * @param string|null $companion the event it names as fired for the same save
	 * @param array|null $companionSet what it holds for $companion, null when nothing is stored
	 * @param bool $companionMailed whether $companion is mailed before $event fires
	 * @param bool|null $answer what sending answers: null for a mail, a router's own answer for a router
	 * @return string[] the events mailed once $event fires
	 */
	private function mailed($event, array $eventSet, $companion = null, $companionSet = null, $companionMailed = false, $answer = null)
	{
		$mailed = array();
		$notify = $this->make('forum_notify', array('sendForAuthor' => function ($author, $id) use (&$mailed, $answer)
		{
			$mailed[] = $id;

			return $answer;
		}));
		$notify->notify_prefs = array('event' => array($event => $eventSet + array('include' => 'forum')));
		$data = $this->eventData('thread');

		if($companionSet !== null)
		{
			$notify->notify_prefs['event'][$companion] = $companionSet + array('include' => 'forum');
		}

		if($companionMailed)
		{
			$notify->$companion($data);
			self::assertSame(array($companion), $mailed);
			$mailed = array();
		}

		if($companion !== null)
		{
			$data['companion_event'] = $companion;
		}

		self::assertTrue($notify->$event($data), 'the event no longer reads as handled');

		return $mailed;
	}

	/**
	 * @param string $shape
	 * @return array
	 */
	private function eventData($shape)
	{
		$row = array(
			'thread_id'   => $this->threadId,
			'thread_name' => $this->storedMarkupName(),
			'thread_sef'  => 'probe',
			'forum_id'    => $this->forumId,
			'forum_name'  => 'e107help probe forum',
			'forum_sef'   => 'probe',
		);

		switch($shape)
		{
			case 'post':
				return array('post_id' => $this->postId, 'thread_sef' => 'probe');

			case 'thread':
				return array('thread_id' => $this->threadId, 'post_thread' => $this->threadId, 'post_id' => $this->postId, 'post_entry' => 'e107help probe post');

			case 'moved':
				return array('old_thread' => $row, 'new_thread' => $row);
		}

		return $row;
	}
}
