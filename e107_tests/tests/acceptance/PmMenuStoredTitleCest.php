<?php

/**
 * The private messaging menu prints its stored title as text, after looking up a language term it names.
 */
class PmMenuStoredTitleCest
{
	/** The menu area the default theme's news page renders. */
	const MENU_AREA = 1;

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
		$I->dropPluginProbe();
	}

	public function aStoredTitleIsPrintedAsText(AcceptanceTester $I)
	{
		$this->haveTheMenu($I, 'Pmq7p <span title=&quot;x autofocus onfocus=pmq7p() y&quot;>S</span>');

		$I->see('Pmq7p <span title="x autofocus onfocus=pmq7p() y">S</span>');
		$I->dontSeeElement('span[onfocus]');
		$I->dontSeeElement('span[title="x autofocus onfocus=pmq7p() y"]');
	}

	public function theDefaultTitleIsTheLanguageTermItNames(AcceptanceTester $I)
	{
		$this->haveTheMenu($I, 'LAN_PLUGIN_PM_NAME');

		$I->see('Private Messenger');
		$I->dontSee('LAN_PLUGIN_PM_NAME');
	}

	/**
	 * Places the menu on the news page with this title and opens the page as the main administrator, a member the menu shows itself to.
	 *
	 * @param AcceptanceTester $I
	 * @param string $title as {@see e_parse::toDB()} stores it
	 * @return void
	 */
	private function haveTheMenu(AcceptanceTester $I, $title)
	{
		$I->havePluginInstalled('pm');
		$I->havePluginPrefUntilAfter('pm', 'title', $title);
		$I->haveInDatabase('e107_menus', array(
			'menu_name' => 'pm_menu', 'menu_location' => self::MENU_AREA, 'menu_order' => 0,
			'menu_class' => '0', 'menu_pages' => '', 'menu_path' => 'pm/', 'menu_layout' => '', 'menu_parms' => '',
		));

		$I->loginAsAdmin();
		$I->amOnPage('/news.php');
	}
}
