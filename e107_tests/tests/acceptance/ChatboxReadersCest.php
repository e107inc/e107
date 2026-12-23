<?php

/**
 * Wherever the chatbox's messages are shown, the class of its menu says who may read them.
 */
class ChatboxReadersCest
{
	const PLUGIN = 'chatbox_menu';

	const PASSWORD = 'CorrectHorse1';

	/** A page whose template prints the chatbox by its own code, without a row in the menus table. */
	const PROBE_FILE = 'e107_tests_chatbox_readers_probe.php';

	/** The class every member has, e_UC_MEMBER. */
	const MEMBERS = 253;

	/** The class nobody has, e_UC_NOBODY. */
	const NO_ONE = 255;

	/** A menu area the theme does not print, so that a message found on a page is not the menu's own copy. */
	const AREA = 90;

	const LANGUAGE_TABLE = 'e107_lan_spanish_menus';

	/** Every place that shows messages, as {@see ChatboxReadersCest::seeMessagesIn()} names them. */
	const EVERYWHERE = array('page', 'search', 'list', 'feed', 'form');

	const NOWHERE = array();

	/** @var string */
	private $marker;

	/** @var int cb_id */
	private $message;

	public function _before(AcceptanceTester $I)
	{
		$this->marker = strtolower(uniqid('chatboxreaders', false));

		$I->havePluginInstalled(self::PLUGIN);
		$I->havePluginInstalled('rss_menu');
		$I->havePluginInstalled('list_new');
		$I->havePluginPrefs('list_new', \Test\ListNewPrefs::showing(array('recent_page'), array(self::PLUGIN)));
		$I->haveTheSearchSettingsOpened();
		$I->haveMember('chatreader', self::PASSWORD);
		$I->haveInDatabase('e107_rss', array(
			'rss_name' => 'Chatbox', 'rss_url' => 'chatbox', 'rss_topicid' => '', 'rss_path' => self::PLUGIN, 'rss_text' => 'fixture',
			'rss_datestamp' => time(), 'rss_class' => 0, 'rss_limit' => 10,
		));
		$this->message = $I->haveInDatabase('e107_chatbox', array(
			'cb_nick' => '1.e107', 'cb_message' => 'Before '.$this->marker.'word after '.$this->marker.'text.',
			'cb_datestamp' => time() - 60, 'cb_blocked' => 0, 'cb_ip' => '127.0.0.1',
		));
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->getDbModule()->_getDbh()->exec('DROP TABLE IF EXISTS '.self::LANGUAGE_TABLE);
		$I->havePluginPrefs('list_new', array());
		$I->restoreSitePrefs();
		$I->dropPluginInstall('list_new');
		$I->dropPluginInstall('rss_menu');
		$I->dropPluginInstall(self::PLUGIN);
		$I->dropPluginProbe();
	}

	public function aMenuForMembersIsReadByMembers(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, self::MEMBERS);

		$this->seeMessagesIn($I, self::NOWHERE);

		$I->loginAsMember('chatreader', self::PASSWORD);
		$this->seeMessagesIn($I, self::EVERYWHERE);
	}

	public function aMenuForEveryoneIsReadByAGuest(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, '');

		$this->seeMessagesIn($I, self::EVERYWHERE);
	}

	public function oneMenuTheVisitorSeesIsEnough(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, self::MEMBERS);
		$this->haveActiveMenu($I, self::NO_ONE);
		$this->haveActiveMenu($I, 0, 'Another_Layout');
		$I->haveSitePrefUntilAfter('sitetheme_layouts/another_layout', 'Another layout of the theme');

		$this->seeMessagesIn($I, self::EVERYWHERE);
	}

	public function aMenuInALayoutTheThemeLacksDoesNotCount(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, 0, 'layout_of_an_earlier_theme');
		$this->haveActiveMenu($I, self::MEMBERS);

		$this->seeMessagesIn($I, self::NOWHERE);
	}

	public function whileOnlyAnEarlierThemesMenusAreLeftTheMenuManagersEntryDecides(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, self::MEMBERS, 'layout_of_an_earlier_theme');

		$this->seeMessagesIn($I, self::EVERYWHERE);

		$this->haveManagersEntry($I, self::MEMBERS);
		$this->seeMessagesIn($I, self::NOWHERE);

		$I->getDbModule()->_getDbh()->exec("DELETE FROM e107_menus WHERE menu_name = '".self::PLUGIN."' AND menu_location = 0");
		$this->seeMessagesIn($I, self::EVERYWHERE);
	}

	public function aLanguageWithoutAnActiveMenuFollowsTheMainLanguage(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, self::MEMBERS);
		$this->haveSpanishMenus($I);

		$this->seeMessagesIn($I, self::NOWHERE);
	}

	public function aLanguageWithAnActiveMenuFollowsItsOwn(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, self::MEMBERS);
		$this->haveSpanishMenus($I);
		$I->haveInDatabase(self::LANGUAGE_TABLE, $this->activeMenu(0, ''));

		$this->seeMessagesIn($I, self::EVERYWHERE);
	}

	public function aMembersOwnThemeBringsTheLayoutTheyLookAt(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('allow_theme_select', (string) self::MEMBERS);
		$this->haveActiveMenu($I, self::NO_ONE);
		$this->haveActiveMenu($I, self::MEMBERS, 'default');
		$this->haveActiveMenu($I, self::MEMBERS, 'layout_of_an_earlier_theme');

		$I->loginAsMember('chatreader', self::PASSWORD);
		$this->seeMessagesIn($I, self::NOWHERE);

		$this->chooseTheme($I, 'default');
		$this->seeMessagesIn($I, self::EVERYWHERE);

		$this->chooseTheme($I, 'layout_of_an_earlier_theme');
		$this->open($I, 'feed');
		$I->dontSeeInSource($this->marker);

		$I->updateInDatabase('e107_menus', array('menu_class' => self::MEMBERS), array('menu_class' => self::NO_ONE));
		$this->open($I, 'feed');
		$I->seeInSource($this->marker);
	}

	public function theFeedsOwnClassAppliesOnTop(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, 0);
		$I->updateInDatabase('e107_rss', array('rss_class' => 2), array('rss_url' => 'chatbox'));

		$this->seeMessagesIn($I, array_values(array_diff(self::EVERYWHERE, array('feed'))));
	}

	public function theSearchAreasOwnClassAppliesOnTop(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, 0);
		$this->haveSearchAreaClass($I, self::MEMBERS);

		try
		{
			$this->seeMessagesIn($I, array_values(array_diff(self::EVERYWHERE, array('search'))));

			$I->loginAsMember('chatreader', self::PASSWORD);
			$this->seeMessagesIn($I, self::EVERYWHERE);
		}
		finally
		{
			$this->haveSearchAreaClass($I, 0);
		}
	}

	public function whoMayNotReadCannotPostThroughTheMenusForm(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('anon_post', 1);
		$this->haveActiveMenu($I, self::MEMBERS);

		$this->postMessage($I, $this->marker.'refused');
		$I->dontSeeInDatabase('e107_chatbox', array('cb_message' => $this->marker.'refused'));
		$I->seeInSource('You do not have the correct permissions');

		$I->updateInDatabase('e107_menus', array('menu_class' => 0), array('menu_name' => self::PLUGIN));
		$this->postMessage($I, $this->marker.'taken');
		$I->seeInDatabase('e107_chatbox', array('cb_message' => $this->marker.'taken'));
		$I->seeInSource($this->marker.'taken');
	}

	public function aThemePrintingTheChatboxItselfStillTakesPosts(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('anon_post', 1);
		$I->haveSitePrefUntilAfter('antiflood1', 0);
		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/chatbox_menu/admin_chatbox.php');
		$I->selectOption('cb_layer', '2');
		$I->click('updatesettings');
		$I->resetAllCookies();
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());

		$I->amOnProbe();
		$I->seeInSource("/e107_plugins/chatbox_menu/chatbox_menu.php', 'chatbox_posts'");
		$I->seeInSource($this->marker.'text');

		$this->postMessage($I, $this->marker.'by a guest');
		$I->seeInSource($this->marker.'by a guest');

		$this->haveManagersEntry($I, self::MEMBERS);
		$this->postMessage($I, $this->marker.'refused');
		$I->dontSeeInSource($this->marker);
		$I->dontSeeInDatabase('e107_chatbox', array('cb_message' => $this->marker.'refused'));

		$I->loginAsMember('chatreader', self::PASSWORD);
		$this->postMessage($I, $this->marker.'by a member');
		$I->seeInSource($this->marker.'by a member');
	}

	public function noOneMeansNobodyButTheModeratorsOnTheirPage(AcceptanceTester $I)
	{
		$this->haveActiveMenu($I, self::NO_ONE);

		$this->seeMessagesIn($I, self::NOWHERE);

		$I->loginAsMember('chatreader', self::PASSWORD);
		$this->seeMessagesIn($I, self::NOWHERE);

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$this->seeMessagesIn($I, array('page'));
		$this->deleteTheMessage($I);
	}

	public function aMemberWhoModeratesDeletesUnderNoOne(AcceptanceTester $I)
	{
		$I->haveUserClass(211, 'fixture_chat_moderators');
		$I->haveSitePrefUntilAfter('cb_mod', 211);
		$I->haveMember('chatmoderator', self::PASSWORD, array('user_class' => '211'));
		$this->haveActiveMenu($I, self::NO_ONE);

		$I->loginAsMember('chatmoderator', self::PASSWORD);

		$this->seeMessagesIn($I, array('page'));
		$this->deleteTheMessage($I);
	}

	public function withoutAModeratorClassAdministratorsModerate(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('cb_mod', null);
		$this->haveActiveMenu($I, self::NO_ONE);

		$this->seeMessagesIn($I, self::NOWHERE);

		$I->loginAsAdmin();
		$this->seeMessagesIn($I, array('page'));
	}

	public function moderatorsSetToNoOneLeaveNobody(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('cb_mod', self::NO_ONE);
		$this->haveActiveMenu($I, self::NO_ONE);

		$I->loginAsAdmin();

		$this->seeMessagesIn($I, self::NOWHERE);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[] $places every place that shows the visitor the message, in the order of {@see ChatboxReadersCest::EVERYWHERE}
	 * @return void
	 */
	private function seeMessagesIn(AcceptanceTester $I, array $places)
	{
		$found = array();

		foreach(self::EVERYWHERE as $place)
		{
			$this->open($I, $place);
			$I->seeResponseCodeIs(200);

			if(strpos($I->grabPageSource(), $this->marker.'text') !== false)
			{
				$found[] = $place;
			}
		}

		$I->assertSame($places, $found);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $place
	 * @return void
	 */
	private function open(AcceptanceTester $I, $place)
	{
		$addresses = array(
			'page'   => '/e107_plugins/chatbox_menu/chat.php',
			'search' => '/search.php?q='.$this->marker.'word&t='.self::PLUGIN.'&r=0',
			'list'   => '/e107_plugins/list_new/list.php',
			'feed'   => '/e107_plugins/rss_menu/rss.php?chatbox.2',
		);

		if($place === 'form')
		{
			$this->postMessage($I, '');

			return;
		}

		$I->amOnPage($addresses[$place]);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $message empty to be given the messages alone
	 * @return void
	 */
	private function postMessage(AcceptanceTester $I, $message)
	{
		$I->amOnPage('/contact.php');
		$I->sendPostRequest('/e107_plugins/chatbox_menu/chatbox_menu.php', array(
			'chatbox_ajax' => 1, 'chat_submit' => 1, 'ajax_used' => 1, 'nick' => 'visitor', 'cmessage' => $message,
			'e-token' => $I->grabToken(),
		));
	}

	/**
	 * Saves the search settings with another class for the chatbox's area, and leaves nobody signed in.
	 *
	 * @param AcceptanceTester $I
	 * @param int $class
	 * @return void
	 */
	private function haveSearchAreaClass(AcceptanceTester $I, $class)
	{
		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/search.php');
		$I->selectOption('plug_handlers['.self::PLUGIN.'][class]', (string) $class);
		$I->click('update_main');
		$I->resetAllCookies();
	}

	private function deleteTheMessage(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/chatbox_menu/chat.php');
		$I->sendPostRequest('/e107_plugins/chatbox_menu/chat.php', array(
			'moderate' => 1, 'delete' => array($this->message => 1), 'e-token' => $I->grabToken(),
		));

		$I->dontSeeInDatabase('e107_chatbox', array('cb_id' => $this->message));
	}

	private function haveActiveMenu(AcceptanceTester $I, $class, $layout = '')
	{
		$I->haveInDatabase('e107_menus', $this->activeMenu($class, $layout));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $layout what the member asks of the bundled theme _blank, which has a layout named default
	 * @return void
	 */
	private function chooseTheme(AcceptanceTester $I, $layout)
	{
		$I->updateInDatabase('e107_user', array('user_prefs' => var_export(array(
			'sitetheme' => '_blank', 'sitetheme_deflayout' => $layout, 'sitetheme_custompages' => array(),
		), true)), array('user_loginname' => 'chatreader'));
	}

	private function haveManagersEntry(AcceptanceTester $I, $class)
	{
		$I->updateInDatabase('e107_menus', array('menu_class' => $class), array('menu_name' => self::PLUGIN, 'menu_location' => 0));
	}

	/**
	 * Gives the site a second language, with a menu table that holds the chatbox's entry and no active menu, and has the visitor read the site in it.
	 *
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function haveSpanishMenus(AcceptanceTester $I)
	{
		$I->writeAppFile('e107_languages/Spanish/Spanish.php', file_get_contents(APP_PATH.'/e107_languages/English/English.php'));
		$I->haveSitePrefUntilAfter('multilanguage', 1);

		$dbh = $I->getDbModule()->_getDbh();
		$dbh->exec('CREATE TABLE '.self::LANGUAGE_TABLE.' LIKE e107_menus');
		$dbh->exec('INSERT INTO '.self::LANGUAGE_TABLE.' SELECT * FROM e107_menus WHERE menu_location = 0');

		$I->setCookie('e107_language', 'Spanish');
	}

	/**
	 * @param string|int $class
	 * @param string $layout as the menus table spells it: '' for the site's default layout
	 * @return array a row of the menus table
	 */
	private function activeMenu($class, $layout)
	{
		return array(
			'menu_name' => self::PLUGIN, 'menu_location' => self::AREA, 'menu_order' => 9, 'menu_class' => (string) $class,
			'menu_pages' => '', 'menu_path' => self::PLUGIN.'/', 'menu_layout' => $layout, 'menu_parms' => '',
		);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
// Fixture for ChatboxReadersCest.
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
require_once(HEADERF);
echo e107::getParser()->parseTemplate('{PLUGIN=chatbox_menu}', true);
require_once(FOOTERF);
PHP;
	}
}
