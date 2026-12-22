<?php

/**
 * Which menus an administrator's dashboard shows.
 *
 * @see adminstyle_infopanel::chosenMenus()
 */
class DashboardMenuListCest
{
	const DASHBOARD = '/e107_admin/admin.php';

	/** An entry that ends the menu it stands for and starts something else. */
	const ENTRY = 'x/x|TRUE}{GLYPH=fa-p7dashboard}{GLYPH=fa-p7end';

	const RUN = 'fa-p7dashboard';

	/** @var string the main administrator's own settings */
	private $prefs;

	public function _before(AcceptanceTester $I)
	{
		$this->prefs = (string) $I->grabFromDatabase('e107_user', 'user_prefs', array('user_id' => 1));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->updateInDatabase('e107_user', array('user_prefs' => $this->prefs), array('user_id' => 1));
	}

	public function anAdministratorWhoIsNotOfferedTheMenusCannotSaveThem(AcceptanceTester $I)
	{
		$id = $I->loginAsDelegatedAdmin('p7dashnone', '');

		$this->saveMenus($I, array(self::ENTRY));
		$I->dontSeeInSource(self::RUN);

		$I->amOnPage(self::DASHBOARD);
		$I->dontSeeInSource(self::RUN);
		$I->dontSeeInDatabase('e107_user', array('user_id' => $id, 'user_prefs like' => '%GLYPH%'));
	}

	public function anEntryAnEarlierVersionSavedIsLeftOut(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7dashold', '', array(
			'user_prefs' => "array (\n  'core-infopanel-menus' => \n  array (\n    0 => '".self::ENTRY."',\n  ),\n)",
		));

		$I->amOnPage(self::DASHBOARD);
		$I->dontSeeInSource(self::RUN);
	}

	public function theMainAdministratorPutsMenusOnTheDashboard(AcceptanceTester $I)
	{
		$page = $I->haveInDatabase('e107_page', \Test\Rows::page(array('menu_name' => 'p7dashpage', 'menu_title' => 'p7 custom menu', 'menu_text' => 'p7 custom text')));
		$I->haveInDatabase('e107_menus', \Test\Rows::menu(array('menu_name' => 'p7dashpage', 'menu_path' => (string) $page)));
		$I->haveInDatabase('e107_menus', \Test\Rows::menu(array('menu_name' => 'powered_by_menu', 'menu_path' => 'siteinfo/')));

		$I->loginAsAdmin();
		$I->amOnPage(self::DASHBOARD);
		$I->dontSeeInSource('credits_logo.png');

		$this->saveMenus($I, array((string) $page, 'siteinfo/powered_by_menu', self::ENTRY));

		$I->amOnPage(self::DASHBOARD);
		$I->seeInSource('p7 custom text');
		$I->seeInSource('credits_logo.png');
		$I->dontSeeInSource(self::RUN);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[] $menus
	 * @return void
	 */
	private function saveMenus(AcceptanceTester $I, array $menus)
	{
		$I->amOnPage(self::DASHBOARD);
		preg_match('#e-token=([^"\'&]+)#', $I->grabPageSource(), $token);

		$I->sendPostRequest(self::DASHBOARD, array(
			'submit-mymenus' => '1',
			'e-mye107'       => array('e-users'),
			'e-mymenus'      => $menus,
			'e-token'        => $token[1],
		));
	}
}
