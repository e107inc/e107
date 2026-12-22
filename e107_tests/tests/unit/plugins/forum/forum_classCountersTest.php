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
 */
class forum_classCountersTest extends \Codeception\Test\Unit
{
	use \Test\ExecutionTime;
	use \Test\ForumRows;

	const GUEST = 'e107help probe guest';

	/** @var e107forum */
	private $forum;

	/** @var int */
	private $categoryId;

	protected function _before()
	{
		$this->haveForumTables();

		require_once(e_PLUGIN.'forum/forum_class.php');
		$this->forum = new e107forum(true);

		$this->categoryId = $this->haveForum('e107help probe category');
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	public function testDeletingAThreadCountsItOffAForumWhoseReplyCountIsAlreadyLower()
	{
		$forumId = $this->haveForum('e107help probe forum', $this->categoryId);
		list($threadId) = $this->haveForumThreadWithReplies($forumId, 2, 0, self::GUEST);
		$this->haveForumCounts($forumId, 3, 1);

		$this->forum->threadDelete($threadId);

		self::assertSame(array(2, 0), $this->forumCounts($forumId));
	}

	public function testMovingAThreadCountsItOffAForumWhoseReplyCountIsAlreadyLower()
	{
		$fromId = $this->haveForum('e107help probe forum left', $this->categoryId);
		$toId = $this->haveForum('e107help probe forum joined', $this->categoryId);
		list($threadId) = $this->haveForumThreadWithReplies($fromId, 2, 0, self::GUEST);
		$this->haveForumCounts($fromId, 3, 0);

		$this->forum->threadMove($threadId, $toId);

		self::assertSame(array(2, 0), $this->forumCounts($fromId));
		self::assertSame(array(1, 2), $this->forumCounts($toId));
	}

	public function testRecountingEveryForumKeepsTheRequestsLongerTimeLimit()
	{
		$forumId = $this->haveForum('e107help probe forum', $this->categoryId);
		$this->haveForumThreadWithReplies($forumId, 1, 0, self::GUEST);

		self::assertSame('600', self::executionLimitAfter(600, function ()
		{
			$this->forum->forumUpdateCounts('all', true);
		}), 'recounting the threads and replies of every forum');

		self::assertSame('600', self::executionLimitAfter(600, function ()
		{
			$this->forum->forumUpdateLastpost('forum', 'all', true);
		}), 'finding the last post of every forum and thread');
	}
}
