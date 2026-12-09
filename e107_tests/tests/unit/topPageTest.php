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

	/** @var int[] members {@see topPageTest::haveTwoForumPosters()} gave a forum post count */
	private $posters = array();

	protected function _after()
	{
		foreach($this->posters as $id)
		{
			e107::getDb()->delete('user_extended', 'user_extended_id = '.$id);
		}

		$this->posters = array();
		$this->dropForumRows();
		$this->dropMemberRows();
	}

	public function testThePageLinksCountOnlyTheThreadsTheVisitorMayRead()
	{
		$this->haveTwoReadableThreadsAndTwoHidden();

		$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '0.active.forum.1'));

		$this->assertActiveTopicsPagedOverTwoThreads($page);
	}

	/**
	 * A site whose e_SELF follows the address typed, as the multisite plugin's e_SELF_OVERRIDE makes it.
	 *
	 * @dataProvider pagedLists
	 */
	public function testThePageLinksKeepAnAddressHoldingCommas($list)
	{
		$this->haveTwoReadableThreadsAndTwoHidden();
		$this->haveTwoForumPosters();

		$page = $this->renderInBootedCli('top.php', '', '', array('e_SELF_OVERRIDE' => true, 'e_QUERY' => '0.'.$list),
			array('REQUEST_URI' => '/top.php'.\Test\PagerAddress::COMMA_PATH.'?0.'.$list, 'QUERY_STRING' => '0.'.$list));

		self::assertStringContainsString('/top.php/talk%2Crelabelled%2Crelabelled/?1.'.$list, $page,
			"no page link keeps the address and reaches the second page:\n".$page);
		\Test\PagerAddress::seePagesLabelledByNumber($this, $page);
	}

	/**
	 * @return array[] what {@see topPageTest::testThePageLinksKeepAnAddressHoldingCommas()} takes
	 */
	public function pagedLists()
	{
		return array(
			'the most active topics' => array('active.forum.1'),
			'the top forum posters'  => array('top.forum.1'),
		);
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

	private function haveTwoForumPosters()
	{
		foreach(array('e107tests_top_poster_a', 'e107tests_top_poster_b') as $loginName)
		{
			$id = $this->haveMemberNamed($loginName, $loginName);
			e107::getDb()->createQueryBuilder()->replace('user_extended')->values(array('user_extended_id' => $id, 'user_plugin_forum_posts' => 5))->execute();
			$this->posters[] = $id;
		}
	}
}
