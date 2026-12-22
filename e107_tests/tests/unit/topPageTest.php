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

	public function testTheActiveThreadsLinkToTheThreadAndToItsForum()
	{
		$forumId = $this->haveForum('e107tests top forum', $this->haveForum('e107tests top category'));
		$threadId = $this->haveForumThread('e107tests active thread', $forumId);

		$addresses = array(
			1 => array('forum/e107tests-top-forum/'.$threadId.'/e107tests-active-thread/', 'forum/e107tests-top-forum/'),
			0 => array('e107_plugins/forum/forum_viewtopic.php?id='.$threadId, 'e107_plugins/forum/forum_viewforum.php?id='.$forumId),
		);

		foreach($addresses as $friendly => $address)
		{
			$page = $this->renderInBootedCli('top.php', "e107::getConfig()->setPref('e_url_list/forum', ".$friendly."); ", '', array('e_QUERY' => '0.active'));

			self::assertStringContainsString("<a href='".e_HTTP.$address[0]."'>e107tests active thread</a>", $page);
			self::assertStringContainsString("<a href='".e_HTTP.$address[1]."'>e107tests top forum</a>", $page);
		}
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

	public function testTheTopCommentersLinkToAProfileByIdAndPrintANameAsText()
	{
		$id = $this->haveMemberNamed(self::storedName(), 'e107tests_top_commenter');
		e107::getDb()->createQueryBuilder()->update('user')->set('user_comments', 999999)->where('user_id', $id)->execute();

		$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '0.top.comment'));

		self::assertStringNotContainsString('<name-x', $page);
		self::assertStringContainsString("href='".e107::getUrl()->create('user/profile/view', array('id' => $id))."'>".self::storedNameAsText().'</a>', $page);
	}
}
