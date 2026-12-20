<?php

/**
 * Which `has-error` marks reach the Save guard in e107_web/js/core/all.jquery.js, and whether a Save it holds back shows the field holding it (#6557).
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class AdminSaveHasErrorGuardCest
{
	const ADVANCED_TAB = "a[href='#tab-2']";
	const TITLE = 'input#news-title';
	const META_TITLE = 'input#news-meta-title';
	const META_DESCRIPTION = 'textarea#news-meta-description';

	const PREFS = '/e107_admin/prefs.php';
	const SITE_URL = 'input#siteurl';
	const EMAIL_LINK = "a.e-nav-pane[href='#core-prefs-email']";
	const EMAIL_PANEL = '#core-prefs-email';
	const EMAIL_SAVE = '#updateprefs-email';
	const FAILED_LOGIN_LIMIT = "input[name='failed_login_limit']";

	const CATEGORY_LIST = '/e107_admin/newspost.php?mode=cat&action=list';
	const CATEGORY_NAME = "a.e-editable[data-name='category_name']";
	const INLINE_INPUT = '.editableform input';
	const INLINE_SUBMIT = '.editableform button[type=submit]';
	const INLINE_REFUSED = '.editableform .has-error';
	const BATCH_GO = "button[name='e__execute_batch']";

	/** With " | e107" added, past seo_title_limit's default of 100, so the meta title is marked on load. */
	const LONG_TITLE = 'A news title written long enough that the search engine title built from it runs past the counter';

	/** Past seo_description_limit's default of 180. */
	const LONG_DESCRIPTION = 'A meta description that has been written well past the length search engines show, so the counted box that holds it is drawn already marked by the form handler before the admin has typed a single character.';

	const TIMEOUT = 10;

	public function _before(\WebDriverTester $I)
	{
		$I->amSignedInAs();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function theMetaTitleCoreMarksOnTheHiddenSeoTabDoesNotHoldTheSaveBack(\WebDriverTester $I)
	{
		$I->wantTo('save a news item whose meta title core marked on a tab I never opened');
		$this->openNewsItem($I, $this->haveNewsItem($I, self::LONG_TITLE, ''));
		$I->dontSeeElement(self::META_TITLE);
		$this->recordWhatTheSubmitDoes($I);

		$I->click(\Helper\NewsForm::SAVE);

		$this->seeTheSaveSent($I);
	}

	public function aMetaDescriptionOverItsLimitHoldsTheSaveBackInFrontOfTheAdmin(\WebDriverTester $I)
	{
		$I->wantTo('see which field holds a news Save back when the server drew it marked on a hidden tab');
		$this->openNewsItem($I, $this->haveNewsItem($I, self::LONG_TITLE, self::LONG_DESCRIPTION));
		$I->seeElementInDOM(self::META_DESCRIPTION.'.has-error');
		$I->dontSeeElement(self::META_DESCRIPTION);
		$this->recordWhatTheSubmitDoes($I);

		$I->click(\Helper\NewsForm::SAVE);

		$I->assertSame('cancelled', $this->whatTheSubmitDid($I), 'a description over its limit was sent');
		$this->seeFocusOn($I, self::META_DESCRIPTION);
		$I->dontSeeElementInDOM(self::META_TITLE.'.has-error');
	}

	public function marksOnTwoHiddenTabsAreShownOneSaveAtATime(\WebDriverTester $I)
	{
		$I->wantTo('clear the title, move to Advanced, and save with the title and the meta title both marked out of sight');
		$this->openNewsItem($I, $this->haveNewsItem($I, self::LONG_TITLE, ''));
		$I->fillField(self::TITLE, '');
		$I->click(self::ADVANCED_TAB);
		$I->waitForElementNotVisible(self::TITLE, self::TIMEOUT);
		$I->seeElementInDOM(self::TITLE.'.has-error');
		$I->dontSeeElement(self::META_TITLE);
		$this->recordWhatTheSubmitDoes($I);

		$I->click(\Helper\NewsForm::SAVE);

		$I->assertSame('cancelled', $this->whatTheSubmitDid($I), 'a news item with no title was sent');
		$this->seeFocusOn($I, self::TITLE);

		$I->fillField(self::TITLE, self::LONG_TITLE);
		$this->recordWhatTheSubmitDoes($I);

		$I->click(\Helper\NewsForm::SAVE);

		$this->seeTheSaveSent($I);
	}

	public function anInvalidSiteUrlLeftInAHiddenPreferencesPanelIsShownAndNotSaved(\WebDriverTester $I)
	{
		$I->wantTo('type a bad Site URL, move to the Email panel and press its Save');
		$I->amOnPage(self::PREFS);
		$I->waitForElementVisible(self::SITE_URL, self::TIMEOUT);

		$I->fillField(self::SITE_URL, 'foo');
		$this->openTheEmailPanel($I);
		$I->waitForElementNotVisible(self::SITE_URL, self::TIMEOUT);
		$I->seeElementInDOM(self::SITE_URL.'.has-error');
		$this->recordWhatTheSubmitDoes($I);

		$I->click(self::EMAIL_SAVE);

		$I->assertSame('cancelled', $this->whatTheSubmitDid($I), 'a Site URL that fails its pattern was sent');
		$this->seeFocusOn($I, self::SITE_URL);
	}

	/**
	 * The validator checks no range, so a stored number past its maximum is sent as it is; Save must not open its panel on the way, and goes to the front page so the suite's preferences stay as they were.
	 */
	public function aStoredNumberPastItsMaximumDoesNotPullTheSaveToItsPanel(\WebDriverTester $I)
	{
		$I->wantTo('save the Email panel while a number stored in another panel is past its maximum');
		$I->haveSitePrefUntilAfter('failed_login_limit', 20);
		$I->amOnPage(self::PREFS);
		$this->openTheEmailPanel($I);
		$I->seeElementInDOM(self::FAILED_LOGIN_LIMIT.':invalid');
		$I->executeJS('document.querySelector("'.self::EMAIL_SAVE.'").form.action = "/index.php";');
		$this->recordWhatTheSubmitDoes($I);

		$I->click(self::EMAIL_SAVE);

		$this->seeTheSaveSent($I);
		$I->assertSame('#nav-core-prefs-email', $this->whereTheSubmitWas($I), 'the Save opened another panel on its way out');
	}

	/**
	 * A pin, not a regression test: a mark on a form field the validator cannot see is what the guard was kept for.
	 */
	public function aMarkedFieldTheValidatorCannotSeeStillHoldsTheSaveBack(\WebDriverTester $I)
	{
		$I->wantTo('press Save while a hidden field of the form carries has-error');
		$this->openNewsItem($I, $this->haveNewsItem($I, 'A title short enough to leave the meta title unmarked', ''), \Helper\NewsForm::SAVE);
		$I->executeJS('document.querySelector("'.\Helper\NewsForm::SAVE.'").form.querySelector("input[type=hidden]").classList.add("has-error");');
		$this->recordWhatTheSubmitDoes($I);

		$I->click(\Helper\NewsForm::SAVE);

		$I->assertSame('cancelled', $this->whatTheSubmitDid($I), 'a form holding a marked field was sent');
	}

	public function aRefusedInlineEditDoesNotHoldBackTheNextGo(\WebDriverTester $I)
	{
		$I->wantTo('have an inline edit of a category name refused, then press Go on the list');
		$I->amOnPage(self::CATEGORY_LIST);
		$I->click(self::CATEGORY_NAME);
		$I->waitForElementVisible(self::INLINE_INPUT, self::TIMEOUT);

		$I->fillField(self::INLINE_INPUT, '');
		$I->click(self::INLINE_SUBMIT);
		$I->waitForElement(self::INLINE_REFUSED, self::TIMEOUT);
		$this->recordWhatTheSubmitDoes($I);

		$I->click(self::BATCH_GO);

		$this->seeTheSaveSent($I);
	}

	/**
	 * @return int the news_id of an item the admin can edit, with an empty meta title
	 */
	private function haveNewsItem(\WebDriverTester $I, $title, $metaDescription)
	{
		return $I->haveNewsItem(array(
			'news_title'            => $title,
			'news_body'             => 'fixture',
			'news_meta_description' => $metaDescription,
			'news_datestamp'        => time() - 3600,
			'news_author'           => 1,
		));
	}

	/**
	 * Returns once $readyWhen is in the page; by default that is the meta title as {@see eHelper::syncSEOTitle()} marks it on the window's load event.
	 */
	private function openNewsItem(\WebDriverTester $I, $id, $readyWhen = self::META_TITLE.'.has-error')
	{
		$I->amEditingNewsItem($id);
		$I->waitForElement($readyWhen, self::TIMEOUT);
	}

	/**
	 * Returns once the Email panel has finished sliding in.
	 */
	private function openTheEmailPanel(\WebDriverTester $I)
	{
		$I->click(self::EMAIL_LINK);
		$I->waitForElementVisible(self::EMAIL_SAVE, self::TIMEOUT);
		$I->waitForEffectsEnded(self::EMAIL_PANEL, self::TIMEOUT);
	}

	/**
	 * Keeps the outcome in sessionStorage, which outlives a sent form's navigation.
	 */
	private function recordWhatTheSubmitDoes(\WebDriverTester $I)
	{
		$I->executeJS('
			sessionStorage.removeItem("e107SubmitOutcome");
			sessionStorage.removeItem("e107SubmitHash");

			if(!window.e107SubmitRecorder) {
				window.e107SubmitRecorder = true;
				window.addEventListener("submit", function (event) {
					sessionStorage.setItem("e107SubmitHash", window.location.hash);
					setTimeout(function () {
						sessionStorage.setItem("e107SubmitOutcome", event.defaultPrevented ? "cancelled" : "sent");
					}, 0);
				}, true);
			}
		');
	}

	/**
	 * @return string|false "cancelled", "sent", or false when no submit was seen
	 */
	private function whatTheSubmitDid(\WebDriverTester $I)
	{
		return \Test\Poll::until(function () use ($I)
		{
			try
			{
				return $I->executeJS('return sessionStorage.getItem("e107SubmitOutcome");');
			}
			catch(\Facebook\WebDriver\Exception\WebDriverException $e)
			{
				return false;
			}
		}, self::TIMEOUT);
	}

	/**
	 * @return string the address fragment when the submit began, which names the panel the Save left open
	 */
	private function whereTheSubmitWas(\WebDriverTester $I)
	{
		return (string) $I->executeJS('return sessionStorage.getItem("e107SubmitHash");');
	}

	private function seeTheSaveSent(\WebDriverTester $I)
	{
		$I->assertSame('sent', $this->whatTheSubmitDid($I), 'the Save was held back');
	}

	private function seeFocusOn(\WebDriverTester $I, $selector)
	{
		$I->seeElement($selector);
		$I->assertTrue((bool) $I->executeJS('return document.activeElement === document.querySelector("'.$selector.'");'),
			'the Save was held back without the field that held it being handed focus');
	}
}
