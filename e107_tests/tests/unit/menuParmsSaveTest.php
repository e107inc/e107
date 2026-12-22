<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What the Menu Manager stores for a placed menu's settings, which the menus then print, caption first.
 */
class menuParmsSaveTest extends \Test\Unit
{
	use \Test\HtmlAttributes;

	const LEGACY = '<i class="fa fa-star"></i> Legacy';

	/** @var int[] menus rows this test placed */
	private $placed = array();

	protected function _before()
	{
		e107::setRegistry('current_news_item');
	}

	protected function _after()
	{
		if($this->placed)
		{
			e107::getDb()->createQueryBuilder()->delete('menus')->where('menu_id', 'IN', $this->placed)->execute();
		}
	}

	public function testACaptionIsStoredAtItsSaversLevelAndAnUntouchedOneAsItWas()
	{
		$id = $this->place('news/', 'latestnews_menu', e107::serialize(array(
			'caption' => array('English' => 'Latest', 'French' => self::LEGACY),
			'count'   => '5',
		), 'json'));

		$this->saveAs('html', $id, array(
			'caption' => array('English' => '<b>Hot</b> & "new" <img src=x onerror=menucaption> <span title="a onmouseover=menutitle() b">S</span>', 'French' => self::LEGACY),
			'count'   => '5',
		));

		$parms = $this->stored($id);
		$this->assertKeepsHtmlButNoHandler('<b>Hot</b>', $parms['caption']['English'], 'a caption');
		self::assertSame(self::LEGACY, $parms['caption']['French'], 'a caption the form posted back untouched must be kept as it was stored');
		self::assertSame('5', $parms['count']);

		$menu = e107::getMenu()->renderMenu('news/', 'latestnews_menu', e107::serialize($parms, 'json'), true);
		self::assertStringContainsString('<b>Hot</b>', $menu, 'the menu must print the caption as HTML');
		$this->assertPrintsTheCaptionsTitleAndNoHandler('a onmouseover=menutitle() b', $menu);

		$legacy = e107::getMenu()->renderMenu('news/', 'latestnews_menu', e107::serialize(array('caption' => array(e_LANGUAGE => self::LEGACY)), 'json'), true);
		self::assertSame(array('fa fa-star'), $this->attributesOf($legacy, '//h2//i/@class'), 'markup stored before must still print: '.$legacy);

		$this->saveAs('html', $id, array('caption' => array('English' => 'R&amp;D News'), 'count' => '7'));
		$parms = $this->stored($id);
		self::assertSame('R&amp;D News', $parms['caption']['English'], 'a caption posted with an entity in it must not be encoded again');
		self::assertSame('7', $parms['count']);

		$this->saveAs('html', $id, array('caption' => array('English' => 'Latest News')));
		self::assertSame('Latest News', $this->stored($id)['caption']['English'], 'a plain caption must be stored as before');
	}

	public function testACaptionThatNamesATagIsKeptWhenItsFormPostsItBack()
	{
		$stored = 'Use &lt;b&gt; in &#123;SITENAME&#125;';
		$id = $this->place('news/', 'latestnews_menu', e107::serialize(array('caption' => array('English' => $stored), 'count' => '5'), 'json'));

		$this->saveAs('html', $id, array('caption' => array('English' => 'Use &lt;b> in {SITENAME}'), 'count' => '7'));

		self::assertSame(array('caption' => array('English' => $stored), 'count' => '7'), $this->stored($id));
	}

	public function testOnlyASaverWhoMayPostScriptKeepsIt()
	{
		$caption = '<i class="fa fa-home"></i> Home<script>menuscript()</script>';
		$id = $this->place('news/', 'latestnews_menu', '');

		$this->saveAs('script', $id, array('caption' => array('English' => $caption)));
		self::assertStringContainsString('<script>', $this->stored($id)['caption']['English'], 'a saver who may post script must keep it');

		$this->saveAs('html', $id, array('caption' => array('English' => $caption.' ')));
		$stored = $this->stored($id)['caption']['English'];
		self::assertStringNotContainsString('<script', $stored, 'a saver who may not post script must not keep it');

		$menu = e107::getMenu()->renderMenu('news/', 'latestnews_menu', e107::serialize($this->stored($id), 'json'), true);
		self::assertSame(array('fa fa-home'), $this->attributesOf($menu, '//h2//i/@class'), 'an icon in a caption must print as an icon: '.$menu);

		$this->saveAs('text', $id, array('caption' => array('English' => '<b>Bold</b> & co')));
		self::assertSame('Bold &amp; co', $this->stored($id)['caption']['English'], 'a saver who may not post HTML must have the caption stored as text');
	}

	/**
	 * The forum's menu reads the forum's global language file, which e107 loads only for an installed plugin, and the suite has no forum installed.
	 *
	 * @dataProvider captionedMenus
	 * @param string $path
	 * @param string $name
	 * @param string $field the caption field the menu's e_menu.php config() declares
	 */
	public function testAMenuPrintsAStoredCaptionAsItsAuthorSavedIt($path, $name, $field)
	{
		e107::plugLan('forum', 'global', true);
		$menu = e107::getMenu()->renderMenu($path, $name, e107::serialize(array($field => array(e_LANGUAGE => $this->storedCaption('x onmouseover=menuprint() y'))), 'json'), true);

		self::assertStringContainsString('Capz', $menu, 'the menu printed no caption: '.$menu);
		$this->assertPrintsTheCaptionsTitleAndNoHandler('x onmouseover=menuprint() y', $menu);
	}

	/**
	 * @return array the core menus that print a caption from their settings and render with the unit suite's data
	 */
	public function captionedMenus()
	{
		return array(
			'latest news'     => array('news/', 'latestnews_menu', 'caption'),
			'news grid'       => array('news/', 'news_grid_menu', 'caption'),
			'news categories' => array('news/', 'news_categories_menu', 'caption'),
			'news archive'    => array('news/', 'news_archive_menu', 'caption'),
			'navigation'      => array('navigation/', 'navigation_menu', 'caption'),
			'social'          => array('social/', 'xurl_menu', 'caption'),
			'forum posts'     => array('forum/', 'newforumposts_menu', 'caption'),
		);
	}

	public function testTheNewsListPrintsACaptionItIsHandedAsItsAuthorSavedIt()
	{
		$tree = new e_news_tree();
		$tree->loadJoinActive(0, true, array('db_limit' => '0,1'));
		$template = array('start' => '', 'item' => '<p>item</p>', 'end' => '');
		$parms = array('tmpl' => 'news_menu', 'tmpl_key' => 'latest', 'return' => true);

		$list = $tree->render($template, $parms + array('caption' => array(e_LANGUAGE => $this->storedCaption('x onmouseover=menulist() y'))));
		$this->assertPrintsTheCaptionsTitleAndNoHandler('x onmouseover=menulist() y', $list);

		$converted = 'Capz &lt;b&gt; as typed';
		self::assertStringContainsString($converted, $tree->render($template, $parms + array('caption' => $converted)), 'a caption its menu has already converted must print as it was handed over');
	}

	public function testTextForReadersIsStoredAtItsSaversLevel()
	{
		$posted = '<b>Bold</b> <img src=x onerror=menusetting>';
		$parms = $this->savedSettings('e107tests_settings', 'e107tests_settings_menu', array('body' => $posted, 'intro' => array('English' => $posted)));

		$this->assertKeepsHtmlButNoHandler('<b>Bold</b>', $parms['body'], 'a bbarea');
		$this->assertKeepsHtmlButNoHandler('<b>Bold</b>', $parms['intro']['English'], 'a textarea kept per language');
	}

	public function testATextareaInOneLanguageIsStoredAsText()
	{
		self::assertSame('&lt;b&gt;Bold&lt;/b&gt;', $this->savedSettings('e107tests_settings', 'e107tests_settings_menu', array('notes' => '<b>Bold</b>'))['notes'], 'a textarea not kept per language is not text for readers, whoever saves it');
	}

	public function testASettingThatIsNotTextForReadersIsStoredAsText()
	{
		$parms = $this->savedSettings('forum', 'newforumposts_menu', array('characters' => '1', 'postfix' => '<span title="x onmouseover=menupostfix() y">..</span>'));
		self::assertSame('&lt;span title=&quot;x onmouseover=menupostfix() y&quot;&gt;..&lt;/span&gt;', $parms['postfix'], 'a setting that is not text for readers must be stored as text, whoever saves it');
		self::assertSame('1', $parms['characters']);
	}

	public function testChosenCampaignsAreStoredAsTheFormPostsThem()
	{
		$id = $this->place('banner/', 'banner_menu', e107::serialize(array('banner_campaign' => array('A &amp; B')), 'json'));
		$this->withMenuConfigOf('banner', function () use ($id)
		{
			e107::getMenu()->updateParms($id, array('banner_campaign' => array('A &amp; B', 'Tom&#039;s', '<b>x</b>')));
		});

		self::assertSame(array('A &amp; B', 'Tom&#039;s', '&lt;b&gt;x&lt;/b&gt;'), $this->stored($id)['banner_campaign'], 'a campaign must be stored as the banner table holds it, and markup as text');
	}

	public function testFreeTextSettingsAreTakenOnlyWhereTheFormOffersThem()
	{
		$json = e107::serialize(array('caption' => array('English' => 'Latest')), 'json');
		$configured = $this->place('news/', 'latestnews_menu', $json);
		$this->saveFreeText($configured, 'caption=%3Cimg%20src%3Dx%20onerror%3Dmenufree%3E');
		self::assertSame($json, $this->storedRaw($configured), 'a menu with an e_menu.php configuration took free-text settings');

		$legacy = $this->place('comment_menu/', 'comment_menu', '');
		$this->saveFreeText($legacy, 'count=5');
		self::assertSame('count=5', $this->storedRaw($legacy), 'a menu without an e_menu.php configuration must still take free-text settings');
	}

	/**
	 * @param string $role 'script' for a saver who may post script, 'html' for one who may post HTML only, 'text' for one who may post neither
	 * @param int $id
	 * @param array $parms the settings as posted
	 * @return void
	 */
	private function saveAs($role, $id, array $parms)
	{
		$roles = array('script' => array(e_UC_MAINADMIN, e_UC_MAINADMIN), 'html' => array(e_UC_MAINADMIN, e_UC_NOBODY), 'text' => array(e_UC_NOBODY, e_UC_NOBODY));
		$parser = e107::getParser();
		e107::setRegistry('core/e107/singleton/e_parse', new e_parse());

		try
		{
			$this->withPostClasses($roles[$role][0], $roles[$role][1], function () use ($id, $parms)
			{
				e107::getMenu()->updateParms($id, $parms);
			});
		}
		finally
		{
			e107::setRegistry('core/e107/singleton/e_parse', $parser);
		}
	}

	/**
	 * @param string $plugin the plugin whose e_menu.php configuration declares the menu's settings
	 * @param string $name
	 * @param array $parms the settings as posted by a saver who may post HTML
	 * @return array the settings as stored
	 */
	private function savedSettings($plugin, $name, array $parms)
	{
		$id = $this->place($plugin.'/', $name, '');
		$this->withMenuConfigOf($plugin, function () use ($id, $parms)
		{
			$this->saveAs('html', $id, $parms);
		});

		return $this->stored($id);
	}

	/**
	 * @param string $html markup the saver posted, which a saver who may post HTML keeps
	 * @param string $stored what was stored for a saver who may post HTML but not script
	 * @param string $what the setting, for the failure message
	 * @return void
	 */
	private function assertKeepsHtmlButNoHandler($html, $stored, $what)
	{
		self::assertStringContainsString($html, $stored, $what.' must keep the HTML its saver may post');
		self::assertStringNotContainsString('onerror', $stored, $what.' must not keep a handler its saver may not post');
	}

	/**
	 * @param string $title the title of the span in the caption
	 * @return string a caption as a saver who may post HTML but not script has it stored
	 */
	private function storedCaption($title)
	{
		return e107::getParser()->toDBWithoutScript('Capz <span title="'.$title.'">S</span>');
	}

	/**
	 * @param string $title the title of the span in the caption, as its author saved it
	 * @param string $html what the caption was printed in
	 * @return void
	 */
	private function assertPrintsTheCaptionsTitleAndNoHandler($title, $html)
	{
		self::assertSame(array($title), $this->attributesOf($html, '//h2//span/@title'), $html);
		self::assertSame(array(), $this->handlerAttributes($html), 'a handler was printed from the caption: '.$html);
	}

	/**
	 * @param string $plugin a plugin whose e_menu.php configuration {@see e_menu::updateParms()} must read while $save runs
	 * @param callable $save
	 * @return void
	 */
	private function withMenuConfigOf($plugin, $save)
	{
		$list = e107::getPref('e_menu_list');
		e107::getConfig()->set('e_menu_list', array($plugin => $plugin) + (array) $list);

		try
		{
			$save();
		}
		finally
		{
			e107::getConfig()->set('e_menu_list', $list);
		}
	}

	/**
	 * @param string $path
	 * @param string $name
	 * @param string $parms menu_parms as stored
	 * @return int the placed menu's id
	 */
	private function place($path, $name, $parms)
	{
		$db = e107::getDb();
		self::assertNotFalse($db->createQueryBuilder()->insert('menus')->values(array(
			'menu_name'     => $name,
			'menu_location' => 0,
			'menu_order'    => 0,
			'menu_class'    => '0',
			'menu_pages'    => '',
			'menu_path'     => $path,
			'menu_layout'   => '',
			'menu_parms'    => $parms,
		))->execute(), 'the menu was not placed');

		return $this->placed[] = (int) $db->lastInsertId();
	}

	/**
	 * @param int $id
	 * @param string $parms the free-text settings box's value
	 * @return void
	 */
	private function saveFreeText($id, $parms)
	{
		require_once(e_HANDLER.'menumanager_class.php');

		$post = $_POST;
		$_POST = array('menu_id' => (string) $id, 'menu_parms' => $parms, 'mode' => 'parms');

		try
		{
			(new ReflectionClass('e_menuManager'))->newInstanceWithoutConstructor()->menuSaveParameters();
		}
		finally
		{
			$_POST = $post;
		}
	}

	/**
	 * @param int $id
	 * @return string the menu's menu_parms as stored
	 */
	private function storedRaw($id)
	{
		return (string) e107::getDb()->createQueryBuilder()->select('menu_parms')->from('menus')->where('menu_id', $id)->fetchOne();
	}

	/**
	 * @param int $id
	 * @return array the menu's settings as stored
	 */
	private function stored($id)
	{
		return (array) e107::unserialize($this->storedRaw($id));
	}
}

/**
 * A menu configuration declaring one setting of each kind of text {@see e_menu::updateParms()} stores differently.
 */
class e107tests_settings_menu
{
	/**
	 * @param string $menu
	 * @return array
	 */
	public function config($menu)
	{
		return array(
			'body'  => array('type' => 'bbarea'),
			'intro' => array('type' => 'textarea', 'multilan' => true),
			'notes' => array('type' => 'textarea'),
		);
	}
}
