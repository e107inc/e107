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
 * The providers the Import tool offers on its first page.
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
}
