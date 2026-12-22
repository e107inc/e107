<?php

/**
 * Which menus an administrator's dashboard shows, and in which layout.
 *
 * @see adminstyle_infopanel::chosenMenus()
 */
class DashboardMenuListCest
{
	const DASHBOARD = '/e107_admin/admin.php';

	/** An entry that ends the menu it stands for and starts something else. */
	const ENTRY = 'x/x|TRUE}{GLYPH=fa-p7dashboard}{GLYPH=fa-p7end';

	const RUN = 'fa-p7dashboard';

	const PICKER = self::DASHBOARD.'?mode=customize';

	const LAYOUTS = 'e107_admin/includes/layouts/flexpanel_';

	/** A layout a site added, named the way the picker accepts. */
	const OWN_LAYOUT = 'p7-own.layout';

	const ONLY_IN_DEFAULT = 'col-md-3 col-lg-2 admin-left-panel';

	/** @var string the main administrator's own settings */
	private $prefs;

	public function _before(AcceptanceTester $I)
	{
		$this->prefs = (string) $I->grabFromDatabase('e107_user', 'user_prefs', array('user_id' => 1));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->restoreSitePrefs();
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
			'user_prefs' => var_export(array('core-infopanel-menus' => array(self::ENTRY)), true),
		));

		foreach(array('flexpanel', 'infopanel') as $style)
		{
			$I->haveSitePrefUntilAfter('adminstyle', $style);
			$I->amOnPage(self::DASHBOARD);
			$I->seeInSource('core-infopanel_mye107');
			$I->dontSeeInSource(self::RUN);
		}
	}

	public function aLayoutTheSiteAddedIsUsed(AcceptanceTester $I)
	{
		$I->writeAppFile(self::LAYOUTS.self::OWN_LAYOUT.'.php', "<?php\n\$FLEXPANEL_LAYOUT = '<div id=\"p7-own\">{MENU_AREA_01}</div>';\n");
		$I->writeAppFile(self::LAYOUTS.'p7-copy.php.orig', 'p7');
		$this->loginWithLayout($I, 'p7dashown', self::OWN_LAYOUT);

		$I->amOnPage(self::DASHBOARD);
		$I->seeInSource('id="p7-own"');

		$I->amOnPage(self::PICKER);
		$I->seeElement($this->radio(self::OWN_LAYOUT).'[checked]');
		$I->dontSeeElement($this->radio('p7-copy.orig'));
	}

	public function layoutsWhoseNamesAreEqualNumbersAreToldApart(AcceptanceTester $I)
	{
		foreach(array('1.1', '1.10') as $layout)
		{
			$I->writeAppFile(self::LAYOUTS.$layout.'.php', "<?php\n\$FLEXPANEL_LAYOUT = '<div id=\"p7-".$layout."\">{MENU_AREA_01}</div>';\n");
		}

		$this->loginWithLayout($I, 'p7dashnum', '1.1');

		$I->amOnPage(self::DASHBOARD);
		$I->seeInSource('id="p7-1.1"');

		$I->amOnPage(self::PICKER);
		$I->seeElement($this->radio('1.1').'[checked]');
		$I->seeElement($this->radio('1.10'));
		$I->dontSeeElement($this->radio('1.10').'[checked]');
	}

	public function aLayoutThePickerDoesNotOfferGivesTheDefaultOne(AcceptanceTester $I)
	{
		foreach(array('p7dashname' => 'p7none', 'p7dashlist' => array('one_col')) as $login => $layout)
		{
			$this->loginWithLayout($I, $login, $layout);

			$I->amOnPage(self::DASHBOARD);
			$I->seeInSource(self::ONLY_IN_DEFAULT);
			$I->seeElement('#menu-area-07 [id^="core-infopanel_mye107"]');

			$I->amOnPage(self::PICKER);
			$I->seeElement($this->radio('default').'[checked]');
			$I->resetAllCookies();
		}
	}

	public function savingTheLayoutOnScreenKeepsTheArrangement(AcceptanceTester $I)
	{
		$id = $this->loginWithLayout($I, 'p7dashkeep', 'p7none', array(
			'core-flexpanel-order' => array('core-infopanel-mye107' => array('area' => 'menu-area-13', 'weight' => 1)),
		));

		$this->post($I, self::PICKER, array('e-flexpanel-layout' => 'default'));

		$I->seeInDatabase('e107_user', array('user_id' => $id, 'user_prefs like' => '%menu-area-13%'));
		$I->dontSeeInDatabase('e107_user', array('user_id' => $id, 'user_prefs like' => '%p7none%'));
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
	 * @param string $login
	 * @param mixed $layout the stored choice
	 * @param array $prefs the administrator's other settings
	 * @return int the administrator's id
	 */
	private function loginWithLayout(AcceptanceTester $I, $login, $layout, array $prefs = array())
	{
		return $I->loginAsDelegatedAdmin($login, '', array(
			'user_prefs' => var_export(array('core-flexpanel-layout' => $layout) + $prefs, true),
		));
	}

	/**
	 * @param string $layout
	 * @return string the picker's button for it
	 */
	private function radio($layout)
	{
		return 'input[name="e-flexpanel-layout"][value="'.$layout.'"]';
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[] $menus
	 * @return void
	 */
	private function saveMenus(AcceptanceTester $I, array $menus)
	{
		$this->post($I, self::DASHBOARD, array(
			'submit-mymenus' => '1',
			'e-mye107'       => array('e-users'),
			'e-mymenus'      => $menus,
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $page
	 * @param array $fields
	 * @return void
	 */
	private function post(AcceptanceTester $I, $page, array $fields)
	{
		$I->amOnPage($page);
		preg_match('#e-token=([^"\'&]+)#', $I->grabPageSource(), $token);

		$I->sendPostRequest($page, $fields + array('e-token' => $token[1]));
	}
}
