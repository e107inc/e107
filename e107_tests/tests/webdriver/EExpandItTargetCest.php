<?php

/**
 * What core's .e-expandit links reveal, in a browser that runs the handlers.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class EExpandItTargetCest
{
	use \Test\MarkupPages;

	const EXPANDER = '<a id="eexp" class="e-expandit" href="#eexpbox">more</a><div id="eexpbox" style="display:none">More text.</div>';
	const ANSWER = 'eexp-answer.json';
	const TIMEOUT = 10;

	public function anExpandItLinkWhoseTargetIsMarkupBuildsNothing(\WebDriverTester $I)
	{
		$this->clickLinkTo($I, 'e-expandit');
		$this->assertNothingRan($I);
	}

	public function anExpandItOnLinkWhoseTargetIsMarkupBuildsNothing(\WebDriverTester $I)
	{
		$this->clickLinkTo($I, 'e-expandit-on');
		$this->assertNothingRan($I);
	}

	public function anExpandItOffLinkWhoseTargetIsMarkupBuildsNothing(\WebDriverTester $I)
	{
		$this->clickLinkTo($I, 'e-expandit-off');
		$this->assertNothingRan($I);
	}

	public function anExpandItLinkStillRevealsTheElementItNames(\WebDriverTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, self::EXPANDER));
		$I->click('#eexp');

		$I->waitForElementVisible('#eexpbox', self::TIMEOUT);
	}

	public function anExpandItLinkStillOpensWithOneClickAfterAnAjaxResponse(\WebDriverTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I, $this->eAjaxLinkThatAnswers($I, 'eexpask', self::ANSWER).self::EXPANDER));
		$I->click('#eexpask');
		$this->waitForTheAnswer($I, 'eexpask');
		$I->click('#eexp');

		$this->seeItStayOpen($I, '#eexpbox');
	}

	public function anExpandItLinkInAnAdminListASearchRefreshedOpensWithOneClick(\WebDriverTester $I)
	{
		$comment = $I->haveInDatabase('e107_comments', array(
			'comment_item_id'     => 1,
			'comment_subject'     => 'Expand after a search',
			'comment_author_id'   => 1,
			'comment_author_name' => 'admin',
			'comment_datestamp'   => time(),
			'comment_comment'     => 'eexpsearch '.str_repeat('A comment long enough for the list to cut it short. ', 3),
			'comment_type'        => '0',
		));
		$link = json_encode('a[href="#comment-comment-'.$comment.'-expand"]');
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/comment.php');
		$I->executeJS('window.__eexpListed = document.querySelector('.$link.');');

		$I->fillField('#searchquery', 'eexpsearch');
		$I->waitForJS('var link = document.querySelector('.$link.'); return link !== null && link !== window.__eexpListed;', self::TIMEOUT);
		$I->executeJS('document.querySelector('.$link.').click();');

		$this->seeItStayOpen($I, '#comment-comment-'.$comment.'-expand');
	}

	/**
	 * Opens a page holding a link of $class whose href is markup the cleaner keeps, and clicks it where it stays.
	 */
	private function clickLinkTo(\WebDriverTester $I, $class)
	{
		$I->amOnPage('/page.php?id='.$this->havePage($I,
			'<a id="eexp" class="'.$class.'" href="&lt;img/src=\'x\'/ONERROR=window.top.__eexp=1&gt;">more</a>'));
		$I->assertSame("<img/src='x'/ONERROR=window.top.__eexp=1>",
			$I->executeJS('return document.getElementById("eexp").getAttribute("href");'), 'the page renders the href as it was written');
		$I->executeJS('document.addEventListener("click", function (event) { event.preventDefault(); });');
		$I->click('#eexp');
	}

	/**
	 * Waits for the slide on $box to finish, then sees it open, which a second click handler would have shut again.
	 */
	private function seeItStayOpen(\WebDriverTester $I, $box)
	{
		$box = json_encode($box);
		$I->waitForJS('return jQuery('.$box.').queue().length === 0 && !jQuery('.$box.').is(":animated");', self::TIMEOUT);

		$I->assertTrue($I->executeJS('return jQuery('.$box.').is(":visible");'), 'one click on the link left what it opens shut');
	}

	/**
	 * Waits for an image with the payload's address to fail after the click, so the payload's own image has had its chance.
	 */
	private function assertNothingRan(\WebDriverTester $I)
	{
		$I->executeJS('window.__eexpSentinel = false; var img = new Image();'
			.' img.onerror = function () { window.__eexpSentinel = true; }; img.src = "x";');
		$I->waitForJS('return window.__eexpSentinel === true;', self::TIMEOUT);

		$I->assertSame('SAFE', $I->executeJS('return window.__eexp === 1 ? "RAN" : "SAFE";'),
			'The link\'s target was built into an element and ran its handler.');
	}
}
