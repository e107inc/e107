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
class forumThreadOptionsTest extends \Test\Unit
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
		forumThreadOptionsTestProbe::$unserialised = 0;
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
		if(PHP_MAJOR_VERSION < 7)
		{
			self::markTestSkipped('unserialize() has no allowed_classes option before PHP 7, so e107::unserialize() cannot refuse an object there');
		}

		$this->storedOptions(serialize(array('poll' => '1', 'held' => new forumThreadOptionsTestProbe())));

		self::assertSame(0, forumThreadOptionsTestProbe::$unserialised, 'reading the stored options built the object they name');
	}

	/**
	 * @param string $stored thread_options as stored
	 * @return mixed thread_options as {@see e107forum::threadGet()} hands them back
	 */
	private function storedOptions($stored)
	{
		$threadId = $this->haveForumThread('e107help probe thread', $this->forumId, 0, 'e107help probe guest');

		e107::getDb()->createQueryBuilder()->update('forum_thread')
			->set('thread_options', $stored)
			->where('thread_id', $threadId)->execute();

		$thread = $this->forum->threadGet($threadId, false);

		self::assertNotEmpty($thread, 'the thread was not planted');

		return $thread['thread_options'];
	}
}

/**
 * Counts how often it is unserialised, standing in for any object a stored value could name.
 */
class forumThreadOptionsTestProbe
{
	public static $unserialised = 0;

	public function __wakeup()
	{
		self::$unserialised++;
	}
}
