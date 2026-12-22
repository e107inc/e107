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
 * A forum notification sent to a user class reaches only its members who may view the forum it is about, and those who may manage the forum.
 */
class forumNotifyRecipientsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ForumRows;

	/** A class no row defines, held only by whoever carries its number. */
	const STAFF = 5;

	const ALL = array('notifyforumadmin', 'notifymainadmin', 'notifynewsadmin', 'notifyoutsider', 'notifystaff', 'notifyunderadmins');

	/** Those of ALL who may read what stands in the staff forum. */
	const READERS = array('notifyforumadmin', 'notifymainadmin', 'notifystaff');

	/** @var int */
	private $public;

	/** @var int */
	private $staff;

	/** @var int */
	private $belowStaff;

	protected function _before()
	{
		$this->haveForumTables();

		$category = $this->haveForum('e107help notify category');
		$staffCategory = $this->haveForum('e107help notify staff category', 0, self::STAFF);
		$this->public = $this->haveForum('e107help notify public forum', $category);
		$this->staff = $this->haveForum('e107help notify staff forum', $category, self::STAFF);
		$this->belowStaff = $this->haveForum('e107help notify forum below staff', $staffCategory);

		$forumPlugin = (int) e107::getDb()->retrieve('plugin', 'plugin_id', "plugin_path = 'forum'");
		self::assertGreaterThan(0, $forumPlugin);

		foreach(array(
			'notifyoutsider'    => array(),
			'notifystaff'       => array('user_class' => (string) self::STAFF),
			'notifymainadmin'   => array('user_admin' => 1, 'user_perms' => '0'),
			'notifyforumadmin'  => array('user_admin' => 1, 'user_perms' => 'H.P'.$forumPlugin.'.'),
			'notifynewsadmin'   => array('user_admin' => 1, 'user_perms' => 'H.'),
			'notifyunderadmins' => array('user_class' => (string) e_UC_MAINADMIN),
		) as $name => $fields)
		{
			$this->haveForumRow('user', 'user_id', \Test\Rows::user($fields + array(
				'user_name' => $name, 'user_loginname' => $name, 'user_email' => $name.'@example.test',
			)));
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
			array('user_forum_topic_updated', 'thread'),
			array('user_forum_topic_deleted', 'row'),
			array('user_forum_post_created', 'post'),
			array('user_forum_post_updated', 'post'),
			array('user_forum_post_deleted', 'thread'),
			array('user_forum_post_report', 'report'),
		);
	}

	/**
	 * @dataProvider events
	 * @param string $event
	 * @param string $shape
	 */
	public function testOnlyMembersWhoMayViewTheForumAreSentItsNotifications($event, $shape)
	{
		self::assertSame(self::ALL, $this->sentTo($event, $this->eventData($shape, $this->public)));
		self::assertSame(self::READERS, $this->sentTo($event, $this->eventData($shape, $this->staff)));
	}

	public function testTheClassOfTheCategoryAboveTheForumCountsToo()
	{
		self::assertSame(self::READERS, $this->sentTo('user_forum_post_created', $this->eventData('post', $this->belowStaff)));
	}

	public function testAMoveIsToldOnlyToThoseWhoMayViewBothForums()
	{
		$staff = $this->eventData('row', $this->staff);
		$public = $this->eventData('row', $this->public);

		self::assertSame(self::READERS, $this->sentTo('user_forum_topic_moved', array('old_thread' => $staff, 'new_thread' => $public)));
		self::assertSame(self::READERS, $this->sentTo('user_forum_topic_moved', array('old_thread' => $public, 'new_thread' => $staff)));
	}

	/**
	 * @param string $event
	 * @param array $data what the event's caller passes it
	 * @return string[] the names of this test's users the notification goes to, with the event set to Members
	 */
	private function sentTo($event, array $data)
	{
		$php = "e107::plugLan('forum', 'global', true); require_once(e_HANDLER.'notify_class.php'); require_once(e_PLUGIN.'forum/e_notify.php'); \$notify = new forum_notify; ";
		$php .= "\$notify->notify_prefs['event']['".$event."'] = array('class' => (string) e_UC_MEMBER, 'include' => 'forum', 'legacy' => '0'); ";
		$php .= "\$notify->".$event."(".var_export($data, true)."); ";
		$php .= "echo print_r(e107::getMessage()->getAll('default', true), true);";

		$printed = $this->outputOfBootedCli($php, '', array('e_DEBUG_NOTIFY' => true));
		self::assertStringContainsString('Mailing is simulated', $printed);
		preg_match_all('#\bnotify(?:outsider|staff|mainadmin|forumadmin|newsadmin|underadmins)\b(?!@)#', $printed, $names);
		$names = array_values(array_unique($names[0]));
		sort($names);

		return $names;
	}

	/**
	 * @param string $shape
	 * @param int $forumId
	 * @return array
	 */
	private function eventData($shape, $forumId)
	{
		$threadId = $this->haveForumThread('e107help notify thread', $forumId);
		$postId = $this->haveForumPost('e107help notify post', $threadId, $forumId);

		switch($shape)
		{
			case 'post':
				return array('post_id' => $postId, 'thread_sef' => 'probe');

			case 'report':
				return array('thread_id' => $threadId, 'notify_message' => 'e107help notify report');

			case 'thread':
				return array('thread_id' => $threadId, 'post_thread' => $threadId, 'post_id' => $postId, 'post_entry' => 'e107help notify post');
		}

		return array('thread_id' => $threadId, 'thread_name' => 'e107help notify thread', 'forum_id' => $forumId, 'forum_name' => 'e107help forum', 'forum_sef' => 'probe');
	}
}
