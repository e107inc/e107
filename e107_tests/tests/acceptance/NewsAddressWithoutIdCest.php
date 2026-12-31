<?php

/**
 * The news address style without IDs reads a tag or an author from the address and hands it to news.php as the page's query string, which the login menu prints into its form.
 */
class NewsAddressWithoutIdCest
{
	/** A shipped theme whose layouts render menu area 1 on news pages. */
	const THEME = 'bootstrap5';

	const MENU_AREA = 1;

	const PROFILE_PREF = 'url_config/news';

	/** "Friendly URLs without ID", the news profile whose own parser reads tag and author addresses. */
	const PROFILE = 'core/sef_noid';

	/** Ends a double-quoted attribute and opens an element of its own. */
	const BREAKOUT = 'x"><b id="v93j">';

	/** {@see NewsAddressWithoutIdCest::BREAKOUT} as the page's query string carries it. */
	const BREAKOUT_IN_QUERY = 'x%22%3E%3Cb+id%3D%22v93j%22%3E';

	public function _before(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_menus', array(
			'menu_name'     => 'login_menu',
			'menu_location' => self::MENU_AREA,
			'menu_order'    => 1,
			'menu_class'    => 0,
			'menu_pages'    => '',
			'menu_path'     => 'login_menu/',
			'menu_layout'   => '',
			'menu_parms'    => '',
		));
		$I->haveSiteTheme(self::THEME);
		$I->haveSitePrefUntilAfter(self::PROFILE_PREF, self::PROFILE);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropThemeFixtures();
	}

	public function aTagAddressCannotAddMarkupToThePage(AcceptanceTester $I)
	{
		$I->amOnPage('/news/tag/'.rawurlencode(self::BREAKOUT));

		$I->seeResponseCodeIs(200);
		$I->dontSeeElement('#v93j');
		$I->seeElement("form[action$='?tag=".self::BREAKOUT_IN_QUERY."']");
	}

	public function anAuthorAddressCannotAddMarkupToThePage(AcceptanceTester $I)
	{
		$I->amOnPage('/news/author/'.rawurlencode(self::BREAKOUT));

		$I->seeResponseCodeIs(200);
		$I->dontSeeElement('#v93j');
		$I->seeElement("form[action$='?author=".self::BREAKOUT_IN_QUERY."&page=0']");
	}

	public function theLoginFormOnATagPageStillPostsBackToIt(AcceptanceTester $I)
	{
		$I->amOnPage('/news/tag/foo');

		$I->seeResponseCodeIs(200);
		$I->seeElement("form[action$='/news/tag/foo/?tag=foo']");
	}
}
