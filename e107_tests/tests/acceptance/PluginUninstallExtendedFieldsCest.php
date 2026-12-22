<?php

/**
 * The plugin uninstall form offers to keep or delete the extended user fields a plugin's e_user.php declares, beside those in its plugin.xml, and the Extended Fields list can still delete a kept one.
 */
class PluginUninstallExtendedFieldsCest
{
	const PLUGINS = '/e107_admin/plugin.php';

	const FIELDS = '/e107_admin/users_extended.php?mode=main&action=list';

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('_blank');
		$I->dropPluginProbe();
	}

	public function theUninstallFormListsTheFieldsOfEUserPhpAndKeepsThemByDefault(AcceptanceTester $I)
	{
		$this->openTheUninstallFormOfBlank($I);

		foreach(array('plugin__blank_custom', 'plugin__blank_field1', 'plugin__blank_field2', 'plugin__blank_field3') as $field)
		{
			$I->see($field, '#core-plugin-confirmUninstall');
		}

		$I->seeOptionIsSelected("select[name='delete_xfields']", 'No');
	}

	public function theAdminUserFormLeavesOutTheKeptFieldsOfAnUninstalledPlugin(AcceptanceTester $I)
	{
		$this->uninstallBlankKeepingItsFields($I);

		$I->amOnPage('/e107_admin/users.php?mode=main&action=edit&id=1');

		$I->seeElement("input[name='user_name']");
		$I->dontSeeInSource('plugin__blank_');
	}

	public function theExtendedFieldsListSaysAKeptFieldsPluginIsNotInstalledInPlaceOfAPreview(AcceptanceTester $I)
	{
		$this->uninstallBlankKeepingItsFields($I);

		$I->amOnPage(self::FIELDS);

		$I->see('Required plugin not installed: _blank', '#plugin-user-extended-list-table');
		$I->dontSee('not found in e_form');
	}

	public function theExtendedFieldsListDeletesAKeptFieldWithItsColumn(AcceptanceTester $I)
	{
		$this->uninstallBlankKeepingItsFields($I);
		$id = $I->grabFromDatabase('e107_user_extended_struct', 'user_extended_struct_id', array('user_extended_struct_name' => 'plugin__blank_field3'));

		$I->amOnPage(self::FIELDS);
		$I->click("[name='etrigger_delete[{$id}]']");
		$I->click("button[name='etrigger_delete_confirm']");

		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'plugin__blank_field3'));
		$I->assertSame(array(), $I->getDbModule()->_getDbh()->query("SHOW COLUMNS FROM e107_user_extended LIKE 'user_plugin__blank_field3'")->fetchAll());
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function uninstallBlankKeepingItsFields(AcceptanceTester $I)
	{
		$this->openTheUninstallFormOfBlank($I);
		$I->click("button[name='uninstall_confirm']");
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function openTheUninstallFormOfBlank(AcceptanceTester $I)
	{
		$I->havePluginInstalled('_blank');
		$I->loginAsAdmin();
		$token = $I->grabFreshAdminToken(self::PLUGINS . '?mode=installed&action=list');

		$I->amOnPage(self::PLUGINS . '?mode=installed&action=uninstall&path=_blank&e-token=' . urlencode($token));
	}
}
