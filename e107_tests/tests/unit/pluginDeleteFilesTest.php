<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The delete button on each row of the Plugin Manager's list of plugins that are not installed, in e107_admin/plugin.php.
 *
 * @see https://github.com/e107inc/e107/issues/5602
 */
class pluginDeleteFilesTest extends \Test\Unit
{
	use \Test\ScriptClassPages;

	const SCRIPT = 'e107_admin/plugin.php';

	const NOT_INSTALLED_LIST = 'mode=avail&action=list';

	const INSTALLED_LIST = 'mode=installed&action=list';

	const NOT_INSTALLED = 'aaa_plugin_delete_files_test';

	const INSTALLED = 'aaa_plugin_delete_files_test_installed';

	protected function _before()
	{
		$this->writeAppFile('e107_plugins/' . self::NOT_INSTALLED . '/plugin.xml', \Test\PluginDeclaration::xml(self::NOT_INSTALLED));
		$this->writeAppFile('e107_plugins/' . self::NOT_INSTALLED . '/languages/English.php', "<?php\n");
		$this->writeAppFile('e107_plugins/' . self::INSTALLED . '/plugin.xml', \Test\PluginDeclaration::xml(self::INSTALLED, false));

		e107::getPlug()->clearCache();
		$this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::NOT_INSTALLED_LIST);
	}

	protected function _after()
	{
		foreach(array(self::NOT_INSTALLED, self::INSTALLED) as $folder)
		{
			if(is_file(e_PLUGIN . $folder . '/plugin.xml'))
			{
				$this->deleteAppFile('e107_plugins/' . $folder . '/plugin.xml');
			}

			e107::getConfig()->removePref('plug_installed/' . $folder);
		}

		e107::getConfig()->save(false, true, false);
		e107::getPlug()->clearCache();
	}

	public function testANotInstalledPluginsRowOffersToDeleteItsFilesBehindTheConfirm()
	{
		$page = $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::NOT_INSTALLED_LIST);
		$id = $this->idOf(self::NOT_INSTALLED);

		self::assertSame(1, preg_match("/<button[^>]*name=(['\"])etrigger_delete\[" . $id . "\]\\1[^>]*>/", $page, $button), "the row has no delete button posting the list delete trigger:\n" . $page);
		self::assertStringContainsString('data-confirm=', $button[0]);

		$installed = $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::INSTALLED_LIST);

		self::assertStringContainsString(self::INSTALLED, $installed);
		self::assertStringNotContainsString('etrigger_delete[', $installed, 'an installed plugin offers to delete its files');
	}

	public function testDeletingANotInstalledPluginRemovesItsFolderAndItsRowForGood()
	{
		$id = $this->idOf(self::NOT_INSTALLED);

		$out = $this->deleteThroughTheList(self::NOT_INSTALLED_LIST, $id);

		self::assertFalse(is_dir(e_PLUGIN . self::NOT_INSTALLED), "the folder is still there:\n" . $out);
		self::assertFalse($this->idOf(self::NOT_INSTALLED), 'the row is still there');

		$this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::NOT_INSTALLED_LIST);

		self::assertFalse($this->idOf(self::NOT_INSTALLED), 'the row came back on the next visit');
	}

	public function testAnInstalledPluginsFilesAreNotDeleted()
	{
		$id = $this->idOf(self::INSTALLED);

		$out = $this->deleteThroughTheList(self::INSTALLED_LIST, $id);

		self::assertTrue(is_file(e_PLUGIN . self::INSTALLED . '/plugin.xml'), "the folder is gone:\n" . $out);
		self::assertSame($id, $this->idOf(self::INSTALLED), "the row is gone:\n" . $out);
	}

	public function testARowWhosePluginIsStillRecordedAsInstalledOffersNoDeleteAndRefusesOne()
	{
		e107::getConfig()->setPref('plug_installed/' . self::NOT_INSTALLED, '1.0')->save(false, true, false);
		$id = $this->idOf(self::NOT_INSTALLED);

		$page = $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, self::NOT_INSTALLED_LIST);
		$out = $this->deleteThroughTheList(self::NOT_INSTALLED_LIST, $id);

		self::assertStringContainsString(self::NOT_INSTALLED, $page);
		self::assertStringNotContainsString('etrigger_delete[' . $id . ']', $page);
		self::assertTrue(is_file(e_PLUGIN . self::NOT_INSTALLED . '/plugin.xml'), "the folder is gone:\n" . $out);
		self::assertSame($id, $this->idOf(self::NOT_INSTALLED), "the row is gone:\n" . $out);
	}

	/**
	 * @param string $folder
	 * @return int|false the plugin's row id, or false when it has no row
	 */
	private function idOf($folder)
	{
		$id = e107::getDb()->createQueryBuilder()->select('plugin_id')->from('plugin')->where('plugin_path', $folder)->fetchOne();

		return $id === null ? false : (int) $id;
	}

	/**
	 * @param string $list the list's query string
	 * @param int $id
	 * @return string the list after the row's delete button was pressed
	 */
	private function deleteThroughTheList($list, $id)
	{
		return $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, $list, \Test\AdminListPost::rowDelete($id));
	}
}
