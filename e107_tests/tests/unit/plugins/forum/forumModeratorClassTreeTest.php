<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Who moderates a forum when its moderator class sits in a class tree.
 *
 * @group plugins
 */
class forumModeratorClassTreeTest extends \Test\Unit
{
	use \Test\ClassTreeRows;
	use \Test\ForumRows;

	/** @var int */
	private $categoryId;

	protected function _before()
	{
		$this->haveForumTables();

		require_once(e_PLUGIN.'forum/forum_class.php');

		$this->keepClassTree();

		$this->categoryId = $this->haveForum('e107help moderator tree category');
	}

	protected function _after()
	{
		$this->restoreClassTree();
		$this->dropForumRows();
	}

	public function testAClassUnderMembersIsModeratedOnlyByItsOwnMembers()
	{
		$moderators = $this->haveClass('e107help mods under members', e_UC_MEMBER);
		$this->haveUser('member', '');
		$this->haveUser('holder', (string) $moderators);

		$this->assertModeratedBy($moderators, array('holder'));
	}

	public function testMainAdminAtopTheDefaultTreeModeratesWithoutTheAdminsBeneathIt()
	{
		$this->haveDefaultTree();
		$beneath = $this->haveClass('e107help mods beneath admins and mods', e_UC_ADMINMOD);

		$this->haveUser('member', '');
		$this->haveUser('admin', '', 1, '1.2.3');
		$this->haveUser('main admin', '', 1, '0');
		$this->haveUser('admins and mods', (string) e_UC_ADMINMOD);
		$this->haveUser('beneath', (string) $beneath);

		$this->assertModeratedBy(e_UC_MAINADMIN, array('main admin'));
		$this->assertModeratedBy($beneath, array('admins and mods', 'beneath'));
	}

	public function testAMemberOfAChildClassModeratesWhereTheParentClassDoes()
	{
		$parent = $this->haveClass('e107help mods parent', e_UC_PUBLIC);
		$child = $this->haveClass('e107help mods child', $parent);

		$this->haveUser('member', '');
		$this->haveUser('parent', (string) $parent);
		$this->haveUser('child', (string) $child);

		$this->assertModeratedBy($parent, array('parent', 'child'));
		$this->assertModeratedBy($child, array('child'));
	}

	public function testAFlatTreeKeepsItsModerators()
	{
		$everyone = $this->haveClass('e107help mods under everyone', e_UC_PUBLIC);
		$noOne = $this->haveClass('e107help mods under no one', e_UC_NOBODY);

		$this->haveUser('member', '');
		$this->haveUser('admin', '', 1, '1.2.3');
		$this->haveUser('main admin', '', 1, '0');
		$this->haveUser('everyone', (string) $everyone);
		$this->haveUser('no one', (string) $noOne);

		$this->assertModeratedBy($everyone, array('everyone'));
		$this->assertModeratedBy($noOne, array('no one'));
		$this->assertModeratedBy(e_UC_MAINADMIN, array('main admin'));
		$this->assertModeratedBy(e_UC_ADMIN, array('admin', 'main admin'));

		foreach($this->moderatorIds($this->haveModeratedForum(e_UC_PUBLIC)) as $path => $ids)
		{
			self::assertSame(array(), $this->planted($ids),
				$path.' for a forum whose moderator class is still the default, Everyone');
		}
	}

	public function testForcingTheModeratorListReadsItAgain()
	{
		$moderators = $this->haveClass('e107help mods forced', e_UC_PUBLIC);
		$this->haveUser('first', (string) $moderators);

		$forum = new e107forum(true);
		self::assertSame($this->idsOf(array('first')),
			$this->planted(array_keys($forum->forumGetMods($moderators))));

		$this->haveUser('second', (string) $moderators);
		self::assertSame($this->idsOf(array('first', 'second')),
			$this->planted(array_keys($forum->forumGetMods($moderators, true))));
	}

	/**
	 * Asserts the planted users the forum plugin counts as moderators of a
	 * forum moderated by $classId, on every path that asks, and that they are
	 * the planted users whose own class list holds $classId.
	 *
	 * @param int $classId
	 * @param string[] $expected roles
	 * @return void
	 */
	private function assertModeratedBy($classId, array $expected)
	{
		$expected = $this->idsOf($expected);
		self::assertSame($expected, $this->holdersAmongPlanted($classId),
			'premise: the planted users holding class '.$classId.' by their own class list');

		$forum = $this->haveModeratedForum($classId);

		foreach($this->moderatorIds($forum) as $path => $ids)
		{
			self::assertSame($expected, $this->planted($ids), $path.' for a forum moderated by class '.$classId);
		}
	}

	/**
	 * @param array $forum forum, thread and post ids
	 * @return array[] user ids per path that decides moderation
	 */
	private function moderatorIds(array $forum)
	{
		$byForum = new e107forum(true);
		$byThread = new e107forum(true);
		$byPost = new e107forum(true);
		$listed = new e107forum(true);

		return array(
			'getModeratorUserIdsByForumId()'  => $byForum->getModeratorUserIdsByForumId($forum['forum']),
			'getModeratorUserIdsByThreadId()' => $byThread->getModeratorUserIdsByThreadId($forum['thread']),
			'getModeratorUserIdsByPostId()'   => $byPost->getModeratorUserIdsByPostId($forum['post']),
			'forumGetMods()'                  => array_keys($listed->forumGetMods($forum['moderators'])),
		);
	}

	/**
	 * @param array $ids
	 * @return int[] the planted users among $ids, sorted
	 */
	private function planted(array $ids)
	{
		$planted = array_values(array_intersect($this->users, array_map('intval', $ids)));
		sort($planted);

		return $planted;
	}

	/**
	 * @param int $classId the forum's moderator class
	 * @return array forum, thread, post and moderators
	 */
	private function haveModeratedForum($classId)
	{
		$forumId = $this->haveForum('e107help moderated by '.$classId, $this->categoryId);

		e107::getDb()->createQueryBuilder()->update('forum')
			->set('forum_moderators', (int) $classId)
			->where('forum_id', $forumId)->execute();

		$threadId = $this->haveForumThread('e107help moderated thread', $forumId);

		return array(
			'forum'      => $forumId,
			'thread'     => $threadId,
			'post'       => $this->haveForumPost('e107help moderated post', $threadId, $forumId),
			'moderators' => (int) $classId,
		);
	}
}
