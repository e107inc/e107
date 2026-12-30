<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Repairing or updating a plugin adds the extended user fields its e_user.php declares and the site doesn't have, as it does for the fields in plugin.xml.
 */
class pluginUserFieldsRepairTest extends \Test\Unit
{
	const PLUGIN = '_blank';

	const FROM_XML = 'plugin__blank_custom';

	const FROM_ADDON = 'plugin__blank_field1';

	/** @var bool whether plugin_installflag is set: other tests put plugins into plug_installed without installing them */
	private $wasInstalled;

	protected function _before()
	{
		$this->wasInstalled = (bool) e107::getDb()->createQueryBuilder()->select('plugin_installflag')->from('plugin')->where('plugin_path', self::PLUGIN)->fetchOne();
		$this->removePlugin();
		e107::getPlugin()->install(self::PLUGIN);
	}

	protected function _after()
	{
		$this->removePlugin();

		if($this->wasInstalled)
		{
			e107::getPlugin()->install(self::PLUGIN);
		}
	}

	/**
	 * @dataProvider steps
	 * @param string $step what the plugin manager calls it
	 */
	public function testAMissingFieldIsAddedAndTheOthersKeepWhatMembersEntered($step)
	{
		e107::getDb()->insert('user_extended', array('user_extended_id' => 1, 'user_plugin__blank_field2' => 7, '_DUPLICATE_KEY_UPDATE' => true));

		foreach(array(self::FROM_XML, self::FROM_ADDON) as $name)
		{
			self::assertTrue($this->hasField($name), $name);
			e107::getUserExt()->user_extended_remove($name, $name);
			self::assertFalse($this->hasField($name), $name);
		}

		e107::getPlugin()->install_plugin_xml(self::PLUGIN, $step);

		self::assertTrue($this->hasField(self::FROM_XML), self::FROM_XML);
		self::assertTrue($this->hasField(self::FROM_ADDON), self::FROM_ADDON);
		self::assertSame('7', (string) e107::getDb()->retrieve('user_extended', 'user_plugin__blank_field2', 'user_extended_id=1'));
	}

	/**
	 * @return array
	 */
	public function steps()
	{
		return array('repair' => array('refresh'), 'update' => array('upgrade'));
	}

	/**
	 * @param string $name
	 * @return bool whether the site has both the field and its column
	 */
	private function hasField($name)
	{
		return e107::getUserExt()->user_extended_field_exist($name) && e107::getDb()->field('user_extended', 'user_'.$name) !== false;
	}

	private function removePlugin()
	{
		e107::getPlugin()->uninstall(self::PLUGIN, array('delete_tables' => true, 'delete_xfields' => true));
	}
}
