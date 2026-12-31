<?php

/**
 * The step of the update from e107 1.x that finds out each plugin's category, with an installed plugin it can't ask.
 */
class UpdateFromVersion1Cest
{
	const PLUGIN = 'aaa_plugin_without_a_folder';

	/** The plugin table's update passes over a folder with e107_ in its name. */
	const SKIPPED = 'aaa_e107_plugin';

	const PLUGINS = '/e107_admin/plugin.php';

	const FROM_VERSION_1 = 'update_core[706_to_800]';

	const LATER = 'update_core[20x_to_latest]';

	public function _before(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->removeAppPath('e107_plugins/'.self::PLUGIN);
		$I->removeAppPath('e107_plugins/'.self::SKIPPED);
	}

	public function onePressFinishesItAndFreesTheLaterUpdates(AcceptanceTester $I)
	{
		$this->haveInstalledPlugin($I, self::PLUGIN);
		$this->haveInstalledPlugin($I, self::SKIPPED);
		$I->removeAppPath('e107_plugins/'.self::PLUGIN);
		$this->haveAPluginTableFromVersion1($I);
		$this->haveALaterUpdatePending($I);

		$this->openUpdatePage($I);
		$I->seeElement(array('name' => self::FROM_VERSION_1));
		$I->seeElement($this->greyedOut(self::LATER));

		$I->click(array('name' => self::FROM_VERSION_1));

		$I->seeElement('.alert-success');
		$this->seeOnlyTheLaterUpdate($I);
		$this->openUpdatePage($I);
		$this->seeOnlyTheLaterUpdate($I);

		$I->click(array('name' => self::LATER));
		$I->seeElement('.alert-success');
		$I->dontSeeElement(array('name' => self::LATER));

		$this->seeRow($I, self::PLUGIN, 2);
		$this->seeRow($I, self::SKIPPED, 1);
		$this->bringTheFolderBackAndSeeNothingOffered($I);
		$this->uninstall($I, self::PLUGIN);
		$this->uninstall($I, self::SKIPPED);
	}

	private function bringTheFolderBackAndSeeNothingOffered(AcceptanceTester $I)
	{
		$this->writePlugin($I, self::PLUGIN);
		$I->amOnPage(self::PLUGINS.'?mode=installed&action=list');
		$this->seeRow($I, self::PLUGIN, 1);

		$this->openUpdatePage($I);
		$I->dontSeeElement(array('name' => self::FROM_VERSION_1));
	}

	private function openUpdatePage(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/e107_update.php?e-token='.urlencode($I->grabFreshAdminToken(self::PLUGINS.'?mode=installed&action=list')));
	}

	private function seeOnlyTheLaterUpdate(AcceptanceTester $I)
	{
		$I->dontSeeElement(array('name' => self::FROM_VERSION_1));
		$I->seeElement(array('name' => self::LATER));
		$I->dontSeeElement($this->greyedOut(self::LATER));
	}

	/**
	 * @param string $update
	 * @return string
	 */
	private function greyedOut($update)
	{
		return 'button[name="'.$update.'"][disabled]';
	}

	private function haveInstalledPlugin(AcceptanceTester $I, $folder)
	{
		$this->writePlugin($I, $folder);
		$this->ask($I, 'install', $folder);
		$this->seeRow($I, $folder, 1);
	}

	private function writePlugin(AcceptanceTester $I, $folder)
	{
		$I->writeAppFile('e107_plugins/'.$folder.'/plugin.xml', '<?xml version="1.0" encoding="utf-8"?>'."\n"
			.'<e107Plugin name="'.$folder.'" version="1.0" date="2026-12-31" compatibility="2.0" installRequired="true">'
			.'<author name="e107 Inc." url="https://e107.org" /><description>Fixture</description><category>misc</category></e107Plugin>'."\n");
	}

	private function uninstall(AcceptanceTester $I, $folder)
	{
		$this->ask($I, 'uninstall', $folder);
		$I->click("[name='uninstall_confirm']");
		$this->seeRow($I, $folder, 0);
	}

	private function ask(AcceptanceTester $I, $action, $folder)
	{
		$token = $I->grabFreshAdminToken(self::PLUGINS.'?mode=installed&action=list');
		$I->amOnPage(self::PLUGINS.'?mode=installed&action='.$action.'&path='.$folder.'&e-token='.urlencode($token));
	}

	private function seeRow(AcceptanceTester $I, $folder, $installed)
	{
		$I->seeInDatabase('e107_plugin', array('plugin_path' => $folder, 'plugin_installflag' => $installed));
	}

	private function haveALaterUpdatePending(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_session', array('session_id' => 'aaasessionkeyedbyitsownid', 'session_expires' => time() + 86400, 'session_data' => ''));
	}

	/** Version 1 has no column for a plugin's category, so it's empty in every row once the update has added it. */
	private function haveAPluginTableFromVersion1(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_plugin', array('plugin_category' => ''), array('plugin_id >' => 0));
	}
}
