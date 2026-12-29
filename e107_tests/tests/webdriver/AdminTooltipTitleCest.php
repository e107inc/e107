<?php

/**
 * What the admin area's field tooltips make of a title an author wrote.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class AdminTooltipTitleCest
{
	const IMAGE = '/e107_images/logo.png';
	const TIMEOUT = 10;

	public function aCommentInATitleStaysAComment(\WebDriverTester $I)
	{
		$this->hoverOverATitleOf($I, "<!--<x --/><img src='".self::IMAGE."' onload='window.__tooltipTitle=1'>-->");
		$I->executeJS('window.__imageLoaded = false; var img = new Image();'
			.' img.onload = function () { window.__imageLoaded = true; }; img.src = arguments[0];', array(self::IMAGE));
		$I->waitForJS('return window.__imageLoaded === true;', self::TIMEOUT);

		$I->assertSame(array('SAFE', 0), $I->executeJS('return [window.__tooltipTitle === 1 ? "RAN" : "SAFE",'
			.' document.querySelectorAll(".tooltip-inner img").length];'));
	}

	public function markupInATitleIsStillShownAsMarkup(\WebDriverTester $I)
	{
		$this->hoverOverATitleOf($I, 'Open <b>all day</b>');

		$I->assertSame('Open <b>all day</b>', $I->executeJS('return document.querySelector(".tooltip-inner").innerHTML;'));
	}

	/**
	 * Opens the preview of a news submission holding an element titled $title, and points at that element.
	 */
	private function hoverOverATitleOf(\WebDriverTester $I, $title)
	{
		$id = $I->haveInDatabase('e107_submitnews', array(
			'submitnews_name'      => 'author',
			'submitnews_email'     => 'author@example.com',
			'submitnews_title'     => 'Holiday hours',
			'submitnews_category'  => 1,
			'submitnews_item'      => '<div id="tooltip-title" class="tbox" title="'.htmlspecialchars($title, ENT_QUOTES).'">Opening hours</div>',
			'submitnews_datestamp' => time(),
			'submitnews_ip'        => '',
			'submitnews_auth'      => 0,
			'submitnews_file'      => '',
		));
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/newspost.php?mode=sub&action=list');
		$I->click('a.e-tip[href="#submitted_'.$id.'"]');
		$I->waitForElementVisible('#tooltip-title', self::TIMEOUT);
		$I->waitForJS('return document.querySelector("#submitted_'.$id.' .modal-dialog").getAnimations().length === 0;', self::TIMEOUT);
		$I->moveMouseOver('#tooltip-title');
		$I->waitForElement('.tooltip-inner', self::TIMEOUT);
	}
}
