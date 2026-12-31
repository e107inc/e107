<?php

use Test\Poll;

/**
 * The Menu Manager's Visibility window, in a browser: whose form it holds, and what is stored for the pages typed into it.
 */
class MenuManagerVisibilityCest
{
	const LOGIN = 1;
	const MONTHS = 14;
	const MOVED = 9014;
	const FORM = '#uiModal .modal-body #e-save-form';
	const PAGES = '#uiModal textarea[name=pagelist]';
	const ADMIN = 'window';
	const FRAME = 'document.getElementById("menu_iframe").contentWindow';

	public function _before(\WebDriverTester $I)
	{
		$I->haveSiteTheme('bootstrap3');
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/menus.php');
		$I->waitForJS('var page = '.self::FRAME.'.document; return page.readyState === "complete" && page.querySelector(".e-menumanager-option") !== null;', 20);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->updateInDatabase('e107_menus', array('menu_pages' => ''), array('menu_id' => self::LOGIN));
		$I->updateInDatabase('e107_menus', array('menu_id' => self::MONTHS), array('menu_id' => self::MOVED));
	}

	public function aMenusFormIsGoneBeforeTheNextOnesArrives(\WebDriverTester $I)
	{
		$this->open($I, self::LOGIN);
		$this->waitForFormOf($I, self::LOGIN);
		$this->close($I);

		$this->holdRequests($I, self::ADMIN, 1);
		$this->open($I, self::MONTHS);
		$I->waitForElementVisible('#uiModal', 10);
		$I->dontSeeElementInDOM(self::FORM);

		$this->answerHeldRequest($I, 0);
		$this->waitForFormOf($I, self::MONTHS);
	}

	public function aLateAnswerDoesNotReplaceTheFormOpenedSince(\WebDriverTester $I)
	{
		$this->holdRequests($I, self::ADMIN, 2);
		$this->open($I, self::LOGIN);
		$this->open($I, self::MONTHS);

		$this->answerHeldRequest($I, 1);
		$this->waitForFormOf($I, self::MONTHS);
		$this->answerHeldRequest($I, 0);

		$I->assertSame((string) self::MONTHS, $I->grabAttributeFrom(self::FORM.' [name=menu_id]', 'value'), 'the late answer replaced the form');
	}

	public function pagesTypedWithNothingTickedAreTheOnesItIsShownOn(\WebDriverTester $I)
	{
		$this->open($I, self::LOGIN);
		$this->waitForFormOf($I, self::LOGIN);
		$I->dontSeeElementInDOM('#uiModal [name=listtype]:checked');

		$I->fillField(self::PAGES, 'contact.php');
		$this->close($I);
		$this->seeStoredPages($I, '1-contact.php');

		$this->open($I, self::LOGIN);
		$this->waitForFormOf($I, self::LOGIN);
		$I->seeInField(self::PAGES, 'contact.php');
		$I->seeElementInDOM('#uiModal [name=listtype][value="1"]:checked');
	}

	public function aWindowReopenedDuringASaveWaitsForIt(\WebDriverTester $I)
	{
		$this->open($I, self::LOGIN);
		$this->waitForFormOf($I, self::LOGIN);
		$this->holdRequests($I, self::FRAME, 1);
		$I->fillField(self::PAGES, 'contact.php');
		$this->close($I);

		$I->startRecordingRequests();
		$this->open($I, self::LOGIN);
		$I->assertSame('', $I->grabRequestsOpened(), 'the form was asked for before the save was answered');

		$this->answerHeldRequest($I, 0);
		$this->waitForFormOf($I, self::LOGIN);
		$I->seeInField(self::PAGES, 'contact.php');
	}

	public function onlyTheNewestOfOverlappingSavesIsSentAgain(\WebDriverTester $I)
	{
		$this->open($I, self::LOGIN);
		$this->waitForFormOf($I, self::LOGIN);
		$this->holdRequests($I, self::FRAME, 4);
		$I->fillField(self::PAGES, 'contact.php');
		$I->click('#uiModal [name=listtype][value="2"]');
		$I->click('#uiModal [name=listtype][value="1"]');

		foreach(array(2, 0, 1) as $index)
		{
			$this->answerHeldRequest($I, $index);
		}

		$this->seeStoredPages($I, '2-contact.php');
		$I->assertSame(array('2', '1', '1'), $I->executeJS('return [1, 2, 3].map(function (index) { var held = window.__held[index]; return held ? /&listtype=(.)/.exec(held.body)[1] : "none"; });'), 'the options the saves carry');
		$this->answerHeldRequest($I, 3);
		$this->seeStoredPages($I, '1-contact.php');
	}

	public function aSaveAnsweredWithStrayOutputHoldsUpNoLaterForm(\WebDriverTester $I)
	{
		$this->open($I, self::LOGIN);
		$this->waitForFormOf($I, self::LOGIN);
		$I->executeJS(self::FRAME.'.jQuery.ajaxSetup({dataFilter: function () { return "\n"; }});');
		$I->fillField(self::PAGES, 'contact.php');
		$this->close($I);

		$this->open($I, self::MONTHS);
		$this->waitForFormOf($I, self::MONTHS);
	}

	public function aFormThatDoesNotArriveSaysSo(\WebDriverTester $I)
	{
		$this->holdRequests($I, self::ADMIN, 1);
		$this->open($I, self::LOGIN);
		$I->executeJS('window.__held[0].send(); window.__held[0].request.abort();');

		$I->waitForElementVisible('#uiModal .modal-body .alert-danger', 10);
		$I->dontSeeElementInDOM('#uiModal .fa-spinner');
	}

	public function theFormOfAMenuRemovedMeanwhileSaysSo(\WebDriverTester $I)
	{
		$I->updateInDatabase('e107_menus', array('menu_id' => self::MOVED), array('menu_id' => self::MONTHS));
		$this->open($I, self::MONTHS);

		$I->waitForElementVisible('#uiModal .modal-body .alert-danger', 10);
	}

	public function aLateAnswerDoesNotReplaceTheOptionsOpenedSince(\WebDriverTester $I)
	{
		$this->holdRequests($I, self::ADMIN, 1);
		$this->open($I, self::LOGIN);
		$I->executeJS(self::FRAME.'.document.querySelector(".e-modal-menumanager").click();');
		$this->answerHeldRequest($I, 0);

		$I->seeElementInDOM('#uiModal #e-modal-iframe');
		$I->dontSeeElementInDOM(self::FORM);
	}

	/**
	 * Clicks a menu's Visibility link inside the frame.
	 *
	 * @param \WebDriverTester $I
	 * @param int $menu menu_id
	 * @return void
	 */
	private function open(\WebDriverTester $I, $menu)
	{
		$I->executeJS(self::FRAME.'.document.querySelector(\'.e-menumanager-option[href*="&vis='.$menu.'&"]\').click();');
	}

	/**
	 * Closes the window as an administrator does, which is what tells the page box it was changed, and waits until the frame can be clicked again.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function close(\WebDriverTester $I)
	{
		$I->click('#uiModal .modal-footer [data-dismiss=modal]');
		$I->waitForJS('return document.querySelector(".modal-backdrop") === null;', 10);
	}

	/**
	 * Waits for a menu's form to be in the window, and the window at rest.
	 *
	 * @param \WebDriverTester $I
	 * @param int $menu menu_id
	 * @return void
	 */
	private function waitForFormOf(\WebDriverTester $I, $menu)
	{
		$I->waitForElement(self::FORM.' [name=menu_id][value="'.$menu.'"]', 10);
		$I->waitForElementVisible(self::FORM, 10);
		$I->waitForJS('return document.querySelector("#uiModal .modal-dialog").getAnimations().length === 0;', 10);
	}

	/**
	 * Keeps the next requests a window makes from being sent until {@see MenuManagerVisibilityCest::answerHeldRequest()}.
	 *
	 * @param \WebDriverTester $I
	 * @param string $window the window that makes them, as a JavaScript expression
	 * @param int $count how many; later ones are sent as usual
	 * @return void
	 */
	private function holdRequests(\WebDriverTester $I, $window, $count)
	{
		$I->executeJS('var requests = '.$window.'.XMLHttpRequest.prototype, send = requests.send, held = window.__held = []; requests.send = function (body) { if (held.length < '.$count.') { held.push({request: this, body: body, send: send.bind(this, body)}); } else { send.call(this, body); } };');
	}

	/**
	 * Sends a held request and waits for its answer.
	 *
	 * @param \WebDriverTester $I
	 * @param int $index 0 for the first one held
	 * @return void
	 */
	private function answerHeldRequest(\WebDriverTester $I, $index)
	{
		$I->executeJS('window.__held['.$index.'].send();');
		$I->waitForJS('return window.__held['.$index.'].request.readyState === 4;', 10);
	}

	/**
	 * Asserts which pages the login menu's row comes to hold.
	 *
	 * @param \WebDriverTester $I
	 * @param string $pages menu_pages
	 * @return void
	 */
	private function seeStoredPages(\WebDriverTester $I, $pages)
	{
		$stored = null;

		Poll::until(function () use ($I, $pages, &$stored)
		{
			$stored = $I->grabFromDatabase('e107_menus', 'menu_pages', array('menu_id' => self::LOGIN));

			return $stored === $pages;
		}, 10);

		$I->assertSame($pages, $stored);
	}
}
