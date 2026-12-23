<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * What {@see base_import_class::debug()} prints for a row read from the source site.
 */
class importDebugTableTest extends \Codeception\Test\Unit
{
	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/PHPFusion_import_class.php');
		require_once(e_PLUGIN.'import/providers/PHPNuke_import_class.php');
		require_once(__DIR__.'/import_source_double.php');
	}

	public function testASourceColumnNameIsPrintedAsText()
	{
		$import = new base_import_class();

		ob_start();
		$import->debug(array('<img src=x onerror=alert(1)>' => 'value'), array('user_name' => 'value'));
		$html = ob_get_clean();

		self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
		self::assertStringNotContainsString('<img', $html,
			'The source site names its own columns, so the import page must show each name as text');
	}

	public function testANumericKeyIsStillPrinted()
	{
		$import = new base_import_class();

		ob_start();
		$import->debug(array(7 => 'value'), array());
		$html = ob_get_clean();

		self::assertStringContainsString(">7</td>", $html);
	}

	/** @return array<string, array{0: string, 1: string}> */
	public function tasksThatShowTheirRow()
	{
		return array(
			'PHP-Fusion, members'   => array('PHPFusion_import', 'users'),
			'PHP-Fusion, groups'    => array('PHPFusion_import', 'userclass'),
			'PHP-Nuke, pages'       => array('PHPNuke_import', 'page'),
			'PHP-Nuke, forums'      => array('PHPNuke_import', 'forum'),
			'PHP-Nuke, topics'      => array('PHPNuke_import', 'forumthread'),
			'PHP-Nuke, forum posts' => array('PHPNuke_import', 'forumpost'),
		);
	}

	/**
	 * @dataProvider tasksThatShowTheirRow
	 * @param string $provider
	 * @param string $task
	 */
	public function testEveryRowThatAnImportShowsNamesItsColumnsAsText($provider, $task)
	{
		$columns = array('', 'group_id', 'group_name', 'group_description', 'user_algo', 'user_id', 'user_name', 'user_password',
			'user_email', 'user_hide_email', 'user_avatar', 'user_sig', 'user_posts', 'user_joined', 'user_lastvisit', 'user_location',
			'user_birthdate', 'user_aim', 'user_icq', 'user_msn', 'user_yahoo', 'user_web', 'user_offset', 'user_ip', 'R&D <b>notes</b>');

		$import = new $provider();
		$import->ourDB = new import_source_double(array(array_fill_keys($columns, '1')));
		$import->currentTask = $task;

		ob_start();
		$import->getNext(array());
		$html = ob_get_clean();

		self::assertStringContainsString('R&amp;D &lt;b&gt;notes&lt;/b&gt;</td>', $html);
		self::assertStringNotContainsString('<b>', $html);
	}
}
