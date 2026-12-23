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
 * How the import page shows a database error, of the source site's database and of e107's own.
 */
class importDatabaseErrorTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const PREFIX = 'nukeprobe_';

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/smf_import_class.php');
		require_once(__DIR__.'/import_source_double.php');

		e107::getMessage()->reset();
	}

	protected function _after()
	{
		e107::getDb()->dropTable(self::PREFIX.'topics');
		e107::getMessage()->reset();
	}

	public function testAnErrorOfTheSmfDatabaseIsShownAsText()
	{
		foreach(array('users', 'forum') as $task)
		{
			$smf = new smf_import();
			$smf->ourDB = new import_source_double(array(), "Unknown column 'a<b>c' in 'field list' \xE9");

			self::assertFalse($smf->setupQuery($task), $task);

			$errors = implode('', (array) e107::getMessage()->get(E_MESSAGE_ERROR, 'default', true));

			self::assertStringContainsString('Unknown column &#039;a&lt;b&gt;c&#039; in &#039;field list&#039;', $errors, $task);
			self::assertStringNotContainsString('<b>', $errors, $task);
		}
	}

	public function testAnErrorOnWritingARowIsShownAsText()
	{
		$sql = e107::getDb();
		$sql->gen('CREATE TABLE `'.MPREFIX.self::PREFIX."topics` (topicid INT NOT NULL, topicname VARCHAR(20) NOT NULL DEFAULT 'a',
			topictext VARCHAR(20) NOT NULL DEFAULT 'a', topicimage VARCHAR(20) NOT NULL DEFAULT '')");
		$sql->gen('INSERT INTO `'.MPREFIX.self::PREFIX.'topics` (topicid) SELECT MIN(category_id) FROM `'.MPREFIX.'news_category`');

		$this->getModule('\Helper\Unit')->writeAppFile('import_news_class.php', "<?php require_once(e_PLUGIN.'import/import_news_class.php');");

		$post = array(
			'import_source'   => 'db',
			'dbParamDatabase' => e107::getMySQLConfig('defaultdb'),
			'dbParamPrefix'   => MPREFIX.self::PREFIX,
			'selectedTables'  => array('newscategory' => 'newscategory'),
			'runConversion'   => '1',
		);

		$seed = "e107::getConfig()->setPref('plug_installed/import', '1.0'); e107::plugLan('import', 'global'); ";
		$seed .= '$_POST = '.var_export($post, true).'; ';

		$page = $this->openAdminPage('e107_plugins/import/admin_import.php', 'mode=main&action=import&type=PHPNuke', '0', $seed);

		self::assertStringContainsString('Duplicate entry &#039;', $page);
		self::assertStringNotContainsString("Duplicate entry '", $page);
	}
}
