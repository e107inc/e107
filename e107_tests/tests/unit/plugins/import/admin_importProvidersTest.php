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
 * The providers the Import tool offers on its first page, and the upgrade that takes a retired one off an upgraded site.
 */
class admin_importProvidersTest extends \Test\Unit
{
	protected function _after()
	{
		putenv('QUERY_STRING');
	}

	public function testTheImportToolNoLongerOffersTheHtmlProvider()
	{
		putenv('QUERY_STRING=mode=main&action=list');

		$seed = "e107::getUser()->setData(e107::user(1)); ";
		$seed .= "e107::getConfig()->setPref('plug_installed/import', '1.0'); ";
		$seed .= "e107::plugLan('import', 'global'); ";

		$page = $this->renderInBootedCli('e107_plugins/import/admin_import.php', $seed, self::BUFFERED, array('e_ADMIN_AREA' => true));

		self::assertStringContainsString('<!-- RSS -->', $page, "The provider list did not render, so its entries cannot be read:\n".$page);
		self::assertStringNotContainsString('<!-- HTML -->', $page, "The Import tool still offers the HTML provider:\n".$page);
	}

	public function testTheUpdateOffersAndRunsTheImportUpgradeOnASiteThatKeptTheHtmlProvider()
	{
		$this->writeAppFile('e107_plugins/import/providers/html_import_class.php', "<?php\n");

		$php = <<<'PHP'
$provider = e_PLUGIN.'import/providers/html_import_class.php';
e107::getConfig()->setPref('plug_installed/import', e107::getPlug()->load('import')->getVersion());
$plugin = e107::getPlugin();
echo "\n@@", (int) array_key_exists('import', (array) $plugin->updateRequired()), "@@\n";
$plugin->execute_function('import', 'upgrade', 'post');
echo "\n@@", (int) file_exists($provider), "@@\n";
echo "\n@@", (int) array_key_exists('import', (array) $plugin->updateRequired()), "@@\n";
PHP;

		list($offered, $kept, $offeredAfter) = $this->marksFromBootedCli($php, 3);

		self::assertSame('1', $offered, 'The update page does not offer the Import upgrade to a site at the current version that kept the HTML provider');
		self::assertSame('0', $kept, 'The Import upgrade left the HTML provider in place');
		self::assertSame('0', $offeredAfter, 'The update page still offers the Import upgrade once the provider is gone');
	}
}
