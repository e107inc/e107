<?php

/**
 * A comment sent to comment.php, by the page's script or by its form: what is stored, and what the sender is answered with.
 */
class CommentSubmitCest
{
	const NAME = 'Gina Guest';

	/** @var int */
	private $news;

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('anon_post', 1);

		$this->news = $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title'          => 'Comment submit news',
			'news_sef'            => 'comment-submit-news',
			'news_body'           => 'fixture',
			'news_datestamp'      => time() - 3600,
			'news_author'         => 1,
			'news_allow_comments' => 0,
		)));

		$I->stopFollowingRedirects();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aGuestsScriptedCommentIsStoredUnderTheNameTheyGave(AcceptanceTester $I)
	{
		$this->postByScript($I, 'Scripted by a guest', self::NAME);

		$I->seeInDatabase('e107_comments', $this->onTheNews(array(
			'comment_comment'     => 'Scripted by a guest',
			'comment_author_id'   => 0,
			'comment_author_name' => self::NAME,
		)));
	}

	/**
	 * The comment the page's script appends is shown under the name it was stored with.
	 */
	public function aNamelessGuestsScriptedCommentIsShownAsAnonymous(AcceptanceTester $I)
	{
		$this->postByScript($I, 'Scripted without a name', '');

		$answer = json_decode($I->grabResponseBody(), true);
		$I->assertStringContainsString('Anonymous', $answer['html']);
		$I->seeInDatabase('e107_comments', $this->onTheNews(array(
			'comment_comment'     => 'Scripted without a name',
			'comment_author_name' => 'Anonymous',
		)));
	}

	/**
	 * The form shows the name the guest's earlier comment gave and lets them change it no more.
	 */
	public function aGuestsNextCommentByFormKeepsTheirName(AcceptanceTester $I)
	{
		$this->postByScript($I, 'First, by script', self::NAME);

		$I->amOnPage($this->formPage());
		$I->seeInField('author_name', self::NAME);

		$I->submitForm('#e-comment-form', array('comment' => 'Then by form'), 'commentsubmit');

		$I->seeInDatabase('e107_comments', $this->onTheNews(array(
			'comment_comment'     => 'Then by form',
			'comment_author_id'   => 0,
			'comment_author_name' => self::NAME,
		)));
		$I->seeElement('input[type=text][name=author_name][disabled]');
	}

	/**
	 * Only a name a comment was stored under is kept for the guest's next one.
	 */
	public function aGuestRefusedAMembersNameMayStillGiveAnother(AcceptanceTester $I)
	{
		$I->haveMember('csmember', 'Password1234', array('user_ip' => '203.0.113.9'));

		$this->postByScript($I, 'Under a member\'s name', 'csmember');
		$I->assertStringContainsString('that username is registered', $I->grabResponseBody());

		$I->amOnPage($this->formPage());
		$I->dontSeeElement('input[name=author_name][disabled]');

		$this->postByScript($I, 'Under a name of their own', self::NAME);
		$I->seeInDatabase('e107_comments', $this->onTheNews(array(
			'comment_comment'     => 'Under a name of their own',
			'comment_author_name' => self::NAME,
		)));
	}

	private function formPage()
	{
		return '/comment.php?comment.news.'.$this->news;
	}

	/**
	 * @param array $criteria
	 * @return array $criteria, narrowed to comments on this test's news item
	 */
	private function onTheNews(array $criteria)
	{
		return $criteria + array('comment_item_id' => $this->news, 'comment_type' => '0');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $text
	 * @param string $name what the guest typed in the name field
	 */
	private function postByScript(AcceptanceTester $I, $text, $name)
	{
		$I->sendCommentByScript(array(
			'comment'     => $text,
			'subject'     => 'Re: Comment submit news',
			'author_name' => $name,
			'table'       => 'news',
			'itemid'      => $this->news,
			'e-token'     => $I->grabForumToken($this->formPage()),
		));
	}
}
