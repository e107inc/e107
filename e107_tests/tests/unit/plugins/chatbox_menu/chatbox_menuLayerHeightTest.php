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
 * The height of the chatbox menu's scrolling layer, which the plugin's settings store in the core preferences.
 */
class chatbox_menuLayerHeightTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;
	use \Test\PageXPath;
	use \Test\ScriptClassPages;

	const LAYER = "<div style='border : 0; padding : 4px; width : auto; height : %dpx; overflow : auto; '>";

	/** @var bool */
	private $createdTable = false;

	/** @var callable|null */
	private $restorePrefs;

	protected function _before()
	{
		$this->createdTable = \Test\CoreTable::createDeclared('chatbox', e_PLUGIN.'chatbox_menu/chatbox_sql.php');
	}

	protected function _after()
	{
		if($this->createdTable)
		{
			\Test\CoreTable::drop('chatbox');
		}

		if($this->restorePrefs !== null)
		{
			$restorePrefs = $this->restorePrefs;
			$this->restorePrefs = null;
			call_user_func($restorePrefs);
		}
	}

	public function testAStoredHeightThatIsNoNumberPrintsAsItsNumber()
	{
		$printed = $this->menuWithLayerHeight("250' onmouseover='chatbox_menuLayerHeightTest()' a='");

		self::assertStringContainsString(sprintf(self::LAYER, 250), $printed, "the layer was not drawn:\n".$printed);
		self::assertStringNotContainsString('onmouseover', $printed);
	}

	public function testANumericHeightPrintsAsBefore()
	{
		$printed = $this->menuWithLayerHeight('200');

		self::assertStringContainsString(sprintf(self::LAYER, 200), $printed, "the layer was not drawn:\n".$printed);
	}

	public function testTheSettingsStoreAPostedHeightAsANumber()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();

		$page = $this->openAsScriptClass(e_UC_NOBODY, 'e107_plugins/chatbox_menu/admin_chatbox.php', '', array(
			'chatbox_posts'   => 10,
			'cb_layer'        => 1,
			'cb_layer_height' => "300' onmouseover='chatbox_menuLayerHeightTest()' a='",
			'cb_emote'        => 0,
			'cb_mod'          => e_UC_ADMIN,
			'cb_user_addon'   => 0,
			'updatesettings'  => 1,
		), "e107::getConfig()->setPref('plug_installed/chatbox_menu', '1.1'); ");

		$stored = e107::unserialize((string) self::storedPrefsValue('SitePrefs'));

		self::assertSame(300, $stored['cb_layer_height'], "the settings stored another height:\n".$page);
	}

	/**
	 * @param string $height the stored height
	 * @return string what the menu printed
	 */
	private function menuWithLayerHeight($height)
	{
		$php = "e107::getConfig()->setPref('plug_installed/chatbox_menu', '1.1'); ";
		$php .= "e107::getConfig()->setPref('cb_layer', 1); ";
		$php .= "e107::getConfig()->setPref('cb_layer_height', ".var_export($height, true)."); ";
		$php .= "e107::getCache()->clear('nq_chatbox'); ";
		$php .= "require_once(e_PLUGIN.'chatbox_menu/chatbox_menu.php'); ";

		list($output) = $this->runInBootedCli($php);

		return implode("\n", $output);
	}
}
