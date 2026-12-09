<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The page links of the chatbox's chat.php, which it builds from the address the visitor asked for.
 *
 * @group plugins
 */
class chatPagerAddressTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\InstalledPlugins;

	protected function _before()
	{
		$this->installPluginFor('chatbox_menu', 'chatbox');
	}

	protected function _after()
	{
		$this->uninstallInstalledPlugins();
	}

	public function testACurlyBracketInTheAddressCannotEndThePager()
	{
		$page = $this->renderInBootedCli('e107_plugins/chatbox_menu/chat.php', '', '', array(),
			array('REQUEST_URI' => '/e107_plugins/chatbox_menu/chat.php/talk}'));

		self::assertStringContainsString("<div class='nextprev'></div>", $page,
			"a chatbox of one page has no page links, whatever the address holds:\n".$page);
	}
}
