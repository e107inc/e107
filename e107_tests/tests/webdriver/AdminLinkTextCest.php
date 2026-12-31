<?php

/**
 * What the admin area's own scripts make of the text of a link an author wrote, once somebody clicks it.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class AdminLinkTextCest
{
	use \Test\MarkupProbe;

	const TEXT = "<img src='x' onerror='window.__linkText=1'> Read more";
	const TIMEOUT = 10;

	public function aSpinnerLinkKeepsItsTextAsText(\WebDriverTester $I)
	{
		$this->clickLinkOf($I, 'e-spinner');

		$this->assertTextIsKeptBesideAnIcon($I);
	}

	public function aLayoutLinkKeepsItsTextAsText(\WebDriverTester $I)
	{
		$this->clickLinkOf($I, 'menuManagerSelect');

		$this->assertTextIsKeptBesideAnIcon($I);
	}

	public function aSubmitButtonKeepsItsLabelAsText(\WebDriverTester $I)
	{
		$this->openTheSubmission($I, 'none');
		$I->executeJS('document.addEventListener("submit", function (event) { event.preventDefault(); });'
			.' var form = jQuery("<form>").appendTo("body");'
			.' jQuery("<button type=\'submit\' data-loading-icon=\'fa-spinner\'>").attr("id", "link-text-button").text(arguments[0]).appendTo(form);'
			.' e107.attachBehaviors(form[0]);'
			.' document.getElementById("link-text-button").click();', array(self::TEXT));

		$this->assertTextIsKeptBesideAnIcon($I, '#link-text-button');
	}

	public function aPopUpsButtonKeepsItsLabelAsText(\WebDriverTester $I)
	{
		$this->openTheSubmission($I, 'none');
		$I->executeJS('jQuery("#e-modal-submit").text(arguments[0]); document.getElementById("e-modal-submit").click();', array(self::TEXT));

		$this->assertTextIsKeptBesideAnIcon($I, '#e-modal-submit');
	}

	/**
	 * Opens the preview of a news submission holding a link of $class whose text is markup, and clicks that link.
	 */
	private function clickLinkOf(\WebDriverTester $I, $class)
	{
		$this->openTheSubmission($I, $class);
		$I->click('#link-text');
	}

	private function openTheSubmission(\WebDriverTester $I, $class)
	{
		$id = $I->haveInDatabase('e107_submitnews', array(
			'submitnews_name'      => 'author',
			'submitnews_email'     => 'author@example.com',
			'submitnews_title'     => 'Holiday hours',
			'submitnews_category'  => 1,
			'submitnews_item'      => '<p><a id="link-text" class="'.$class.'" href="#more">'.htmlspecialchars(self::TEXT, ENT_QUOTES).'</a></p>',
			'submitnews_datestamp' => time(),
			'submitnews_ip'        => '',
			'submitnews_auth'      => 0,
			'submitnews_file'      => '',
		));
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/newspost.php?mode=sub&action=list');
		$I->click('a.e-tip[href="#submitted_'.$id.'"]');
		$I->waitForElementVisible('#link-text', self::TIMEOUT);
		$I->waitForJS('return document.querySelector("#submitted_'.$id.' .modal-dialog").getAnimations().length === 0;', self::TIMEOUT);

		$I->assertSame(self::TEXT, $I->executeJS('return document.getElementById("link-text").textContent;'), 'the preview shows the text as it was written');
	}

	private function assertTextIsKeptBesideAnIcon(\WebDriverTester $I, $clicked = '#link-text')
	{
		$this->waitForAPayloadToRun($I);

		$I->assertSame(array('SAFE', self::TEXT, 1), $I->executeJS('var clicked = document.querySelector(arguments[0]);'
			.' return [window.__linkText === 1 ? "RAN" : "SAFE", clicked.textContent.trim(), clicked.querySelectorAll("i.fa-spin").length];', array($clicked)));
	}
}
