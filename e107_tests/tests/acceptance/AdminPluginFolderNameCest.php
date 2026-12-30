<?php

/**
 * The Plugin Manager and the update screen act on a plugin by the name of its folder in the plugin directory.
 */
class AdminPluginFolderNameCest
{
	const PLUGINS = '/e107_admin/plugin.php';
	const UPDATES = '/e107_admin/e107_update.php';

	/** A folder name with every sign a plugin's folder may well have. */
	const PLUGIN = 'aaa-folder_name.test 2';

	const NOT_FOUND = 'the plugin directory has no plugin in a folder of that name';

	public function _before(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$this->writePlugin($I);
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->removeAppPath('e107_plugins/'.self::PLUGIN);
	}

	/**
	 * @example ["install"]
	 * @example ["repair"]
	 * @example ["upgrade"]
	 * @example ["uninstall"]
	 * @example ["pull"]
	 */
	public function aNameWithoutAPluginFolderChangesNothing(AcceptanceTester $I, \Codeception\Example $example)
	{
		foreach(array('aaa_no_such_folder', '') as $folder)
		{
			$this->ask($I, $example[0], $folder);

			$I->seeInSource(self::NOT_FOUND);
			$I->dontSeeElement('.alert-success');
		}
	}

	public function aPluginIsInstalledRepairedUpgradedAndUninstalledByItsFolderName(AcceptanceTester $I)
	{
		foreach(array('install', 'repair', 'upgrade') as $action)
		{
			$this->ask($I, $action, self::PLUGIN);
			$this->seePluginDone($I, 1);
		}

		$this->uninstall($I);
	}

	public function anInstalledPluginWhoseFolderWasDeletedIsNoLongerListed(AcceptanceTester $I)
	{
		$this->ask($I, 'install', self::PLUGIN);
		$I->removeAppPath('e107_plugins/'.self::PLUGIN);

		$this->ask($I, 'uninstall', self::PLUGIN);

		$I->seeInSource(self::NOT_FOUND);
		$I->dontSeeInDatabase('e107_plugin', array('plugin_path' => self::PLUGIN));

		$this->writePlugin($I);
		$this->ask($I, 'install', self::PLUGIN);
		$this->uninstall($I);
	}

	public function theUpdateScreenUpdatesAPluginByItsFolderName(AcceptanceTester $I)
	{
		$this->ask($I, 'install', self::PLUGIN);

		$this->update($I, self::PLUGIN);
		$I->dontSeeInSource(self::NOT_FOUND);
		$I->seeInSource('Successfully updated : '.self::PLUGIN);

		$this->update($I, 'aaa_no_such_folder');
		$I->seeInSource(self::NOT_FOUND);
		$I->dontSeeInSource('Successfully updated');

		$this->uninstall($I);
	}

	private function writePlugin(AcceptanceTester $I)
	{
		$I->writeAppFile('e107_plugins/'.self::PLUGIN.'/plugin.xml', \Test\PluginDeclaration::xml('Folder name test'));
	}

	private function ask(AcceptanceTester $I, $action, $folder)
	{
		$token = $I->grabFreshAdminToken(self::PLUGINS.'?mode=installed&action=list');

		$I->amOnPage(self::PLUGINS.'?mode=installed&action='.$action.'&path='.rawurlencode($folder).'&e-token='.urlencode($token));
	}

	private function uninstall(AcceptanceTester $I)
	{
		$this->ask($I, 'uninstall', self::PLUGIN);
		$I->click("[name='uninstall_confirm']");
		$this->seePluginDone($I, 0);
	}

	private function seePluginDone(AcceptanceTester $I, $installed)
	{
		$I->dontSeeInSource(self::NOT_FOUND);
		$I->seeElement('.alert-success');
		$I->seeInDatabase('e107_plugin', array('plugin_path' => self::PLUGIN, 'plugin_installflag' => $installed));
	}

	private function update(AcceptanceTester $I, $folder)
	{
		$I->amOnCoreUpdatePage();
		$I->sendPostRequest(self::UPDATES, array('update' => array($folder => 'Update'), 'e-token' => $I->grabToken()));
	}
}
