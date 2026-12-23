<?php
/*
 * e107 website system
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Reads a thread's stored options back through {@see e107forum::threadGet()}.
 *
 * @group plugins
 */
class forumThreadOptionsTest extends \Codeception\Test\Unit
{
	use \Test\ForumRows;

	/** @var e107forum */
	private $forum;

	/** @var int */
	private $forumId;

	protected function _before()
	{
		$this->haveForumTables();

		require_once(e_PLUGIN.'forum/forum_class.php');
		$this->forum = new e107forum(true);

		$this->forumId = $this->haveForum('e107help probe forum', $this->haveForum('e107help probe category'));
		\Test\CountedObject::$built = 0;
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	public function testAThreadsOptionsReadBackAsTheyWereStored()
	{
		$options = array('poll' => '1', 'sticky' => 0, 'note' => "it's \"quoted\" \\ and\nsplit");

		self::assertSame($options, $this->storedOptions(serialize($options)));
	}

	public function testReadingAThreadsOptionsBuildsNoObjectTheyName()
	{
		$options = $this->storedOptions(serialize(array('poll' => '1', 'held' => new \Test\CountedObject())));

		self::assertSame(array(), $options);
		self::assertSame(0, \Test\CountedObject::$built, 'reading the stored options built the object they name');
	}

	/**
	 * @param string $stored thread_options as stored
	 * @return mixed thread_options as {@see e107forum::threadGet()} hands them back
	 */
	private function storedOptions($stored)
	{
		$threadId = $this->haveForumThread('e107help probe thread', $this->forumId, 0, 'e107help probe guest');

		e107::getDb()->update('forum_thread', array('data' => array('thread_options' => $stored), '_FIELD_TYPES' => array('thread_options' => 'escape'), 'WHERE' => 'thread_id = '.(int) $threadId));

		$thread = $this->forum->threadGet($threadId, false);

		self::assertNotEmpty($thread, 'the thread was not planted');

		return $thread['thread_options'];
	}
}
