<?php

/**
 * What e107.behaviors.buttonSubmit in e107_web/js/core/all.jquery.js does with a press of a submit button (#5319).
 *
 * Every submission is counted and kept from leaving the page. Master only: release/v2.3.x has no webdriver suite.
 */
class ButtonSubmitCest
{
	const COUNT_SUBMITS = <<<'JS'
window.__submits = 0;
document.addEventListener('submit', function (e) { if (!e.defaultPrevented) { window.__submits++; } e.preventDefault(); });
JS;

	const SHOW_THE_PAGE_AGAIN = "window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true}));";

	const POST = "input[name='reply']";
	const PREVIEW = "input[name='fpreview']";
	const CANCEL = '#etrigger-cancel';
	const SPINNING = \Helper\NewsForm::SAVE.' .fa-spin, '.self::CANCEL.' .fa-spin';

	public function _after(WebDriverTester $I)
	{
		$I->dropForumProbe();
	}

	public function aDoubleClickOnThePostButtonSendsTheFormOnce(WebDriverTester $I)
	{
		$this->openReplyForm($I);

		$I->doubleClick(self::POST);

		$I->assertEquals(1, $this->submits($I), 'a double click on Post Reply should send the form once');
	}

	/**
	 * Back shows the sent page again from the browser's cache, where the press had already happened.
	 */
	public function theFormCanBeSentAgainOnceThePageIsShownAgain(WebDriverTester $I)
	{
		$this->openReplyForm($I);

		$I->click(self::POST);
		$I->executeJS(self::SHOW_THE_PAGE_AGAIN);
		$I->dontSeeElement(self::POST.'.disabled');
		$I->click(self::POST);

		$I->assertEquals(2, $this->submits($I), 'the form should go again once the browser shows its page again');
	}

	public function aSubmissionSomethingElseStoppedIsNotCountedAsSent(WebDriverTester $I)
	{
		$this->openReplyForm($I);
		$this->stopTheNextSubmitOf($I, self::POST);

		$I->click(self::POST);
		$I->click(self::POST);

		$I->assertEquals(1, $this->submits($I), 'a submission another handler stopped should leave the form free to be sent');
	}

	/**
	 * Preview is a button of the same form that does not opt in.
	 */
	public function anotherButtonOfTheFormDoesNotUseUpThePostButtonsPress(WebDriverTester $I)
	{
		$this->openReplyForm($I);
		$this->stopTheNextSubmitOf($I, self::POST);

		$I->click(self::POST);
		$I->click(self::PREVIEW);
		$I->dontSeeElement(self::POST.'.disabled');
		$I->click(self::POST);

		$I->assertEquals(2, $this->submits($I), 'Preview should neither lock the form nor be refused');
	}

	/**
	 * The way out after Stop, which leaves Post locked: Preview sends the text and comes back with it.
	 */
	public function previewStillGoesOnceThePostButtonHasSentTheForm(WebDriverTester $I)
	{
		$this->openReplyForm($I);

		$I->click(self::POST);
		$I->click(self::PREVIEW);
		$I->click(self::POST);

		$I->assertEquals(2, $this->submits($I), 'Preview should go, and Post should not go a second time');
	}

	/**
	 * Preview is made to opt in as well, so the form has two buttons that each send it once.
	 */
	public function eachButtonThatOptsInSendsTheFormOnce(WebDriverTester $I)
	{
		$this->openReplyForm($I);
		$I->executeJS('document.querySelector("'.self::PREVIEW.'").setAttribute("data-disable", "true"); e107.attachBehaviors(document);');

		$I->click(self::POST);
		$I->click(self::PREVIEW);
		$I->click(self::POST);
		$I->click(self::PREVIEW);
		$I->executeJS(self::SHOW_THE_PAGE_AGAIN);

		$I->assertEquals(2, $this->submits($I), 'Post and Preview should each send the form once');
		$I->dontSeeElementInDOM(self::POST.'.disabled, '.self::PREVIEW.'.disabled');
	}

	public function everyButtonPressedGetsItsCaptionBackWhenThePageIsShownAgain(WebDriverTester $I)
	{
		$this->openNewsForm($I);
		$captions = $this->captions($I);
		$I->executeJS(self::COUNT_SUBMITS);

		$I->click(\Helper\NewsForm::SAVE);
		$I->click(self::CANCEL);
		$I->assertEquals(2, $I->executeJS('return document.querySelectorAll("'.self::SPINNING.'").length;'), 'Save and Cancel should both spin once pressed');
		$I->executeJS(self::SHOW_THE_PAGE_AGAIN);

		$I->dontSeeElementInDOM(self::SPINNING);
		$I->assertSame($captions, $this->captions($I), 'Save and Cancel should read as they did before they were pressed');
	}

	public function aButtonWhoseSubmissionSomethingElseStoppedDoesNotSpin(WebDriverTester $I)
	{
		$this->openNewsForm($I);
		$captions = $this->captions($I);
		$this->stopTheNextSubmitOf($I, \Helper\NewsForm::SAVE);

		$I->click(\Helper\NewsForm::SAVE);

		$I->assertTrue($I->executeJS('return window.__stopped === true;'), 'the press should have reached the handler that stops it');
		$I->dontSeeElementInDOM(self::SPINNING);
		$I->assertSame($captions, $this->captions($I), 'Save should read as it did before a submission that never went out');
	}

	/**
	 * Bound before buttonSubmit binds its own handler on the first press, so it runs first.
	 *
	 * @param WebDriverTester $I
	 * @param string $button
	 */
	private function stopTheNextSubmitOf(WebDriverTester $I, $button)
	{
		$I->executeJS('jQuery(document.querySelector(arguments[0]).form).one("submit", function (e) { e.preventDefault(); window.__stopped = true; });', array($button));
	}

	/**
	 * @param WebDriverTester $I
	 */
	private function openNewsForm(WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->amEditingNewsItem($I->haveEditableNewsItem());
	}

	/**
	 * @param WebDriverTester $I
	 * @return string[]
	 */
	private function captions(WebDriverTester $I)
	{
		return array($I->grabTextFrom(\Helper\NewsForm::SAVE), $I->grabTextFrom(self::CANCEL));
	}

	/**
	 * @param WebDriverTester $I
	 */
	private function openReplyForm(WebDriverTester $I)
	{
		$I->haveForumPluginInstalled();
		$ids = $I->haveForumStructure();
		$I->haveForumMember('wdalice');
		$I->purgeForumPermCache();

		$I->amSignedInAs('wdalice');
		$I->amOnPage('/e107_plugins/forum/forum_post.php?f=rp&id='.$ids['threadA']);
		$I->fillField("textarea[name='post']", 'sent once');
		$I->executeJS(self::COUNT_SUBMITS);
	}

	/**
	 * @param WebDriverTester $I
	 * @return int
	 */
	private function submits(WebDriverTester $I)
	{
		return $I->executeJS('return window.__submits;');
	}
}
