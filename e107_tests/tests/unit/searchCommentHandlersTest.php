<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Covers the comment search handlers named by the search_prefs
 * 'comments_handlers' pref, which is never pruned when a plugin is
 * uninstalled or deleted. Loading a handler that its plugin no longer backs
 * used to fatal on PHP 8, both in admin and on the front-end.
 *
 * @see https://github.com/e107inc/e107/issues/5267
 */
class searchCommentHandlersTest extends \Test\Unit
{
	use \Helper\SearchPage;
	use \Test\ScratchFiles;

	/**
	 * The news handler ships with e107 and stands in for a handler that is
	 * always usable, so a test can tell "the table skipped one row" apart from
	 * "the table never rendered".
	 */
	const SEED_CONTROL_HANDLER = "e107::getConfig('search')->setPref('comments_handlers/news', array('id' => 0, 'class' => '0', 'dir' => 'core')); ";

	/** Marker proving the subprocess got past booting e107. */
	const BOOTED = 'E107-BOOTED';

	/** @var string path of the file holding the stored search_prefs row */
	private $prefBackup;

	/** @var bool whether the subprocess is known to have written that file */
	private $prefSaved = false;

	/** @var string[] the plugin folders {@see searchCommentHandlersTest::fixturePlugin()} wrote */
	private $fixturePlugins = array();

	/**
	 * The admin search page saves search_prefs whenever it finds a handler or
	 * a default to add, so the row is put back after every test.
	 *
	 * Both halves run in their own subprocess. This process is inside a
	 * transaction for the life of the suite, so it cannot see what a
	 * subprocess wrote, and restoring from here would write back a stale
	 * snapshot.
	 */
	protected function _before()
	{
		$this->prefBackup = tempnam(sys_get_temp_dir(), 'e107_search_prefs_');

		$saved = $this->runIsolated(
			"\$stored = e107::getDb()->createQueryBuilder()->select('e107_value')->from('core')->where('e107_name', 'search_prefs')->fetchOne(); " .
			"file_put_contents('" . addslashes($this->prefBackup) . "', (string) \$stored); "
		);

		$this->assertBooted($saved);
		self::assertSame(0, $saved['exit'],
			"The pref row was never saved, so nothing may be restored over it.\n" . $saved['out']);

		$this->prefSaved = true;
	}

	protected function _after()
	{
		try
		{
			if($this->prefSaved)
			{
				$this->runIsolated(
					"\$stored = file_get_contents('" . addslashes($this->prefBackup) . "'); " .
					"\$qb = e107::getDb()->createQueryBuilder(); " .
					"if(\$stored === '') { \$qb->delete('core')->where('e107_name', 'search_prefs')->execute(); } " .
					"else { \$qb->replace('core')->values(array('e107_name' => 'search_prefs', 'e107_value' => \$stored))->execute(); } " .
					"foreach(glob(e_CACHE_CONTENT . 'S_Config_*.cache.php') ?: array() as \$cacheFile) { @unlink(\$cacheFile); } "
				);
			}
		}
		finally
		{
			@unlink($this->prefBackup);

			foreach($this->fixturePlugins as $dir)
			{
				self::removeTree($dir);
			}
		}
	}

	/**
	 * Write a plugin folder holding only the e_search.php given, with {DIR} standing for the folder's name.
	 *
	 * @param string $source
	 * @return string the folder's name
	 */
	private function fixturePlugin($source)
	{
		$dir = 'searchprobe'.uniqid();
		$this->fixturePlugins[] = APP_PATH.'/e107_plugins/'.$dir.'/';
		$this->writeScratchFile(APP_PATH.'/e107_plugins/'.$dir.'/e_search.php', str_replace('{DIR}', $dir, $source));

		return $dir;
	}

	/**
	 * Runs $code in a booted CLI subprocess, buffers flushed and the boot
	 * marker on stderr where the buffers cannot swallow it. Every notice is
	 * reported, because a CLI boot leaves notices out.
	 *
	 * @param string $code PHP to run after class2.php has been loaded
	 * @return array {out: string, exit: int}
	 */
	private function runIsolated($code)
	{
		$php  = "error_reporting(E_ALL); fwrite(STDERR, '" . self::BOOTED . "'); ";
		$php .= $code;
		$php .= "while(ob_get_level() > 0) { @ob_end_flush(); } ";

		list($output, $exitCode) = $this->runInBootedCli($php);

		return array('out' => implode("\n", $output), 'exit' => $exitCode);
	}

	/**
	 * Guard against a silent boot failure being read as "the page rendered and
	 * simply did not contain that row".
	 *
	 * @param array $result as returned by runIsolated()
	 */
	private function assertBooted($result)
	{
		$this->assertStringContainsString(self::BOOTED, $result['out'],
			"The subprocess did not get as far as booting e107, so nothing below can be trusted.\n" . $result['out']);
	}

	/**
	 * Render the admin search page with the given prefs seeded in memory.
	 *
	 * @param string $seed PHP setting up prefs before the page is loaded
	 * @return array {out: string, exit: int}
	 */
	private function renderAdminSearchPage($seed)
	{
		return $this->runIsolated($seed . "require_once('" . addslashes(APP_PATH . '/e107_admin/search.php') . "'); ");
	}

	/**
	 * A pref entry pointing at a plugin that is no longer installed. Core only
	 * auto-loads a plugin's global LAN while it is installed, so requiring the
	 * handler used to hit an undefined constant.
	 */
	public function testAdminSearchPageSurvivesHandlerOfUninstalledPlugin()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getConfig()->removePref('plug_installed/poll'); " .
			"e107::getConfig('search')->setPref('comments_handlers/poll', array('id' => 4, 'class' => '0', 'dir' => 'poll')); "
		);

		$this->assertBooted($result);
		self::assertReadNoUndefinedConstant('\w+', $result['out'],
			"A stale comments_handlers pref must not pull in a language constant the page has not loaded (#5267).\n" . $result['out']);
		$this->assertSame(0, $result['exit'],
			"The admin search page must not fatal on a stale comments_handlers pref (#5267).\n" . $result['out']);
	}

	/**
	 * The handler table is the sole UI for these prefs, so what it lists is
	 * part of the fix: handlers of uninstalled plugins are not configurable
	 * and used to render as untitled rows.
	 */
	public function testAdminSearchPageOmitsHandlerOfUninstalledPlugin()
	{
		$result = $this->renderAdminSearchPage(
			self::SEED_CONTROL_HANDLER .
			"e107::getConfig()->removePref('plug_installed/poll'); " .
			"e107::getConfig('search')->setPref('comments_handlers/poll', array('id' => 4, 'class' => '0', 'dir' => 'poll')); "
		);

		$this->assertBooted($result);
		$this->assertStringContainsString('comments_handlers[news]', $result['out'],
			"The handler table should still render its usable rows.\n" . $result['out']);
		$this->assertStringNotContainsString('comments_handlers[poll]', $result['out'],
			"A handler whose plugin is not installed should not be listed (#5267).\n" . $result['out']);
	}

	/**
	 * The mirror of the test above: the skip must be narrow enough that an
	 * installed plugin keeps its row, titled from its own language file.
	 */
	public function testAdminSearchPageListsHandlerOfInstalledPlugin()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getConfig()->setPref('plug_installed/poll', '1.0'); " .
			"e107::getConfig('search')->setPref('comments_handlers/poll', array('id' => 4, 'class' => '0', 'dir' => 'poll')); "
		);

		$this->assertBooted($result);
		$this->assertStringContainsString('comments_handlers[poll]', $result['out'],
			"An installed plugin's comment handler must still be listed.\n" . $result['out']);
		$this->assertStringContainsString('>Poll<', $result['out'],
			"The handler must be titled from the plugin's own global LAN.\n" . $result['out']);
	}

	/**
	 * User search comes from the user plugin's own row, so the core table has no Users row beside comments.
	 *
	 * @see https://github.com/e107inc/e107/issues/6422
	 */
	public function testAdminSearchPageListsCommentsAsTheOnlyCoreHandler()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getConfig('search')->setPref('core_handlers/users', array('class' => '0', 'order' => '3')); "
		);

		$this->assertBooted($result);
		$this->assertStringNotContainsString('core_handlers[users]', $result['out'],
			"Core registers no users search handler, so there is nothing for that row to configure.\n" . $result['out']);

		$xpath = $this->searchPageXPath($result['out']);
		$rows = $xpath->query("//select[substring(@name, string-length(@name) - 6) = '[order]']")->length;

		$this->assertGreaterThan(0, $rows, "The handler table should render.\n" . $result['out']);
		$this->assertSame($rows, $xpath->query("//select[@name='core_handlers[comments][order]']/option")->length,
			"Each Order dropdown should offer one position per row, whatever stale core_handlers entry the pref still holds.\n" . $result['out']);
	}

	/**
	 * A 0.7-era entry for a plugin whose folder is long gone. There is nothing
	 * to configure, and the row used to render with an empty title.
	 */
	public function testAdminSearchPageOmitsHandlerWithNoFile()
	{
		$result = $this->renderAdminSearchPage(
			self::SEED_CONTROL_HANDLER .
			"e107::getConfig('search')->setPref('comments_handlers/content', array('id' => 5, 'class' => '0', 'dir' => 'content')); "
		);

		$this->assertBooted($result);
		$this->assertStringNotContainsString('comments_handlers[content]', $result['out'],
			"A handler whose file no longer exists should not be listed (#5267).\n" . $result['out']);
		$this->assertSame(0, $result['exit'], $result['out']);
	}

	/**
	 * The entry shipped for the download plugin claims 'core' as its directory
	 * and is named only by its key, so the installation check has to follow
	 * the key rather than the directory.
	 *
	 * @see https://github.com/e107inc/e107/issues/2003
	 */
	public function testAdminSearchPageOmitsCoreEntryOfUninstalledPlugin()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getConfig()->removePref('plug_installed/download'); " .
			"e107::getConfig('search')->setPref('comments_handlers/download', array('id' => 2, 'class' => '0', 'dir' => 'core')); "
		);

		$this->assertBooted($result);
		$this->assertStringNotContainsString('comments_handlers[download]', $result['out'],
			"A core-flagged entry for an uninstalled plugin must stay hidden (#2003).\n" . $result['out']);

		$installed = $this->renderAdminSearchPage(
			"e107::getConfig()->setPref('plug_installed/download', '1.0'); " .
			"e107::getConfig('search')->setPref('comments_handlers/download', array('id' => 2, 'class' => '0', 'dir' => 'core')); "
		);

		$this->assertStringContainsString('comments_handlers[download]', $installed['out'],
			"The same entry must be listed once the plugin is installed.\n" . $installed['out']);
	}

	/**
	 * news, page and user ship with installRequired="false", so their handlers
	 * must survive even when the plug_installed pref has no entry for them.
	 */
	public function testAdminSearchPageKeepsHandlersThatNeedNoInstall()
	{
		$result = $this->renderAdminSearchPage(
			self::SEED_CONTROL_HANDLER .
			"e107::getConfig()->removePref('plug_installed/news'); " .
			"e107::getConfig()->removePref('plug_installed/page'); " .
			"e107::getConfig()->removePref('plug_installed/user'); " .
			"e107::getConfig('search')->setPref('comments_handlers/page', array('id' => 'page', 'class' => '0', 'dir' => 'core')); " .
			"e107::getConfig('search')->setPref('comments_handlers/user', array('id' => 'profile', 'class' => '0', 'dir' => 'core')); "
		);

		$this->assertBooted($result);

		foreach(array('news', 'page', 'user') as $key)
		{
			$this->assertStringContainsString('comments_handlers[' . $key . ']', $result['out'],
				"Handlers that do not require an install must never be hidden.\n" . $result['out']);
		}
	}

	/**
	 * A site that has never saved its search settings has no search_prefs row
	 * at all, and one with no search-capable plugin installed never grows a
	 * plug_handlers key, which used to reach count() with a null.
	 */
	public function testAdminSearchPageSurvivesWithNoStoredSearchPrefs()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getDb()->createQueryBuilder()->delete('core')->where('e107_name', 'search_prefs')->execute(); " .
			"e107::getConfig()->removePref('plug_installed'); " .
			"foreach(glob(e_CACHE_CONTENT . 'S_Config_*.cache.php') ?: array() as \$cacheFile) { @unlink(\$cacheFile); } "
		);

		$this->assertBooted($result);
		$this->assertStringNotContainsString('Fatal error', $result['out'],
			"The admin search page must render before any search pref has been saved (#5267).\n" . $result['out']);
		$this->assertSame(0, $result['exit'], $result['out']);
	}

	/**
	 * An installed plugin's search area that {@see e107::getAddonConfig()} leaves out is not listed, and its e_search.php class is not read as a 0.7 file.
	 */
	public function testAdminSearchPageOmitsAnAreaTheAddonListLeavesOut()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getConfig()->setPref('plug_installed/download', '2.0'); " .
			"\$list = (array) e107::getPref('e_search_list'); unset(\$list['download']); e107::getConfig()->setPref('e_search_list', \$list); " .
			"e107::getConfig('search')->setPref('plug_handlers', array('download' => array('class' => 0, 'pre_title' => 1, 'pre_title_alt' => '', 'chars' => 150, 'results' => 10))); "
		);

		$this->assertBooted($result);
		$this->assertStringContainsString('plug_handlers[news]', $result['out'],
			"The table should still list the areas it can name.\n" . $result['out']);
		$this->assertStringNotContainsString('plug_handlers[download]', $result['out'],
			"An area the addon list leaves out must not be listed untitled.\n" . $result['out']);
		$this->assertStringNotContainsString('search_info', $result['out'],
			"The area must not reach the 0.7 file's \$search_info.\n" . $result['out']);
	}

	/**
	 * An area kept for a plugin that is no longer installed adds no position to the Order dropdowns, which offer one per row the page lists.
	 */
	public function testAdminSearchPageOrdersOnlyTheAreasItLists()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getConfig()->removePref('plug_installed/chatbox_menu'); " .
			"e107::getConfig('search')->setPref('plug_handlers/chatbox_menu', array('class' => 0, 'pre_title' => 1, 'pre_title_alt' => '', 'chars' => 150, 'results' => 10)); "
		);

		$this->assertBooted($result);
		$this->assertStringNotContainsString('plug_handlers[chatbox_menu]', $result['out'],
			"An area whose plugin is not installed should not be listed.\n" . $result['out']);

		$rows = substr_count($result['out'], "[order]'");
		$this->assertGreaterThan(1, $rows, "The table should list comments and the installed plugins' areas.\n" . $result['out']);
		$this->assertSame(1, preg_match("#<select name='plug_handlers\[news\]\[order\]'[^>]*>(.*?)</select>#s", $result['out'], $news),
			"The news area should be listed.\n" . $result['out']);
		$this->assertSame($rows, substr_count($news[1], '<option'),
			"Each Order dropdown should offer one position per listed row.\n" . $result['out']);
	}

	/**
	 * An area whose stored position is above the number of rows keeps it selected, so saving the page does not move the area.
	 */
	public function testAdminSearchPageKeepsAStoredPositionAboveTheRowCount()
	{
		$result = $this->renderAdminSearchPage(
			"e107::getConfig('search')->setPref('plug_handlers/news', array('class' => 0, 'pre_title' => 1, 'pre_title_alt' => '', 'chars' => 150, 'results' => 10, 'order' => 9)); "
		);

		$this->assertBooted($result);
		$this->assertSame(1, preg_match("#<select name='plug_handlers\[news\]\[order\]'[^>]*>(.*?)</select>#s", $result['out'], $news),
			"The news area should be listed.\n" . $result['out']);
		$this->assertStringContainsString("<option value='9' selected='selected'>9</option>", $news[1],
			"The stored position must still be offered and selected.\n" . $result['out']);
	}

	/**
	 * A 0.7-style e_search.php, which names its area through $search_info as it loads, keeps its row.
	 */
	public function testAdminSearchPageListsALegacyArea()
	{
		$dir = $this->fixturePlugin("<?php\n\$search_info[] = array('sfile' => '', 'qtype' => 'Legacy probe area', 'refpage' => '');\n");

		$result = $this->renderAdminSearchPage(
			"e107::getConfig()->setPref('plug_installed/" . $dir . "', '1.0'); " .
			"e107::getConfig('search')->setPref('plug_handlers/" . $dir . "', array('class' => 0, 'pre_title' => 1, 'pre_title_alt' => '', 'chars' => 150, 'results' => 10)); "
		);

		$this->assertBooted($result);
		$this->assertStringContainsString('<td>Legacy probe area</td>', $result['out'],
			"A 0.7 area must keep the title its file gives it.\n" . $result['out']);
		$this->assertStringContainsString('plug_handlers[' . $dir . '][order]', $result['out'],
			"A 0.7 area must keep its row.\n" . $result['out']);
	}

	/**
	 * A plugin whose search config() answers nothing is left out without its class being declared a second time.
	 */
	public function testAdminSearchPageSurvivesAnAreaWhoseConfigIsEmpty()
	{
		$dir = $this->fixturePlugin("<?php\nclass {DIR}_search\n{\n\tpublic function config()\n\t{\n\t\treturn array();\n\t}\n}\n");

		$result = $this->renderAdminSearchPage(
			"e107::getConfig()->setPref('plug_installed/" . $dir . "', '1.0'); " .
			"e107::getConfig()->setPref('e_search_list/" . $dir . "', '" . $dir . "'); " .
			"e107::getConfig('search')->setPref('plug_handlers/" . $dir . "', array('class' => 0, 'pre_title' => 1, 'pre_title_alt' => '', 'chars' => 150, 'results' => 10)); "
		);

		$this->assertBooted($result);
		$this->assertSame(0, $result['exit'], $result['out']);
		$this->assertStringContainsString('plug_handlers[news]', $result['out'],
			"The page must render to the end.\n" . $result['out']);
		$this->assertStringNotContainsString('plug_handlers[' . $dir . ']', $result['out'],
			"An area whose config() answers nothing must not be listed.\n" . $result['out']);
	}

	/**
	 * The front-end advanced search pane had no readability check at all, so a
	 * pref for a deleted plugin fataled the public search page.
	 */
	public function testAdvancedCommentSearchSkipsHandlerWithNoFile()
	{
		$result = $this->runIsolated(
			"e107::coreLan('search'); " .
			"require_once(e_HANDLER . 'userclass_class.php'); " .
			"require_once(e_HANDLER . 'search_class.php'); " .
			"\$search_prefs = array('comments_handlers' => array('content' => array('id' => 5, 'class' => '0', 'dir' => 'content'))); " .
			"require_once(e_HANDLER . 'search/advanced_comment.php'); " .
			"echo 'REACHED-END'; "
		);

		$this->assertBooted($result);
		$this->assertStringContainsString('REACHED-END', $result['out'],
			"The advanced comment search pane must skip handlers it cannot load (#5267).\n" . $result['out']);
		$this->assertSame(0, $result['exit'], $result['out']);
	}

	/**
	 * With every handler filtered out, the comment search used to build
	 * "comment_type IN ()" from an undefined variable.
	 */
	public function testCommentSearchWithNoUsableHandlers()
	{
		$result = $this->runIsolated(
			"e107::coreLan('search'); " .
			"require_once(e_HANDLER . 'userclass_class.php'); " .
			"require_once(e_HANDLER . 'search_class.php'); " .
			"\$tp = e107::getParser(); \$sch = new e_search('example'); \$text = ''; " .
			"\$search_prefs = array('comments_handlers' => array('content' => array('id' => 5, 'class' => '0', 'dir' => 'content'))); " .
			"require_once(e_HANDLER . 'search/search_comment.php'); " .
			"echo 'REACHED-END'; "
		);

		$this->assertBooted($result);
		$this->assertStringContainsString('REACHED-END', $result['out'],
			"A comment search with no usable handlers must return no results rather than fatal (#5267).\n" . $result['out']);
		$this->assertStringNotContainsString('IN ()', $result['out'],
			"An empty handler list must not reach the query builder.\n" . $result['out']);
		$this->assertSame(0, $result['exit'], $result['out']);
	}

	/**
	 * Building the plugin handler scans and parses every plugin folder, which is admin work, so a visitor's search must answer without it.
	 */
	public function testCommentSearchDoesNotBuildThePluginHandler()
	{
		$result = $this->runIsolated(
			"e107::coreLan('search'); " .
			"require_once(e_HANDLER . 'userclass_class.php'); " .
			"require_once(e_HANDLER . 'search_class.php'); " .
			"e107::getConfig()->removePref('plug_installed/download'); " .
			"e107::getConfig()->removePref('plug_installed/poll'); " .
			"\$tp = e107::getParser(); \$sch = new e_search('example'); \$text = ''; " .
			"\$search_prefs = array('comments_handlers' => array(" .
				"'news' => array('id' => 0, 'class' => '0', 'dir' => 'core'), " .
				"'download' => array('id' => 2, 'class' => '0', 'dir' => 'core'), " .
				"'poll' => array('id' => 4, 'class' => '0', 'dir' => 'poll'))); " .
			"echo 'BEFORE=' . (e107::getRegistry('core/e107/singleton/e_plugin') ? 'built' : 'absent') . PHP_EOL; " .
			"require_once(e_HANDLER . 'search/search_comment.php'); " .
			"require_once(e_HANDLER . 'search/advanced_comment.php'); " .
			"echo 'AFTER=' . (e107::getRegistry('core/e107/singleton/e_plugin') ? 'built' : 'absent') . PHP_EOL; "
		);

		$this->assertBooted($result);
		$this->assertStringContainsString('BEFORE=absent', $result['out'],
			"Something built the plugin handler before the search ran, so this case proves nothing.\n" . $result['out']);
		$this->assertStringContainsString('AFTER=absent', $result['out'],
			"The comments search built the plugin handler.\n" . $result['out']);
		$this->assertSame(0, $result['exit'], $result['out']);
	}

	/**
	 * Defence in depth: the handler is also required directly by
	 * e107plugin::manage_search(), where no page has loaded the plugin's LAN.
	 */
	public function testPollHandlerLoadsItsOwnLanguage()
	{
		$result = $this->runIsolated(
			"e107::getConfig()->removePref('plug_installed/poll'); " .
			"require_once(e_PLUGIN . 'poll/search/search_comments.php'); " .
			"echo 'TITLE=' . \$comments_title; "
		);

		$this->assertBooted($result);
		self::assertReadNoUndefinedConstant('\w+', $result['out'],
			"poll/search/search_comments.php must load its own global LAN (#5267).\n" . $result['out']);
		$this->assertStringContainsString('TITLE=Poll', $result['out'],
			"The handler must still be titled when the plugin is not installed.\n" . $result['out']);
		$this->assertSame(0, $result['exit'], $result['out']);
	}

	/**
	 * Every handler assembles its own detail line, and {DETAILS} renders it verbatim.
	 *
	 * @see https://github.com/e107inc/e107/issues/6298
	 */
	public function testHandlerDetailsSeparateLabelAuthorAndDate()
	{
		e107::coreLan('search');
		$GLOBALS['con'] = e107::getDate();

		$row = array(
			'comment_datestamp' => 1674995700,
			'comment_author' => '1.e107help',
			'comment_comment' => 'A comment',
			'comment_item_id' => 1,
			'news_title' => 'A news item',
			'page_id' => 1,
			'page_title' => 'A page',
			'user_name' => 'e107help',
			'download_id' => 1,
			'download_name' => 'A download',
			'poll_id' => 1,
			'poll_title' => 'A poll',
		);

		$handlers = array(
			'com_search_0' => e_HANDLER . 'search/comments_news.php',
			'com_search_page' => e_HANDLER . 'search/comments_page.php',
			'com_search_profile' => e_HANDLER . 'search/comments_user.php',
			'com_search_2' => e_HANDLER . 'search/comments_download.php',
			'com_search_4' => e_PLUGIN . 'poll/search/search_comments.php',
		);

		foreach($handlers as $function => $path)
		{
			require_once($path);
			$res = call_user_func($function, $row);

			$this->assertStringStartsWith(LAN_SEARCH_7 . ' ', $res['detail'],
				$path . ' must put a space between the label and the author.');
			$this->assertStringContainsString(' ' . LAN_SEARCH_8 . ' ', $res['detail'],
				$path . ' must space the date label away from the author and the date.');
		}
	}
}
