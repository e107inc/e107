<?php

/**
 * The page links of a member's lists on userposts.php are built from the address the visitor asked for, and that address supplies none of the paginator's parameters.
 */
class UserpostsRequestSelfCest
{
	const MEMBER = 'pagermember';

	const SCRIPT = '/userposts.php';

	const COMMENTS = 'comments';

	const FORUMS = 'forums';

	/** How many items either list shows to a page. */
	const PAGE_SIZE = 10;

	/** The address the visitor asked for, as a rewrite would report it. */
	const REWRITTEN = '/members/pagermember/posts';

	/** The wrapper userposts.php puts round its page links. */
	const PAGINATOR = "class='nextprev'";

	const COMMENT = 'The member\'s only comment';

	const POST = 'The member\'s only forum post';

	/** @var int */
	private $member;

	/** @var int */
	private $news;

	/** @var int */
	private $thread;

	/** @var int */
	private $forum;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$ids = $I->haveForumStructure();
		$this->forum = $ids['forumA'];

		$this->member = $I->haveForumMember(self::MEMBER);

		$this->thread = $I->haveForumThread('The member\'s thread', $this->forum, $this->member);
		$I->haveForumPost(self::POST, $this->thread, $this->forum, $this->member);

		$this->news = $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title'     => 'News the member commented on',
			'news_sef'       => 'news-the-member-commented-on',
			'news_body'      => 'Body',
			'news_datestamp' => time() - 3600,
			'news_author'    => 1,
			'news_category'  => 1,
		)));
		$this->haveComment($I, self::COMMENT, time() - 60);

		$I->purgeForumPermCache();
		$I->loginToForum(self::MEMBER);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->logoutFromForum();
		$I->dropForumProbe();
	}

	public function aPathAfterTheScriptCannotKeyTheCommentListsPaginator(AcceptanceTester $I)
	{
		$this->seeOnePage($I, '/' . \Test\PagerAddress::KEYED_PARAMETERS, self::COMMENTS, self::COMMENT);
	}

	public function aRewrittenAddressCannotKeyTheCommentListsPaginator(AcceptanceTester $I)
	{
		$this->seeOnePageBehindARewrite($I, self::REWRITTEN . \Test\PagerAddress::KEYED_PARAMETERS, self::COMMENTS, self::COMMENT);
	}

	public function aPathAfterTheScriptCannotKeyTheForumListsPaginator(AcceptanceTester $I)
	{
		$this->seeOnePage($I, '/' . \Test\PagerAddress::KEYED_PARAMETERS, self::FORUMS, self::POST);
	}

	public function aRewrittenAddressCannotKeyTheForumListsPaginator(AcceptanceTester $I)
	{
		$this->seeOnePageBehindARewrite($I, self::REWRITTEN . \Test\PagerAddress::KEYED_PARAMETERS, self::FORUMS, self::POST);
	}

	public function aCurlyBracketInARewrittenAddressCannotEndTheCommentListsPaginator(AcceptanceTester $I)
	{
		$this->seeOnePageBehindARewrite($I, self::REWRITTEN . '}', self::COMMENTS, self::COMMENT);
	}

	public function aCurlyBracketInARewrittenAddressCannotEndTheForumListsPaginator(AcceptanceTester $I)
	{
		$this->seeOnePageBehindARewrite($I, self::REWRITTEN . '}', self::FORUMS, self::POST);
	}

	public function theCommentListLinksItsSecondPageAsBefore(AcceptanceTester $I)
	{
		$this->seeTheSecondPageLinked($I, '', self::COMMENTS, self::SCRIPT);
	}

	public function aCommaInTheAddressCannotRelabelTheCommentListsPages(AcceptanceTester $I)
	{
		$this->seeTheSecondPageLinked($I, \Test\PagerAddress::COMMA_PATH, self::COMMENTS, '/');
	}

	public function theForumListLinksItsSecondPageAsBefore(AcceptanceTester $I)
	{
		$this->seeTheSecondPageLinked($I, '', self::FORUMS, self::SCRIPT);
	}

	public function aCommaInTheAddressCannotRelabelTheForumListsPages(AcceptanceTester $I)
	{
		$this->seeTheSecondPageLinked($I, \Test\PagerAddress::COMMA_PATH, self::FORUMS, '/');
	}

	/**
	 * @param string $list {@see UserpostsRequestSelfCest::COMMENTS} or {@see UserpostsRequestSelfCest::FORUMS}
	 * @param int $from
	 * @return string
	 */
	private function listQuery($list, $from = 0)
	{
		return '?' . $from . '.' . $list . '.' . $this->member;
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $text
	 * @param int $datestamp
	 * @return void
	 */
	private function haveComment(AcceptanceTester $I, $text, $datestamp)
	{
		$I->haveInDatabase('e107_comments', \Test\Rows::comment(array(
			'comment_item_id'     => $this->news,
			'comment_subject'     => 'Re: News the member commented on',
			'comment_author_id'   => $this->member,
			'comment_author_name' => self::MEMBER,
			'comment_datestamp'   => $datestamp,
			'comment_comment'     => $text,
			'comment_ip'          => '127.0.0.1',
		)));

		$I->updateInDatabase('e107_user',
			array('user_comments' => $I->grabNumRecords('e107_comments', array('comment_author_id' => $this->member))),
			array('user_id' => $this->member));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function haveASecondPageOfEachList(AcceptanceTester $I)
	{
		for ($i = 1; $i <= self::PAGE_SIZE; $i++)
		{
			$this->haveComment($I, 'An older comment, ' . $i, time() - 3600 - $i);
			$I->haveForumPost('Another forum post, ' . $i, $this->thread, $this->forum, $this->member);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $path what follows the script's name
	 * @param string $list
	 * @param string $item the list's one item
	 * @return void
	 */
	private function seeOnePage(AcceptanceTester $I, $path, $list, $item)
	{
		$I->amOnPage(self::SCRIPT . $path . $this->listQuery($list));

		$source = $I->grabPageSource();

		$I->assertStringContainsString($item, $source,
			'precondition: the list has to render its one item');
		$I->assertStringNotContainsString(self::PAGINATOR, $source,
			'a one-item list has one page, and the requested address is not the paginator\'s parameters');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $rewritten the address a rewrite reports
	 * @param string $list
	 * @param string $item the list's one item
	 * @return void
	 */
	private function seeOnePageBehindARewrite(AcceptanceTester $I, $rewritten, $list, $item)
	{
		$I->haveHttpHeader('X-Rewrite-Url', $rewritten);

		$this->seeOnePage($I, '', $list, $item);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $path what follows the script's name
	 * @param string $list
	 * @param string $linkPath how the link's path ends, before the list's query
	 * @return void
	 */
	private function seeTheSecondPageLinked(AcceptanceTester $I, $path, $list, $linkPath)
	{
		$this->haveASecondPageOfEachList($I);

		$I->amOnPage(self::SCRIPT . $path . $this->listQuery($list));

		$source = $I->grabPageSource();

		$I->assertStringContainsString($linkPath . $this->listQuery($list, self::PAGE_SIZE) . "'", $source,
			'the list has a second page, and its link has to keep the list\'s own query');
		\Test\PagerAddress::seePagesLabelledByNumber($I, $source);
	}
}
