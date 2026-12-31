<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * An update of Featurebox creates the category for boxes that nobody should see yet if it's missing, in a process that hasn't loaded the plugin's language file.
 */
class featureboxUpdateFromVersion1Test extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/**
	 * @return array[] the version the site had before the update
	 */
	public function versions()
	{
		return array(
			'from e107 1.x'                          => array('1.0'),
			'from 2.x, after an update that failed'  => array('1.1.3'),
		);
	}

	/**
	 * @dataProvider versions
	 * @param string $version
	 */
	public function testAMissingCategoryIsCreatedUnderItsName($version)
	{
		self::assertSame(array(
			'said'       => 'Adding default table data to table: <strong>featurebox_category</strong>',
			'categories' => array(array('Unassigned', 'unassigned', '255')),
		), $this->updateFrom($version));
	}

	public function testACategoryThatIsThereStaysAsItIs()
	{
		self::assertSame(array('said' => '', 'categories' => array(array('FBLAN_34', 'unassigned', '0'))), $this->updateFrom('1.1.3', 'FBLAN_34'));
	}

	/**
	 * Updates a table of its own, as the plugin declares it, which only the child sees.
	 *
	 * @param string $version
	 * @param string $title of the category that's there before the update, if any
	 * @return array what the update says, and the title, template and class of every category afterwards
	 */
	private function updateFrom($version, $title = '')
	{
		$there = $title === '' ? '' : "\$sql->insert('featurebox_category', array('fb_category_title' => '".$title."', 'fb_category_template' => 'unassigned', 'fb_category_class' => 0, 'fb_category_parms' => '')) || exit(1); ";

		list($found) = $this->marksFromBootedCli("e107::coreLan('', true); \$sql = e107::getDb(); "
			."\$declared = e107::getSingleton('db_verify', e_HANDLER.'db_verify_class.php')->getSqlFileTables(file_get_contents(e_PLUGIN.'featurebox/featurebox_sql.php')); "
			."\$at = array_search('featurebox_category', \$declared['tables'], true); "
			."\$sql->gen('CREATE TEMPORARY TABLE #featurebox_category ('.\$declared['data'][\$at].') ENGINE='.\$declared['engine'][\$at]); \$sql->getLastErrorNumber() && exit(1); ".$there
			."require_once(e_PLUGIN.'featurebox/featurebox_setup.php'); \$setup = new featurebox_setup(); "
			."\$setup->upgrade_post((object) array('current_plug' => array('plugin_version' => '".$version."'))); "
			."\$said = array_filter(array_merge((array) e107::getMessage()->get(E_MESSAGE_SUCCESS, 'default', true), (array) e107::getMessage()->get(E_MESSAGE_ERROR, 'default', true))); "
			."\$categories = array(); foreach(\$sql->retrieve('featurebox_category', '*', '', true) as \$row) { \$categories[] = array(\$row['fb_category_title'], \$row['fb_category_template'], (string) \$row['fb_category_class']); } "
			."echo '@@'.json_encode(array('said' => implode('|', \$said), 'categories' => \$categories)).'@@'; ", 1);

		return json_decode($found, true);
	}
}
