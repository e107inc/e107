<?php

/**
 * The FAQ page shows the search term, category or tag from its own address as text, not markup.
 *
 * @see e107_plugins/faqs/faqs.php view_all_query()
 */
class FaqsReflectedSearchCest
{
	const PAGE = '/e107_plugins/faqs/faqs.php';

	/** Markup toDB() keeps for a viewer who may post HTML; no seeded FAQ matches it, so the page shows its "not found" message. */
	const TERM = 'R3XSS<b>x</b>';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');
		$I->amSignedInAs();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('faqs');
	}

	public function aSearchTermInTheLinkIsShownAsText(AcceptanceTester $I)
	{
		$this->seeTermAsText($I, 'srch');
	}

	public function aTagInTheLinkIsShownAsText(AcceptanceTester $I)
	{
		$this->seeTermAsText($I, 'tag');
	}

	public function aCategoryInTheLinkIsShownAsText(AcceptanceTester $I)
	{
		$this->seeTermAsText($I, 'cat');
	}

	public function aTermSentAsAListStillRendersThePage(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE.'?srch%5B%5D=R3LIST&tag%5B%5D=R3LIST&cat%5B%5D=R3LIST');

		$I->seeResponseCodeIs(200);
		$I->seeInSource('</html>');
	}

	private function seeTermAsText(AcceptanceTester $I, $parameter)
	{
		$I->amOnPage(self::PAGE.'?'.$parameter.'='.rawurlencode(self::TERM));

		$I->seeResponseCodeIs(200);
		$I->dontSeeInSource('R3XSS<b>');
		$I->seeInSource('R3XSS&lt;b&gt;x&lt;/b&gt;');
	}
}
