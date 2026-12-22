<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The most active topics section of top.php.
 *
 * top.php's lists of active threads and top commenters link each member to a profile by id alone, and print the name as text.
 *
 * @see https://github.com/e107inc/e107/issues/6939
 */
class topPageTest extends \Test\Unit
{
	use \Test\ForumRows;
	use \Test\MemberRows;

	protected function _before()
	{
		$this->haveForumTables();
	}

	protected function _after()
	{
		$this->dropForumRows();
		$this->dropMemberRows();
	}

	public function testThePageLinksCountOnlyTheThreadsTheVisitorMayRead()
	{
		$this->haveTwoReadableThreadsAndTwoHidden();

		$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '0.active.forum.1'));

		$this->assertActiveTopicsPagedOverTwoThreads($page);
	}

	public function testTheActiveThreadsLinkTheirStarterAndLastPosterByIdAndPrintANameAsText()
	{
		$id = $this->haveMemberNamed(self::storedName(), 'e107tests_top_poster');
		$forumId = $this->haveForum('e107tests top forum', $this->haveForum('e107tests top category'));
		$this->haveForumThread('e107tests active thread', $forumId, $id);

		$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '0.active'));

		self::assertStringNotContainsString('<name-x', $page);
		self::assertSame(2, substr_count($page, "href='".e107::getUrl()->create('user/profile/view', array('id' => $id))."'>".self::storedNameAsText().'</a>'), $page);
	}

	public function testTheTopPostersAreRankedFromOneWhenTheOffsetIsNegative()
	{
		$id = $this->haveMemberNamed('e107tests top poster', 'e107tests_top_ranked');
		e107::getDb()->createQueryBuilder()->insert('user_extended')->values(array('user_extended_id' => $id, 'user_plugin_forum_posts' => 999999))->execute();

		try
		{
			$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '-1.top.forum'));
		}
		finally
		{
			e107::getDb()->createQueryBuilder()->delete('user_extended')->where('user_extended_id', $id)->execute();
		}

		self::assertSame(1, preg_match("#class='forumheader3'>(-?\d+)</td>\s*<td[^>]*><a [^>]*>e107tests top poster</a>#", $page, $rank), $page);
		self::assertSame('1', $rank[1]);
	}

	public function testTheTopCommentersLinkToAProfileByIdAndPrintANameAsText()
	{
		$id = $this->haveMemberNamed(self::storedName(), 'e107tests_top_commenter');
		e107::getDb()->createQueryBuilder()->update('user')->set('user_comments', 999999)->where('user_id', $id)->execute();

		$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '0.top.comment'));

		self::assertStringNotContainsString('<name-x', $page);
		self::assertStringContainsString("href='".e107::getUrl()->create('user/profile/view', array('id' => $id))."'>".self::storedNameAsText().'</a>', $page);
	}
}
