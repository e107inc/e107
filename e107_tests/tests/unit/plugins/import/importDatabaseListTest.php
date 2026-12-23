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
 * The list of the server's databases on a provider's import form.
 */
class importDatabaseListTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	public function testTheNamesOfTheDatabasesAreShownAsText()
	{
		$seed = <<<'PHP'
class importprobe_db extends db
{
	public function gen($query, $debug = false, $log_type = '', $log_remark = '')
	{
		return parent::gen($query === 'SHOW DATABASES' ? "SELECT 'shop_two' AS `Database` UNION SELECT 'a<b title=\"c\">' AS `Database`" : $query, $debug, $log_type, $log_remark);
	}
}
e107::setRegistry('core/e107/singleton/db', new importprobe_db());
e107::getConfig()->setPref('plug_installed/import', '1.0');
e107::plugLan('import', 'global');

PHP;

		$page = $this->openAdminPage('e107_plugins/import/admin_import.php', 'mode=main&action=import&type=phpbb3', '0', $seed);

		self::assertStringContainsString('>shop_two</option>', $page);
		self::assertStringContainsString('>a&lt;b title=&quot;c&quot;&gt;</option>', $page);
		self::assertStringNotContainsString('<b title="c">', $page);
	}
}
