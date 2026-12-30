<?php

/**
 * Admin markup written by hand carries the classes Bootstrap 5 needs, next to the ones Bootstrap 3 reads.
 */
class AdminBootstrap5ClassesCest
{
	const MEMBER = 'k5member';

	const TASK = 'k5task::run';

	const FIELD = 'k5field';

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aTabStripNamesItsTabsAndTheOpenOne(AcceptanceTester $I)
	{
		$strips = array(
			'/e107_admin/emoticon.php'                             => '#emoticon-activate',
			'/e107_admin/frontpage.php?mode=create'                => '#home',
			'/e107_admin/newspost.php?mode=main&action=create'     => '#news-body-container',
			'/e107_admin/image.php?mode=main&action=dialog&for=download_file&bbcode=img&video=1&glyph=1&tagid=k5&iframe=1' => '#core-media-select',
			'/e107_admin/plugin.php?mode=create&action=build&newplugin=chatbox_menu&step=3'     => '#xml',
		);

		$I->expectOutboundRequest('www.googleapis.com');
		$I->loginAsAdmin();

		foreach($strips as $page => $firstTab)
		{
			$I->amOnPage($page);
			$this->seeTabStrip($I, $firstTab);
		}
	}

	public function theTabsOfAnAdministratorsPermissionsNameTheOpenOne(AcceptanceTester $I)
	{
		$admin = $I->haveMember(self::MEMBER, self::MEMBER, array('user_admin' => 1, 'user_perms' => '4'));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/administrator.php');
		$I->click("//*[@name='edit_admin[".$admin."]']");

		$this->seeTabStrip($I, '#tab1');
	}

	public function theTabbedDashboardNamesItsTabsAndTheOpenOne(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->haveSitePrefUntilAfter('adminstyle', 'tabbed');
		$I->amOnPage('/e107_admin/admin.php');

		$this->seeTabStrip($I, '#core-main-1');
	}

	public function theActionsOfAMemberAreDropdownItems(AcceptanceTester $I)
	{
		$member = $I->haveMember(self::MEMBER, self::MEMBER);

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');

		$action = "//ul[contains(@class, 'dropdown-menu')]/li/a[@data-action-user='".$member."']";
		$I->seeElement($action);
		$I->dontSeeElement($action."[not(contains(concat(' ', @class, ' '), ' dropdown-item '))]");
		$I->seeElement("//ul[contains(@class, 'dropdown-menu')]/li[@class='divider dropdown-divider']");
	}

	public function theChoicesOfFileInspectorAreFormChecks(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->haveSitePrefUntilAfter('developer', 1);
		$I->amOnPage('/e107_admin/fileinspector.php?mode=main&action=setup');

		foreach(array('missing', 'noncore', 'oldcore', 'num', 'line') as $name)
		{
			$I->seeElement("//span[@class='form-check-inline']/input[@name='".$name."'][@class='form-check-input']");
			$I->dontSeeElement("//input[@name='".$name."'][not(@class='form-check-input')]");
		}
	}

	public function theScheduleOfATaskIsOneRowOfSelects(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/cron.php?mode=main&action=edit&id='.$this->haveTask($I));

		foreach(array('minute', 'hour', 'day', 'month', 'weekday') as $part)
		{
			$I->seeElement("//div[@class='d-grid d-md-flex gap-2']/select[@name='tab[".$part."][]'][@class='form-select']");
		}
	}

	public function aScheduleSavedInTheFormIsShownAgain(AcceptanceTester $I)
	{
		$form = '/e107_admin/cron.php?mode=main&action=edit&id='.$this->haveTask($I);
		$shown = array('minute' => array('5', '20'), 'hour' => array('3'), 'day' => array('*'), 'month' => array('*'), 'weekday' => array('1'));

		$I->loginAsAdmin();
		$I->amOnPage($form);
		$I->selectOption("//select[@name='tab[minute][]']", $shown['minute']);
		$I->click("//button[@name='etrigger_submit']");
		$I->seeInDatabase('e107_cron', array('cron_function' => self::TASK, 'cron_tab' => '5,20 3 * * 1'));

		$I->amOnPage($form);

		foreach($shown as $part => $values)
		{
			$I->assertSame($values, $I->grabMultiple("//select[@name='tab[".$part."][]']/option[@selected]", 'value'), $part);
		}
	}

	public function theAccessRatesOfTheBanListAreSelectsWithinTheirSentence(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/banlist.php?mode=main&action=options');

		foreach(array('ban_access_guest', 'ban_access_member') as $name)
		{
			$I->seeElement("//select[@name='".$name."'][@class='tbox form-select d-inline-block w-auto']");
		}
	}

	public function theFieldTypesOfAnExtendedFieldAreASelect(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users_extended.php?mode=main&action=create');

		$I->seeElement("//select[@name='user_extended_struct_type'][contains(@class, 'tbox form-select e-select')]");
	}

	public function theTableAndColumnsOfATableFieldAreSelects(AcceptanceTester $I)
	{
		$field = $I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'   => self::FIELD,
			'user_extended_struct_text'   => self::FIELD,
			'user_extended_struct_type'   => 4,
			'user_extended_struct_values' => 'user,user_id,user_name,user_name',
		)));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users_extended.php?mode=main&action=edit&id='.$field);
		$this->seeTableFieldSelects($I);

		$I->sendAjaxPostRequest('/e107_admin/users_extended.php?mode=ajax&action=changeTable', array(
			'e-token'  => $I->grabValueFrom("//input[@name='e-token']"),
			'table_db' => 'user',
		));
		$this->seeTableFieldSelects($I);
	}

	private function haveTask(AcceptanceTester $I)
	{
		return $I->haveInDatabase('e107_cron', array(
			'cron_name'        => 'k5task',
			'cron_category'    => 'mail',
			'cron_description' => 'k5task',
			'cron_function'    => self::TASK,
			'cron_tab'         => '0 3 * * 1',
			'cron_lastrun'     => 0,
			'cron_active'      => 0,
		));
	}

	private function seeTableFieldSelects(AcceptanceTester $I)
	{
		foreach(array('table_db' => 'e-ajax', 'field_id' => 'e-select', 'field_value' => 'e-select', 'field_order' => 'e-select') as $name => $script)
		{
			$I->seeElement("//select[@name='".$name."'][@class='tbox form-select ".$script."']");
		}
	}

	private function seeTabStrip(AcceptanceTester $I, $target)
	{
		$strip = "//ul[contains(@class, 'nav-tabs')][li/a[@href='".$target."']]";

		$I->seeElement($strip."/li[@class='nav-item active']/a[@class='nav-link active'][@href='".$target."']");
		$I->seeNumberOfElements($strip."/li/a[contains(concat(' ', @class, ' '), ' active ')]", 1);
		$I->seeElement($strip."/li[position() > 1]/a[@class='nav-link']");
		$I->dontSeeElement($strip."/li[not(contains(concat(' ', @class, ' '), ' nav-item '))]");
		$I->dontSeeElement($strip."/li/a[not(contains(concat(' ', @class, ' '), ' nav-link '))]");
	}
}
