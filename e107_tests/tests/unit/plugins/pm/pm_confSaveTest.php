<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

require_once(__DIR__.'/pm_limit_fixture.php');

/**
 * @group plugins
 *
 * What the Save button of the private messaging plugin's older configuration page, pm_conf.php, stores: each setting it offers, as the administrator's own post would be, and nothing else.
 */
class pm_confSaveTest extends pm_limit_fixture
{
	protected function _before()
	{
		parent::_before();

		$this->storePrefs(array('title' => 'LAN_PLUGIN_PM_NAME', 'perpage' => '10'));
	}

	public function testAnAdministratorWithoutScriptSavesATitleWithoutIt()
	{
		$page = $this->save(e_UC_NOBODY, 'Pmq7c <b>bold</b><script>pmq7c()</script>');
		$prefs = $this->stored();

		self::assertSame('7', $prefs['perpage'], "The save did not store the settings:\n".$page);
		self::assertStringContainsString('<b>bold</b>', $prefs['title']);
		self::assertStringNotContainsString('<script', $prefs['title']);
	}

	public function testAnAdministratorWithScriptSavesATitleWithIt()
	{
		$this->save(e_UC_MAINADMIN, 'Pmq7c <script>pmq7c()</script>');

		self::assertStringContainsString('<script>', $this->stored()['title']);
	}

	public function testAPlainTitleIsStoredAsBefore()
	{
		$this->save(e_UC_NOBODY, 'Messages q7c');

		self::assertSame('Messages q7c', $this->stored()['title']);
	}

	public function testAStoredTitleIsShownInItsBoxAsTyped()
	{
		$this->storePrefs(array('title' => 'Tom&#039;s &quot;PMs&quot; q7c', 'perpage' => '10'));

		$page = $this->renderPage('e107_plugins/pm/pm_conf.php', 'main', "\$GLOBALS['_E107']['phpunit'] = true; \$_GET['iframe'] = '1'; e107::plugLan('pm', true); ", array('e_ADMIN_AREA' => true));

		self::assertStringContainsString('pm_option-title', $page, "The settings form was not shown:\n".$page);
		self::assertStringContainsString('Tom&#039;s &quot;PMs&quot; q7c', $page);
		self::assertStringNotContainsString('&amp;#039;', $page);
	}

	public function testOnlyTheSettingsThePageOffersAreStored()
	{
		$this->save(e_UC_NOBODY, 'Messages q7c', array('pm_option-q7c_extra' => 'q7c', 'pm_option-pm_max_send' => '9'));
		$prefs = $this->stored();

		self::assertSame('9', $prefs['pm_max_send']);
		self::assertArrayNotHasKey('q7c_extra', $prefs);
	}

	public function testASettingSentAsAListLeavesTheStoredOneAlone()
	{
		$this->save(e_UC_NOBODY, array('Messages q7c'));

		self::assertSame('LAN_PLUGIN_PM_NAME', $this->stored()['title']);
	}

	public function testTheMostRecipientsBoxSavesItsOwnSetting()
	{
		$page = $this->renderPage('e107_plugins/pm/pm_conf.php', 'main', "\$GLOBALS['_E107']['phpunit'] = true; \$_GET['iframe'] = '1'; e107::plugLan('pm', true); ", array('e_ADMIN_AREA' => true));

		self::assertSame(1, preg_match('/name=[\'"]pm_option-pm_max_send[\'"]/', $page), "The box was not named for its setting:\n".$page);
	}

	/**
	 * Presses Save on the page as the main administrator, opened as an iframe, the one way the page reaches its save on PHP 8.
	 *
	 * @param int $script the class that may post script
	 * @param string|array $title
	 * @param array $more other fields to post
	 * @return string everything the page wrote
	 */
	private function save($script, $title, array $more = array())
	{
		$seed = "\$GLOBALS['_E107']['phpunit'] = true; ";
		$seed .= "e107::getConfig()->set('post_html', ".e_UC_MAINADMIN."); e107::getConfig()->set('post_script', ".(int) $script."); ";
		$seed .= "e107::setRegistry('core/e107/singleton/e_parse', new e_parse()); ";
		$seed .= "\$_GET['iframe'] = '1'; e107::plugLan('pm', true); ";

		return $this->renderPage('e107_plugins/pm/pm_conf.php', 'iframe=1',
			$seed.self::posting(array_merge(array('update_prefs' => 'Save', 'pm_option-title' => $title, 'pm_option-perpage' => '7'), $more)), array('e_ADMIN_AREA' => true));
	}

	/**
	 * @return array the plugin's preferences as the database holds them
	 */
	private function stored()
	{
		return (array) e107::unserialize((string) self::storedPrefsValue('plugin_pm'));
	}
}
