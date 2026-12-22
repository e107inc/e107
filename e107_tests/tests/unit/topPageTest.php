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
 * @see https://github.com/e107inc/e107/issues/6831
 * @see https://github.com/e107inc/e107/issues/6939
 */
class topPageTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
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

	public function testAVisitorWhoMayReadNoForumSendsNoFailingQuery()
	{
		$this->haveForum('e107help top probe forum', $this->haveForum('e107help top probe category', 0, e_UC_NOBODY), e_UC_NOBODY);

		$page = $this->renderActiveTopics('0.active');

		self::assertSame(0, $this->viewableForums($page),
			"the visitor may read a forum, so the empty list was never measured:\n".$page);

		self::assertLeftNoQueryError($page, "the most active topics query failed:\n".$page);
	}

	public function testANegativeOffsetOrPageSizeSendsNoFailingQuery()
	{
		$this->haveForum('e107help top probe forum', $this->haveForum('e107help top probe category'));

		foreach(array('-1.active', '0.active.forum.-1') as $query)
		{
			$page = $this->renderActiveTopics($query);

			self::assertGreaterThan(0, $this->viewableForums($page),
				"the visitor may read no forum, so on the unfixed page the empty IN () list, not the paging, would fail the query:\n".$page);

			self::assertLeftNoQueryError($page, "the most active topics query for top.php?".$query." failed:\n".$page);
		}
	}

	public function testThePageLinksCountOnlyTheThreadsTheVisitorMayRead()
	{
		$this->haveTwoReadableThreadsAndTwoHidden();

		$this->assertActiveTopicsPagedOverTwoThreads($this->renderActiveTopics('0.active.forum.1'));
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

	public function testTheTopCommentersLinkToAProfileByIdAndPrintANameAsText()
	{
		$id = $this->haveMemberNamed(self::storedName(), 'e107tests_top_commenter');
		e107::getDb()->update('user', 'user_comments = 999999 WHERE user_id = '.$id);

		$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '0.top.comment'));

		self::assertStringNotContainsString('<name-x', $page);
		self::assertStringContainsString("href='".e107::getUrl()->create('user/profile/view', array('id' => $id))."'>".self::storedNameAsText().'</a>', $page);
	}

	/**
	 * @param string $query the query string top.php is opened with
	 * @return string the page, with the number of forums the child may view and the error its last query left behind
	 */
	private function renderActiveTopics($query)
	{
		$seed = "require_once(e_PLUGIN.'forum/forum_class.php'); ";
		$seed .= "echo \"\\n@@VIEWABLE=\", count(e107forum::visibleForumIds('view')), \"@@\\n\"; ";
		$seed .= self::queryErrorProbe();

		return $this->renderInBootedCli('top.php', $seed, '', array('e_QUERY' => $query));
	}

	/**
	 * @param string $page
	 * @return int
	 */
	private function viewableForums($page)
	{
		self::assertSame(1, preg_match('/@@VIEWABLE=(\d+)@@/', $page, $match), "the child never counted its forums:\n".$page);

		return (int) $match[1];
	}
}
