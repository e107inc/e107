<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The events {@see e107forum} fires for each save, and the companion each names, run in a booted child as a member no other test writes posts for.
 *
 * @group plugins
 */
class forum_classEventsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ForumRows;

	const MEMBER = 947190;

	/** @var int */
	private $forumId;

	protected function _before()
	{
		$this->haveForumTables();
		$this->forumId = $this->haveForum('e107help events forum', $this->haveForum('e107help events category'));
	}

	protected function _after()
	{
		e107::getDb()->delete('forum_post', 'post_forum = '.$this->forumId);
		e107::getDb()->delete('forum_thread', 'thread_forum_id = '.$this->forumId);
		$this->dropForumRows();
	}

	public function testEachSaveFiresItsEventsInOrderAndNamesTheOneThatTellsOfItToo()
	{
		self::assertSame(array(
			'a first topic'         => array(array('user_forum_post_created', 'user_forum_topic_created_probationary'), array('user_forum_topic_created_probationary', null)),
			'a second topic'        => array(array('user_forum_post_created', 'user_forum_topic_created'), array('user_forum_topic_created', null)),
			'a topic with no post'  => array(array('user_forum_topic_created', null)),
			'a reply'               => array(array('user_forum_post_created', null), array('user_forum_topic_updated', 'user_forum_post_created')),
			'a reply edited after its topic' => array(array('user_forum_topic_updated', null), array('user_forum_post_updated', null)),
			'the first post edited' => array(array('user_forum_post_updated', 'user_forum_topic_updated')),
			'a reply edited'        => array(array('user_forum_post_updated', null)),
			'two topics at once'    => array(array('user_forum_topic_updated', null), array('user_forum_post_updated', null), array('user_forum_post_updated', 'user_forum_topic_updated')),
		), $this->eventsOfEachSave());
	}

	/**
	 * @return array[] for each save, its events in the order they fired, each with its 'companion_event'
	 */
	private function eventsOfEachSave()
	{
		$php = "e107::getConfig()->setPref('plug_installed/forum', '2.0'); ";
		$php .= "require_once(e_PLUGIN.'forum/forum_class.php'); ";
		$php .= "\$GLOBALS['currentUser'] = array('user_plugin_forum_viewed' => ''); ";
		$php .= "class forumEventsProbe { public static \$fired = array(); public static function note(\$data, \$event) { self::\$fired[] = array(\$event, isset(\$data['companion_event']) ? \$data['companion_event'] : null); } } ";
		$php .= "foreach(array('user_forum_topic_created', 'user_forum_topic_created_probationary', 'user_forum_topic_updated', 'user_forum_post_created', 'user_forum_post_updated') as \$event) { e107::getEvent()->register(\$event, array('forumEventsProbe', 'note')); } ";
		$php .= "\$forum = new e107forum(); ";
		$php .= "\$post = function(\$entry, \$thread = 0) { return array('post_entry' => \$entry, 'post_forum' => ".$this->forumId.", 'post_thread' => \$thread, 'post_datestamp' => time(), 'post_user' => ".self::MEMBER.", 'post_ip' => '127.0.0.1'); }; ";
		$php .= "\$topic = array('thread_name' => 'e107help events topic', 'thread_forum_id' => ".$this->forumId.", 'thread_active' => 1, 'thread_datestamp' => time(), 'thread_lastpost' => time(), 'thread_user' => ".self::MEMBER.", 'thread_lastuser' => ".self::MEMBER.", 'thread_options' => ''); ";
		$php .= "\$saves = array(); ";
		$php .= "\$save = function(\$name, \$result) use (&\$saves) { \$saves[\$name] = forumEventsProbe::\$fired; forumEventsProbe::\$fired = array(); return \$result; }; ";
		$php .= "\$first = \$save('a first topic', \$forum->threadAdd(\$topic, \$post('first'))); ";
		$php .= "\$second = \$save('a second topic', \$forum->threadAdd(\$topic, \$post('second'))); ";
		$php .= "\$save('a topic with no post', \$forum->threadAdd(\$topic, false)); ";
		$php .= "\$reply = \$save('a reply', \$forum->postAdd(\$post('reply', \$first['threadid']))); ";
		$php .= "\$forum->threadUpdate(\$first['threadid'], array('thread_name' => 'e107help renamed')); ";
		$php .= "\$save('a reply edited after its topic', \$forum->postUpdate(\$reply, array('post_entry' => 'reply edited first'))); ";
		$php .= "\$save('the first post edited', \$forum->postUpdate(\$first['postid'], array('post_entry' => 'first edited'))); ";
		$php .= "\$save('a reply edited', \$forum->postUpdate(\$reply, array('post_entry' => 'reply edited'))); ";
		$php .= "\$forum->threadUpdate(\$first['threadid'], array('thread_name' => 'e107help renamed again')); ";
		$php .= "\$forum->postUpdate(\$second['postid'], array('post_entry' => 'second edited')); ";
		$php .= "\$save('two topics at once', \$forum->postUpdate(\$first['postid'], array('post_entry' => 'first edited again'))); ";
		$php .= "echo \"\\nFORUM_EVENTS=\", json_encode(\$saves), \"\\n\"; ";

		$output = $this->outputOfBootedCli($php, self::buffered(), array('USERID' => self::MEMBER) + self::visitor());

		return self::reportedAfter(explode("\n", $output), 'FORUM_EVENTS=', 'the child saving topics and posts');
	}
}
