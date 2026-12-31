<?php

/**
 * The Plugin Manager lists a plugin whose plugin.php ends in an error and says so when it can't act on it, instead of ending the page or doing half of it.
 */
class BrokenPluginFileCest
{
	const PLUGINS = '/e107_admin/plugin.php';

	const PLUGIN = 'aaa_broken_manager_test';

	public function _before(AcceptanceTester $I)
	{
		if(PHP_VERSION_ID < 70000)
		{
			$I->markTestSkipped('PHP 5.6 has no error that could be caught here.');
		}

		$I->expectOutboundRequest('e107.org');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_plugin', array('plugin_installflag' => 0), array('plugin_path' => self::PLUGIN));
	}

	/**
	 * @example ["install", 0, "Installation failed!"]
	 * @example ["uninstall", 1, "Unable to uninstall!"]
	 */
	public function nothingIsDoneWithAPluginThatCannotBeRead(AcceptanceTester $I, \Codeception\Example $example)
	{
		list($action, $installed, $refused) = array($example[0], $example[1], $example[2]);
		$I->writeAppFile('e107_plugins/'.self::PLUGIN.'/plugin.php', "<?php\n\$eplug_description = ".self::PLUGIN."_no_such_function();\n\$eplug_prefs = array('aaa_broken_manager_pref' => 1);\n");
		$I->loginAsAdmin();
		$token = $I->grabFreshAdminToken(self::PLUGINS.'?mode=installed&action=list');
		$I->updateInDatabase('e107_plugin', array('plugin_installflag' => $installed), array('plugin_path' => self::PLUGIN));

		$I->amOnPage(self::PLUGINS.'?mode=installed&action='.$action.'&path='.self::PLUGIN.'&e-token='.urlencode($token));

		if($action === 'uninstall')
		{
			$I->click("[name='uninstall_confirm']");
		}

		$I->see($refused.' '.self::PLUGIN.'/plugin.php', '.alert-danger');
		$I->dontSeeElement('.alert-success');
		$I->seeInDatabase('e107_plugin', array('plugin_path' => self::PLUGIN, 'plugin_installflag' => $installed));
	}
}
