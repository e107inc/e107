<?php

/**
 * What the gallery's picture viewer does with a #prettyPhoto fragment, in a browser that runs it.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class GalleryFragmentCest
{
	use \Test\MarkupPages;

	const TIMEOUT = 10;
	const MARKUP = '<a data-gal="prettyPhoto[gfrag]" href="/e107_plugins/gallery/images/butterfly.jpg">one</a> <a data-gal="prettyPhoto[gfrag]" href="/e107_plugins/gallery/images/horse.jpg">two</a> <a id="gfrag" class="e-expandit" href="#gfragbox">more</a><div id="gfragbox" style="display:none">More text.</div>';

	/** @var int */
	private $page;

	public function _before(\WebDriverTester $I)
	{
		$I->havePluginPrefUntilAfter('gallery', 'pp_global', 1);
		$this->page = $this->havePage($I, self::MARKUP);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
	}

	public function aFragmentOpensThePictureItNames(\WebDriverTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->page.'#prettyPhoto[gfrag]/1/');

		$I->waitForElementVisible('#fullResImage', self::TIMEOUT);
		$I->assertStringContainsString('horse.jpg', $I->grabAttributeFrom('#fullResImage', 'src'));
	}

	/**
	 * The viewer acts on the fragment from a timer of 50 ms, so one of the same length set after it ends after it.
	 */
	public function aFragmentIsReadAsANameAndNotAsASelector(\WebDriverTester $I)
	{
		$I->amOnPage('/page.php?id='.$this->page."#prettyPhoto'],a[id=gfrag],a[id='/0/");

		$I->waitForJS('return window.hashRel !== undefined;', self::TIMEOUT);
		$I->executeAsyncJS('setTimeout(arguments[0], 50);');
		$I->dontSeeElement('#gfragbox');
	}
}
