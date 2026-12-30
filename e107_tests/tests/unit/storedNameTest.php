<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A display name prints as text on pages, in menus and in administrators' forms, and an ordinary one prints as it did.
 */
class storedNameTest extends \Test\Unit
{
	use \Test\ForumRows;
	use \Test\MemberRows;
	use \Test\InstalledPlugins;

	const LOGIN = 'storednametest';

	const PLAIN = 'Jo O&#039;Brien &amp; Zoë';

	/** @var string[] table => the column that holds 'storedNameTest' in the rows a test planted */
	private $planted = array();

	/** @var callable */
	private $restoreLocale;

	/** @var callable */
	private $restorePrefs;

	/**
	 * escapeshellarg() drops the letters outside ASCII from a child's code under PHP 5.6 unless the locale is a UTF-8 one.
	 */
	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$this->restoreLocale = $this->withLocale(LC_CTYPE, array('C.UTF-8', 'C.utf8', 'en_US.UTF-8'));
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);

		if($this->restoreLocale)
		{
			call_user_func($this->restoreLocale);
		}

		foreach($this->planted as $table => $key)
		{
			e107::getDb()->delete($table, $key." = 'storedNameTest'");
		}

		$this->planted = array();
		$this->dropForumRows();
		$this->dropMemberRows();
		$this->uninstallInstalledPlugins();
	}

	/**
	 * @dataProvider partsThatNameTheReader
	 * @param string $php prints the part
	 */
	public function testAPartOfAPageNamesItsReaderAsText($php)
	{
		$this->assertNamedAsText(function ($name) use ($php)
		{
			return $this->outputOfBootedCli($php, self::BUFFERED, array('USERNAME' => $name, 'ADMINNAME' => $name));
		});
	}

	/**
	 * @return array
	 */
	public function partsThatNameTheReader()
	{
		return array(
			'the login menu\'s caption'          => array("include(e_PLUGIN.'login_menu/login_menu.php'); "),
			'the sign-in menu'                   => array("require_once(e_PLUGIN.'signin/signin_shortcodes.php'); \$sc = new plugin_signin_signin_shortcodes; echo \$sc->sc_signin_username(array('username' => 1)); "),
			'the login line of an old theme'     => array("e107::coreLan('login'); e107::plugLan('login_menu', null); echo e107::getParser()->parseTemplate('{CUSTOM=login}', true); "),
			'the bootstrap3 theme\'s user menu'  => array("e107::getThemeConfig()->setPref('usernav_placement', 'top'); require_once(e_THEME.'bootstrap3/theme_shortcodes.php'); \$sc = new theme_shortcodes; echo \$sc->sc_bootstrap_usernav(array('username' => 1, 'placement' => 'top')); "),
			'the voux theme\'s user menu'        => array("e107::getThemeConfig()->setPref('usernav_placement', 'bottom'); eval('?>'.str_replace('class theme_shortcodes', 'class voux_shortcodes', file_get_contents(e_THEME.'voux/theme_shortcodes.php'))); \$sc = new voux_shortcodes; echo \$sc->sc_bootstrap_usernav(array('placement' => 'bottom')); "),
			'the greeting above the forums'      => array("require_once(e_PLUGIN.'forum/forum_class.php'); \$sc = e107::getScBatch('forum', true); echo \$sc->sc_info(); "),
			'the line of an administrator'       => array("e107::includeLan(e_LANGUAGEDIR.'English/admin/lan_admin.php'); echo e107::getScBatch('admin')->sc_admin_logged(); "),
			'a news item in a template of old'   => array("\$sc = e107::getScBatch('news'); \$sc->setScVar('news_item', array('news_id' => 1, 'news_title' => 'title', 'news_body' => 'body', 'news_category' => 1, 'news_render_type' => 0, 'news_author' => 1)); echo \$sc->sc_admincaption().\$sc->sc_adminbody(); "),
			'the preview of a poll'              => array("e107::plugLan('poll', null); require_once(e_PLUGIN.'poll/poll_class.php'); \$sc = new poll_shortcodes; \$sc->pollType = 'preview'; \$sc->setVars(array('poll_admin_id' => 1, 'user_name' => '')); echo \$sc->sc_author(); "),
		);
	}

	/**
	 * @dataProvider pagesThatNameTheReader
	 * @param string $script
	 * @param string $query
	 * @param int $times how often the page names its reader, the administrators' menu included
	 * @param string $seed
	 * @param array $constants
	 */
	public function testAPageNamesItsReaderAsText($script, $query, $times, $seed = '', array $constants = array())
	{
		$this->assertNamedAsText(function ($name) use ($script, $query, $seed, $constants)
		{
			return $this->openAdminPage($script, $query, '0', $seed, $constants + array('USERNAME' => $name, 'ADMINNAME' => $name));
		}, $times);
	}

	/**
	 * @return array
	 */
	public function pagesThatNameTheReader()
	{
		$pages = array(
			'the form for another site'    => array('e107_admin/db.php', 'mode=multisite', 4, '', array('e_DEVELOPER' => true)),
			'the change of a password'     => array('e107_admin/updateadmin.php', '', 5),
			'the page that mails a friend' => array('email.php', 'news.1', 1, "e107::includeLan(e_LANGUAGEDIR.'English/lan_email.php'); ", array('e_ADMIN_AREA' => false, 'e_QUERY' => 'news.1')),
		);

		foreach(array('infopanel', 'flexpanel', 'categories', 'classis', 'combo', 'compact', 'tabbed') as $style)
		{
			$pages['the dashboard '.$style] = array('e107_admin/admin.php', '', 3, "e107::getConfig()->set('adminstyle', '".$style."'); ");
		}

		return $pages;
	}

	public function testThePreviewOfAForumPostNamesItsWriterAsText()
	{
		$this->haveForumTables();
		$forum = $this->haveForum('stored name test forum', $this->haveForum('stored name test category'));

		$this->assertNamedAsText(function ($name) use ($forum)
		{
			$seed = "e107::getConfig()->setPref('plug_installed/forum', '2.1'); \$_POST = array('fpreview' => 1, 'subject' => 'subject', 'post' => 'post', 'poll_title' => ''); ";

			return $this->openAdminPage('e107_plugins/forum/forum_post.php', 'f=nt&id='.$forum, '0', $seed, array('e_ADMIN_AREA' => false, 'e_QUERY' => 'f=nt&id='.$forum, 'BOOTSTRAP' => false, 'USERNAME' => $name));
		});
	}

	/**
	 * @dataProvider partsThatNameAMember
	 * @param string $php prints the part, with the member's id in $id
	 */
	public function testAPartOfAPageNamesAMemberAsText($php)
	{
		$this->assertNamedAsText(function ($name) use ($php)
		{
			$id = $this->haveMemberNamed($name, self::LOGIN, time() + 86400);

			return $this->outputOfBootedCli('$id = '.$id.'; '.$php, self::BUFFERED);
		});
	}

	/**
	 * @return array
	 */
	public function partsThatNameAMember()
	{
		$row = '$row = e107::user($id); $sc->setVars($row); ';
		$list = "require_once(e_PLUGIN.'list_new/list_class.php'); \$rc = new listclass(); \$rc->mode = 'recent_page'; ".
			"\$rc->settings = array('caption' => '', 'open' => 1, 'icon' => '', 'amount' => 5, 'author' => 1, 'category' => 1, 'date' => 1); ".
			"\$rc->list_pref = array('recent_page_char_heading' => '', 'recent_page_datestyle' => '%d', 'recent_page_datestyletoday' => '%H', 'recent_page_icon_use' => 0, 'recent_page_icon_default' => 0); ";

		return array(
			'the news archive'                 => array("\$sc = e107::getScBatch('news_archive'); ".$row.'echo $sc->sc_archive_author(); '),
			'the login name on a profile'      => array("\$sc = e107::getScBatch('user'); \$sc->setVars(array('user_loginname' => e107::user(\$id)['user_name'])); echo \$sc->sc_user_loginname(); "),
			'the author of a poll'             => array("e107::plugLan('poll', null); require_once(e_PLUGIN.'poll/poll_class.php'); \$sc = new poll_shortcodes; ".$row.'echo $sc->sc_author(); '),
			'a custom field that holds a member' => array("\$fields = e107::getCustomFields()->loadConfig(array('who' => array('title' => 'who', 'type' => 'user'))); \$fields->loadData(array('who' => \$id)); echo \$fields->getFieldValue('who'); "),
			'the newest members'               => array($list."require_once(e_PLUGIN.'list_new/section/list_members.php'); \$section = new list_members(\$rc); \$data = \$section->getListData(); echo implode(' ', array_column(\$data['records'], 'heading')); "),
			'the form for a person\'s rights'  => array("defined('SEP') || define('SEP', ' / '); e107::coreLan('administrator', true); \$rows = e107::getDb()->retrieve('user', '*', 'user_id = '.\$id); e107::getUserPerms()->edit_administrator(\$rows); "),
			'the notice while trying another\'s rights' => array("e107::getDb()->update('user', \"user_admin = 1, user_perms = '4' WHERE user_id = \".\$id); e107::getUser()->setData(e107::user(1))->emulateAs(\$id); echo e107::getScBatch('admin')->sc_admin_perm_emulation(); "),
		);
	}

	/**
	 * @dataProvider namesToCut
	 * @param string $name
	 * @param string $printed
	 */
	public function testANewMembersNameIsCutAsItIsStored($name, $printed)
	{
		$id = $this->haveMemberNamed($name, self::LOGIN, time() + 86400);
		$list = "require_once(e_PLUGIN.'list_new/list_class.php'); \$rc = new listclass(); \$rc->mode = 'new_menu'; ".
			"\$rc->settings = array('caption' => '', 'open' => 1, 'icon' => '', 'amount' => 5, 'author' => 1, 'category' => 1, 'date' => 1); ".
			"\$rc->list_pref = array('new_menu_char_heading' => 20, 'new_menu_char_postfix' => '...', 'new_menu_datestyle' => '%d', 'new_menu_datestyletoday' => '%H', 'new_menu_icon_use' => 0, 'new_menu_icon_default' => 0); ";
		$headings = $this->outputOfBootedCli($list."require_once(e_PLUGIN.'list_new/section/list_members.php'); \$section = new list_members(\$rc); \$data = \$section->getListData(); echo implode(' ', array_column(\$data['records'], 'heading')); ", self::BUFFERED);

		self::assertStringContainsString('>'.$printed.'</a>', $headings, 'member '.$id);
	}

	/**
	 * @return array
	 */
	public function namesToCut()
	{
		return array(
			'in an ampersand'   => array('Maria Christina &amp; Co', 'Maria Christina &amp...'),
			'in an apostrophe'  => array('Christopher Jo O&#039;Brien', 'Christopher Jo O&#03...'),
			'in a tag'          => array('Christopher <b>Jo</b>', 'Christopher &lt;b&gt;Jo&lt;/b...'),
			'a whole raw name'  => array('Christopher "Bo" Li', 'Christopher &quot;Bo&quot; Li'),
			'a raw apostrophe'  => array("Christopher J. O'Neil", 'Christopher J. O&#039;Nei...'),
			'a raw ampersand'   => array('Bernard & Francoise L', 'Bernard & Francoise ...'),
			'short enough'      => array('Jo O&#039;Brien', 'Jo O&#039;Brien'),
		);
	}

	public function testTheListOfAdministratorsNamesThemAsText()
	{
		$this->assertNamedAsText(function ($name)
		{
			e107::getDb()->update('user', "user_admin = 1, user_perms = '4' WHERE user_id = ".$this->haveMemberNamed($name, self::LOGIN));

			$page = $this->openAdminPage('e107_admin/administrator.php', '');
			self::assertGreaterThan(0, preg_match_all("#<td><a href='[^']*'>(.*?)</a></td>#s", $page, $names), $page);

			return implode("\n", $names[1]);
		});
	}

	public function testTheContactFormOffersItsPeopleAsText()
	{
		$this->assertNamedAsText(function ($name)
		{
			foreach(array($name, 'second') as $i => $person)
			{
				e107::getDb()->update('user', "user_admin = 1, user_perms = '0' WHERE user_id = ".$this->haveMemberNamed($person, self::LOGIN.$i));
			}

			return $this->outputOfBootedCli("e107::getConfig()->set('sitecontacts', e_UC_ADMIN); e107::coreLan('contact'); echo e107::getScBatch('contact')->sc_contact_person(); ", self::BUFFERED);
		});
	}

	public function testAListsFilterOffersMembersAsText()
	{
		$this->assertNamedAsText(function ($name)
		{
			$this->plant('core_media', 'media_url', array('media_type' => 'image/png', 'media_name' => 'storedNameTest', 'media_author' => $this->haveMemberNamed($name, self::LOGIN), 'media_category' => 'news', 'media_datestamp' => 1, 'media_usedby' => '', 'media_tags' => ''));

			return $this->openAdminPage('e107_admin/image.php', 'mode=main&action=list');
		});
	}

	public function testTheNewestNewsNamesItsAuthorsAsText()
	{
		$this->assertNamedAsText(function ($name)
		{
			$this->plant('news', 'news_title', \Test\Rows::publishedNews('storedNameTest', array('news_datestamp' => time() + 31536000, 'news_author' => $this->haveMemberNamed($name, self::LOGIN))));

			return $this->section("e_PLUGIN.'list_new/section/list_news.php'", 'list_news', 'author');
		});
	}

	public function testASubmittedNewsItemNamesItsWriterAsText()
	{
		$this->assertNamedAsText(array($this, 'submittedBody'));

		self::assertStringContainsString('Jo "Bo" O\'Brien & Zoë', $this->submittedBody('Jo "Bo" O\'Brien & Zoë'));
	}

	/**
	 * @param string $name
	 * @return string what the editor holds when an item sent in by $name is opened
	 */
	public function submittedBody($name)
	{
		$id = $this->plant('submitnews', 'submitnews_title', \Test\Rows::submittedNews(array('submitnews_name' => $name)));
		$page = $this->openAdminPage('e107_admin/newspost.php', 'mode=main&action=create&sub='.$id);

		self::assertSame(1, preg_match("#<textarea[^>]*name='news_body'[^>]*>(.*?)</textarea>#s", $page, $body), $page);

		return html_entity_decode($body[1], ENT_QUOTES, 'UTF-8');
	}

	public function testDownloadsNameTheirAuthorsAsText()
	{
		$this->installPluginFor('download', 'download');

		$this->assertNamedAsText(function ($name)
		{
			$row = array('download_id' => 1, 'download_name' => 'n', 'download_author' => $name, 'download_datestamp' => 1, 'download_category_id' => 1, 'download_category_name' => 'c', 'download_description' => '');
			$php = '$row = '.var_export($row, true)."; \$sc = e107::getScBatch('download', true); \$sc->setVars(\$row); e107::coreLan('search'); e107::includeLan(e_PLUGIN.'download/languages/English/English_front.php'); ".
				"echo \$sc->sc_download_list_author().\$sc->sc_download_view_author(); require_once(e_PLUGIN.'download/e_search.php'); \$search = new download_search; \$found = \$search->compile(\$row); echo \$found['detail']; ";

			return $this->outputOfBootedCli($php, self::BUFFERED);
		}, 3);
	}

	public function testTheNewestDownloadsNameTheirAuthorsAsText()
	{
		$this->installPluginFor('download', 'download');

		$this->assertNamedAsText(function ($name)
		{
			$category = $this->plant('download_category', 'download_category_name', \Test\Rows::downloadCategory(array('download_category_sef' => 'storednametest')));
			$this->plant('download', 'download_name', \Test\Rows::download(array('download_author' => $name, 'download_category' => $category, 'download_datestamp' => time() + 31536000)));

			return $this->section("e_PLUGIN.'download/e_list.php'", 'list_download', 'author');
		});
	}

	public function testOldPollsNameTheirAuthorsAsText()
	{
		$this->installPluginFor('poll', 'polls');

		$this->assertNamedAsText(function ($name)
		{
			$poll = array('poll_end_datestamp' => 2, 'poll_title' => 'storedNameTest', 'poll_options' => 'a'.chr(1).'b'.chr(1), 'poll_votes' => '0'.chr(1).'0'.chr(1), 'poll_type' => 1);
			$id = $this->plant('polls', 'poll_ip', $poll + array('poll_datestamp' => 1, 'poll_admin_id' => $this->haveMemberNamed($name, self::LOGIN)));
			e107::getDb()->insert('polls', $poll + array('poll_datestamp' => time(), 'poll_ip' => 'storedNameTest'));
			$script = "require('".addslashes(APP_PATH.'/e107_plugins/poll/oldpolls.php')."'); ";

			return $this->outputOfBootedCli($script, self::BUFFERED, array('e_QUERY' => '')).$this->outputOfBootedCli($script, self::BUFFERED, array('e_QUERY' => (string) $id));
		}, 2);
	}

	public function testTheMembersReadingAForumAreNamedAsText()
	{
		$this->assertNamedAsText(function ($name)
		{
			return $this->outputOfBootedCli("global \$listuserson; \$listuserson = array(".var_export('7.'.$name, true)." => 'forum'); echo e107::getScBatch('forum', true)->sc_userlist(); ", self::BUFFERED);
		});
	}

	/**
	 * @dataProvider commentPages
	 * @param string $action
	 */
	public function testThePageOfAProfilesCommentsIsTitledAsText($action)
	{
		$this->assertNamedAsText(function ($name) use ($action)
		{
			$id = $this->haveMemberNamed($name, self::LOGIN);
			$query = $action.'.user.'.$id.($action === 'reply' ? '.'.$id : '');
			$php = "e107::getConfig()->set('profile_comments', 1)->set('nested_comments', 1)->set('memberlist_access', 0); require('".addslashes(APP_PATH.'/comment.php')."'); echo '<<'.\$subject.'>>'; ";

			$page = $this->outputOfBootedCli($php, self::BUFFERED, array('e_QUERY' => $query));
			self::assertSame(1, preg_match('/<<(.*)>>/s', $page, $subject), $page);

			return $subject[1];
		});
	}

	/**
	 * @return array
	 */
	public function commentPages()
	{
		return array('a comment' => array('comment'), 'a reply' => array('reply'));
	}

	/**
	 * Asserts that the markup of {@see \Test\MemberRows::storedName()} prints as text, and that an ordinary name prints as it is stored.
	 *
	 * @param callable $print gives the HTML printed about the name it is handed
	 * @param int $times how often the name is printed, at least
	 */
	private function assertNamedAsText(callable $print, $times = 1)
	{
		$html = $print(self::storedName());

		self::assertDoesNotMatchRegularExpression('/<name-x/i', $html);
		self::assertGreaterThanOrEqual($times, preg_match_all('/&lt;name-x(?:&gt;|>)as stored&lt;\/name-x(?:&gt;|>)(?:&#039;|\') data-name-x=/i', $html), $html);

		$plain = $print(self::PLAIN);

		self::assertGreaterThanOrEqual($times, substr_count($plain, 'Jo O&#039;Brien &amp; Zoë') + substr_count($plain, 'Jo O\'Brien &amp; Zoë'), $plain);
		self::assertStringNotContainsString('&amp;amp;', $plain);
		self::assertStringNotContainsString('&amp;#039;', $plain);
	}

	/**
	 * @param string $file PHP expression for the section's file
	 * @param string $class
	 * @param string $field
	 * @return string that field of every record in the section
	 */
	private function section($file, $class, $field)
	{
		$settings = array('caption' => '', 'open' => 1, 'icon' => '', 'amount' => 5, 'author' => 1, 'category' => 1, 'date' => 1);
		$prefs = array('recent_page_char_heading' => '', 'recent_page_datestyle' => '%d', 'recent_page_datestyletoday' => '%H', 'recent_page_icon_use' => 0, 'recent_page_icon_default' => 0);

		return $this->outputOfBootedCli("require_once(e_PLUGIN.'list_new/list_class.php'); \$rc = new listclass(); \$rc->mode = 'recent_page'; \$rc->settings = ".var_export($settings, true).'; $rc->list_pref = '.var_export($prefs, true).'; '.
			'require_once('.$file.'); $section = new '.$class.'($rc); $data = $section->getListData(); echo implode(\' \', array_column($data[\'records\'], \''.$field.'\')); ', self::BUFFERED);
	}

	/**
	 * Plants a row in place of any this test has already planted in the table.
	 *
	 * @param string $table
	 * @param string $key the column that marks the row
	 * @param array $row the other columns
	 * @return int the row's id
	 */
	private function plant($table, $key, array $row)
	{
		$this->planted[$table] = $key;
		e107::getDb()->delete($table, $key." = 'storedNameTest'");
		$id = (int) e107::getDb()->insert($table, array($key => 'storedNameTest') + $row);
		self::assertNotEmpty($id, 'the row was not stored: '.e107::getDb()->getLastErrorText());

		return $id;
	}
}
