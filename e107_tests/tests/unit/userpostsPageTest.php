<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * userposts.php's lists of a member's forum posts and comments.
 *
 * @see https://github.com/e107inc/e107/discussions/5900
 */
class userpostsPageTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ForumRows;
	use \Test\MemberRows;
	use \Test\NewsRows;

	/** A request path with a curly bracket in it, as REQUEST_URI holds it. */
	const BRACKETED = '/userposts.php/talk}';

	/** @var int[] comment_id of every comment {@see userpostsPageTest::haveACommentBy()} planted */
	private $comments = array();

	protected function _before()
	{
		e107::coreLan('userposts');

		$this->haveForumTables();
	}

	protected function _after()
	{
		foreach($this->comments as $id)
		{
			e107::getDb()->delete('comments', 'comment_id = '.$id);
		}

		$this->comments = array();
		$this->removeNewsItems();
		$this->dropForumRows();
		$this->dropMemberRows();
	}

	public function testAMemberWithNoPostTheVisitorMayReadIsShownNoPostsFromAnEmptyResult()
	{
		$this->havePostIn(e_UC_NOBODY);

		$this->assertNoPostsFromAnEmptyResult($this->renderForumPosts(''));
	}

	public function testASearchThatMatchesNothingIsShownNoPostsFromAnEmptyResult()
	{
		$this->havePostIn(e_UC_PUBLIC);

		$this->assertNoPostsFromAnEmptyResult($this->renderForumPosts('e107help words in no post'));
	}

	public function testACurlyBracketInTheAddressCannotEndTheForumListsPager()
	{
		$this->havePostIn(e_UC_PUBLIC);

		$this->assertOnePage('e107help userposts probe post', $this->renderForumPosts('', 1, array('REQUEST_URI' => self::BRACKETED)));
	}

	public function testACurlyBracketInTheAddressCannotEndTheCommentListsPager()
	{
		$id = $this->haveMemberNamed('e107tests userposts commenter', 'e107tests_userposts_commenter');
		$this->haveACommentBy($id, 'e107help userposts probe comment');

		$this->assertOnePage('e107help userposts probe comment', $this->renderInBootedCli('userposts.php', '', '',
			array('e_QUERY' => '0.comments.'.$id), array('REQUEST_URI' => self::BRACKETED)));
	}

	/** The caption over a member's comments, their posts and a search of their posts. */
	public function testTheCaptionPrintsAStoredNameAsText()
	{
		$id = $this->haveMemberNamed(self::storedName(), 'e107tests_userposts_name');

		$pages = array(
			'comments' => $this->renderInBootedCli('userposts.php', '', '', array('e_QUERY' => '0.comments.'.$id)),
			'forums'   => $this->renderForumPosts('', $id),
			'search'   => $this->renderForumPosts('e107help', $id),
		);

		foreach($pages as $kind => $page)
		{
			self::assertStringNotContainsString('<name-x', $page, $kind);
			self::assertStringContainsString(self::storedNameAsText(), $page, $kind);
		}
	}

	/**
	 * @param int $class the user class that may read the forum the post is in
	 * @return void
	 */
	private function havePostIn($class)
	{
		$category = $this->haveForum('e107help userposts probe category', 0, $class);
		$forumId = $this->haveForum('e107help userposts probe forum', $category, $class);
		$threadId = $this->haveForumThread('e107help userposts probe thread', $forumId);
		$this->haveForumPost('e107help userposts probe post', $threadId, $forumId);
	}

	/**
	 * @param int $memberId
	 * @param string $text
	 * @return void
	 */
	private function haveACommentBy($memberId, $text)
	{
		$db = e107::getDb();
		$id = $db->insert('comments', \Test\Rows::comment(array(
			'comment_item_id'     => $this->haveNewsItem('e107help userposts probe news'),
			'comment_author_id'   => (int) $memberId,
			'comment_author_name' => 'e107tests userposts commenter',
			'comment_datestamp'   => time(),
			'comment_comment'     => $text,
		)));

		$this->assertNotEmpty($id, 'could not plant the comment this test needs');
		$this->comments[] = (int) $id;
		$db->update('user', 'user_comments = 1 WHERE user_id = '.(int) $memberId);
	}

	/**
	 * @param string $search what the visitor searched their posts for, '' for no search
	 * @param int $memberId whose posts
	 * @param array $env name => value, added to the environment the child inherits, e.g. REQUEST_URI
	 * @return string the page, then the error the posts query left behind, as {@see \Test\BootedCli::queryErrorProbe()} prints it
	 */
	private function renderForumPosts($search, $memberId = 1, array $env = array())
	{
		$seed = "error_reporting(E_ALL); ";
		$seed .= self::queryErrorProbe('posts');

		if($search !== '')
		{
			$seed .= "\$_POST['f_query'] = ".var_export($search, true)."; \$_POST['fsearch'] = 1; ";
		}

		return $this->renderInBootedCli('userposts.php', $seed, '', array('e_QUERY' => '0.forums.'.(int) $memberId), $env);
	}

	/**
	 * @param string $item the list's one item
	 * @param string $page
	 * @return void
	 */
	private function assertOnePage($item, $page)
	{
		self::assertStringContainsString($item, $page, "precondition: the list has to render its one item:\n".$page);
		self::assertStringNotContainsString("class='nextprev'", $page, "a list of one item has one page, and nothing in the address is the pager's:\n".$page);
	}

	/**
	 * @param string $page
	 * @return void
	 */
	private function assertNoPostsFromAnEmptyResult($page)
	{
		self::assertStringContainsString("<span class='mediumtext'>".UP_LAN_8.'</span>', $page,
			"the page never reached the branch for an empty result, so nothing was measured:\n".$page);

		self::assertLeftNoQueryError($page, "the posts query failed rather than found nothing:\n".$page);

		self::assertReadNoUndefinedVariable('ftext', $page,
			"the empty result is appended to a variable nothing set:\n".$page);
	}
}
