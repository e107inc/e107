<?php

/**
 * A site restricted to members sends a visitor who is not signed in to sign in, whether or not the request says it was made by script.
 */
class MembersOnlyAjaxRequestCest
{
	const TITLE = 'Fixture Members Only News';

	/** What jQuery, and every script of e107's own, sends with a background request. */
	const AJAX_HEADER = 'X-Requested-With';

	public function _before(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title'     => self::TITLE,
			'news_sef'       => 'fixture-members-only-news',
			'news_body'      => 'Body of '.self::TITLE,
			'news_datestamp' => time() - 3600,
			'news_author'    => 1,
			'news_category'  => 1,
		)));
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);
		$I->stopFollowingRedirects();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->deleteHeader(self::AJAX_HEADER);
		$I->startFollowingRedirects();
		$I->restoreSitePrefs();
	}

	public function aGuestsRequestMadeByScriptIsSentToSignIn(AcceptanceTester $I)
	{
		$this->askByScript($I, '/news.php');

		$this->seeSentToSignIn($I);
	}

	public function aGuestsRequestThatCallsItselfAjaxInItsQueryIsSentToSignIn(AcceptanceTester $I)
	{
		$I->amOnPage('/news.php?ajax_used=1');

		$this->seeSentToSignIn($I);
	}

	public function signingInAfterARequestMadeByScriptReturnsAGuestToThePageTheyOpened(AcceptanceTester $I)
	{
		$I->amOnPage('/page.php');
		$this->askByScript($I, '/search.php');

		$I->startFollowingRedirects();
		$I->loginToForum(\Helper\AdminLogin::ADMIN_USER, \Helper\AdminLogin::ADMIN_PASS);

		$I->seeCurrentSiteUrlEquals('/page.php');
	}

	public function aGuestsOrdinaryRequestIsSentToSignIn(AcceptanceTester $I)
	{
		$I->amOnPage('/news.php');

		$this->seeSentToSignIn($I);
	}

	public function theSignInPageStillAnswersAGuestsRequestMadeByScript(AcceptanceTester $I)
	{
		$this->askByScript($I, '/login.php');

		$I->seeResponseCodeIs(200);
	}

	public function aSignedInMembersRequestMadeByScriptIsStillAnswered(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->loginAsAdmin();
		$I->stopFollowingRedirects();

		$this->askByScript($I, '/news.php');

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::TITLE);
	}

	/**
	 * Takes the header off again once the page has answered, so the next request is an ordinary one.
	 *
	 * @param AcceptanceTester $I
	 * @param string $page
	 */
	private function askByScript(AcceptanceTester $I, $page)
	{
		$I->haveHttpHeader(self::AJAX_HEADER, 'XMLHttpRequest');
		$I->amOnPage($page);
		$I->deleteHeader(self::AJAX_HEADER);
	}

	private function seeSentToSignIn(AcceptanceTester $I)
	{
		$I->seeResponseCodeIs(302);
		$I->seeRedirectTo('login.php');
		$I->dontSeeInSource(self::TITLE);
	}
}
