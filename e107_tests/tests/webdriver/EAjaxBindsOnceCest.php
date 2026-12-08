<?php

/**
 * An .e-ajax element sends at most one request per event however often an AJAX response attaches the behaviours again (#6944).
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class EAjaxBindsOnceCest
{
	use \Test\MarkupPages;

	const CREATE_PAGE = '/e107_admin/cpage.php?mode=page&action=create';
	const CHAPTER = 'select#page-chapter';
	const ANSWER = 'eaonce-answer.json';
	const TIMEOUT = 10;

	public function eachChapterChangeOnCreatePageSendsOneRequest(\WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->amOnPage(self::CREATE_PAGE);
		$I->seeElement(self::CHAPTER.'.e-ajax');
		$I->startRecordingRequests();

		$opened = 0;

		foreach(array('3', '2', '3') as $chapter)
		{
			$I->selectOption(self::CHAPTER, $chapter);
			$opened = $this->waitForTheAnswers($I, $opened);
		}

		$I->assertSame(3, substr_count($I->grabRequestsOpened(), 'action=chapter-change'), 'three chapter changes sent another number of requests');
	}

	public function aSecondClickWhileTheRequestIsOutSendsNothingAndTheNextClickSendsAgain(\WebDriverTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, $this->eAjaxLinkThatAnswers($I, 'eaonce', self::ANSWER)));
		$I->startRecordingRequests();

		$I->executeJS("jQuery('#eaonce').trigger('click').trigger('click');");
		$this->waitForTheAnswer($I, 'eaonce');
		$I->click('#eaonce');
		$I->waitForRequestsEnded(2);

		$I->assertSame(2, substr_count($I->grabRequestsOpened(), self::ANSWER), 'a double click and a later click sent another number of requests');
	}

	public function aClickAfterAnAnswerWhoseHandlingThrewSendsAgain(\WebDriverTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, $this->eAjaxLinkThatAnswers($I, 'eaonce', self::ANSWER)));
		$I->executeJS("e107.behaviors.eaonceThrows = {attach: function () { throw new Error('eaonce'); }};");
		$I->startRecordingRequests();

		$I->click('#eaonce');
		$this->waitForTheAnswer($I, 'eaonce');
		$I->waitForRequestsEnded(1);
		$I->click('#eaonce');
		$this->waitForTheAnswers($I, 1);

		$I->assertSame(2, substr_count($I->grabRequestsOpened(), self::ANSWER), 'two clicks either side of an answer whose handling threw sent another number of requests');
	}

	/**
	 * Waits until the window has opened more requests than $before and every one of them has ended.
	 *
	 * @return int how many requests the window has opened
	 */
	private function waitForTheAnswers(\WebDriverTester $I, $before)
	{
		$I->waitForJS('return window.__opened.length > '.(int) $before.' && window.__done === window.__opened.length;', self::TIMEOUT);

		return (int) $I->executeJS('return window.__opened.length;');
	}
}
