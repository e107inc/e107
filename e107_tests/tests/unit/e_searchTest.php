<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2026 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_searchTest extends \Codeception\Test\Unit
	{
		use \Test\BootedCli;
		use \Helper\SearchPage;

		/** @var array */
		private $installedBefore;

		/** @var bool */
		private $multibyteBefore;

		/** @var array */
		private $globalsBefore;

		/** @var string */
		private $probeTable = 'search_highlight_probe';

		/** @var bool */
		private $probeBuilt = false;

		/** @var int the member the probe's first row is credited to, where an addon keeps an author's id */
		private $probeAuthor = 0;

		/** @var bool whether a case has put the news item below into the database */
		private $newsSeeded = false;

		/** Matched by the seeded news item alone, and long enough to clear the minimum query length. */
		const SEARCH_QUERY = 'zorblattonium';

		const NEWS_TITLE = 'Zorblattonium supplies';

		/** The seeded title as the renderer emits it, with the matched keyword marked up. */
		const HIGHLIGHTED_TITLE = '<mark>Zorblattonium</mark> supplies';

		const CATEGORY_NAME = 'Rare metals';

		const CUSTOM_PREFIX = 'From the archive:';

		/** The server's error number for a FULLTEXT index its storage engine cannot carry. */
		const ER_TABLE_CANT_HANDLE_FT = 1214;

		protected function _before()
		{
			require_once(e_HANDLER . 'search_class.php');

			// Kept in memory only: nothing here is saved, and _after puts the
			// original list back before any other test can read it.
			$this->installedBefore = e107::getConfig()->get('plug_installed');
			$this->multibyteBefore = e107::getParser()->ustrlen('é') === 1;
			$this->globalsBefore = array();

			foreach($this->searchGlobals() as $name)
			{
				$this->globalsBefore[$name] = isset($GLOBALS[$name]) ? $GLOBALS[$name] : null;
			}
		}

		protected function _after()
		{
			e107::getConfig()->set('plug_installed', $this->installedBefore);
			e107::getParser()->setMultibyte($this->multibyteBefore);

			foreach($this->globalsBefore as $name => $value)
			{
				if(is_null($value))
				{
					unset($GLOBALS[$name]);
					continue;
				}

				$GLOBALS[$name] = $value;
			}

			if($this->probeAuthor)
			{
				e107::getDb()->delete('user', 'user_id = '.$this->probeAuthor);
				$this->probeAuthor = 0;
			}

			if($this->probeBuilt)
			{
				e107::getDb()->gen('DROP TABLE IF EXISTS `#' . $this->probeTable . '`');
				$this->probeBuilt = false;
			}

			if($this->newsSeeded)
			{
				$this->outputOfBootedCli(self::removeNewsItem());
			}
		}

		/**
		 * The page-scope globals {@see e_search::parsesearch()} reads instead of taking arguments.
		 */
		private function searchGlobals()
		{
			return array('query', 'search_prefs', 'pre_title', 'pre_title_alt', 'search_chars', 'search_res',
				'result_flag');
		}

		/**
		 * Three rows of known text, indexed per column because MATCH() needs an index over exactly its own column list.
		 * The second carries only what an unescaped metacharacter would reach; the third holds NULL in a weighted column, as p.page_fields does on an upgraded site.
		 * The first also carries the author columns the chatbox and blank addons filter on, holding a name with a hash in it.
		 * Skips the test where $engine cannot carry a FULLTEXT index, as InnoDB cannot on the mysql:5.5 that CI also runs.
		 */
		private function buildProbe($engine = 'MyISAM')
		{
			$sql = e107::getDb();
			$sql->gen('DROP TABLE IF EXISTS `#' . $this->probeTable . '`');
			$this->probeBuilt = true;
			$created = $sql->gen('CREATE TABLE `#' . $this->probeTable . '` ('
				. 'probe_id INT NOT NULL, probe_title VARCHAR(255) NOT NULL, probe_summary TEXT NULL,'
				. " cb_nick VARCHAR(100) NOT NULL DEFAULT '', cb_blocked TINYINT NOT NULL DEFAULT 0, blank_author INT NOT NULL DEFAULT 0,"
				. ' FULLTEXT KEY probe_title (probe_title), FULLTEXT KEY probe_summary (probe_summary)'
				. ') ENGINE=' . $engine);

			if($created === false && (int) $sql->getLastErrorNumber() === self::ER_TABLE_CANT_HANDLE_FT)
			{
				$this->markTestSkipped('This server cannot build a FULLTEXT index on ' . $engine . '.');
			}

			self::assertNotFalse($created, 'The probe table has to be created.');

			$sql->gen('INSERT INTO `#' . $this->probeTable . '` (probe_id, probe_title, probe_summary, cb_nick, blank_author) VALUES'
				. " (1, 'Release wibble#wobble notes for wibble- builds',"
				. " 'Upgrade notes for wibble.wobble and for wibbleXwobble. See #wobble on its own."
				. " Filed as wobble(12) by O&#039;Brien.', '0.foo #bar', " . $this->probeAuthor . '),'
				. " (2, 'Second entry, about wibbleXwobble', 'No dot and no bracket anywhere in this one.', '', 0),"
				. " (3, 'Third entry, about wibbleZwobble', NULL, '', 0)");
		}

		/**
		 * Searches the probe rows the way a search handler does, returning the rendered result list.
		 * $where and $order stand in for what a handler's own where() and order declare, and $relevance renders each row's score.
		 */
		private function searchProbe($searchQuery, $mysqlSort, $boundary, $where = '', $order = array(), $relevance = 0, $engine = 'MyISAM')
		{
			global $query, $search_prefs, $pre_title, $search_chars, $search_res, $result_flag;

			e107::coreLan('search');
			$this->buildProbe($engine);

			$query = $searchQuery;
			$search_prefs = array('mysql_sort' => $mysqlSort, 'boundary' => $boundary,
				'php_limit' => 10, 'relevance' => $relevance);
			$pre_title = 0;
			$search_chars = 200;
			$search_res = 10;
			$result_flag = 0;

			$search = new e_search($searchQuery);
			$ps = $search->parsesearch($this->probeTable, 'probe_id, probe_title, probe_summary',
				array('probe_title', 'probe_summary'), array(1.2, 0.6), array($this, 'searchProbeResult'),
				'nothing found', $where, $order);

			return $ps['text'];
		}

		/**
		 * Stands in for a plugin's search compile function; {@see e_search::parsesearch()} calls it per row.
		 */
		public function searchProbeResult($row)
		{
			return array(
				'link'         => 'index.php',
				'pre_title'    => '',
				'title'        => $row['probe_title'],
				'summary'      => (string) $row['probe_summary'],
				'detail'       => '',
				'pre_summary'  => '',
				'post_summary' => '',
				'omit_result'  => false,
			);
		}

		/**
		 * The scaffold plugin authors copy has to search columns its own table has.
		 */
		public function testTheBlankPluginSearchesColumnsItsTableDeclares()
		{
			e107::coreLan('search');
			require_once(e_HANDLER.'db_verify_class.php');
			require_once(e_PLUGIN.'_blank/e_search.php');

			$dbv = new db_verify();
			$file = $dbv->getSqlFileTables(file_get_contents(e_PLUGIN.'_blank/_blank_sql.php'));
			$declared = array_keys($dbv->getFields($file['data'][0]."\n"));

			$addon = new _blank_search('');
			$config = $addon->config();
			$where = $addon->where(array('time' => 60, 'on' => 'new', 'author' => '1')).$addon->where(array('author' => 'Somebody'));
			preg_match_all('/\bblank_\w+/', $where, $filtered);

			$used = array_merge($config['return_fields'], array_keys($config['search_fields']), array_keys($config['order']), $filtered[0]);

			self::assertSame(array('blank_date', 'blank_author', 'blank_author'), $filtered[0]);
			self::assertSame(array(), array_values(array_diff($used, $declared)));
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6311
		 */
		public function testHighlightingKeepsAResultMatchedByAKeywordThatIsNotAPattern()
		{
			self::assertStringContainsString('<mark>wibble#wobble</mark>',
				$this->searchProbe('wibble#wobble', 0, 0),
				'A keyword carrying the pattern delimiter must be highlighted, not blanked.');
		}

		/**
		 * The deprecated table-marker rewrite reaches any #word that follows whitespace anywhere in the statement, string literals included.
		 *
		 * @see https://github.com/e107inc/e107/issues/6478
		 */
		public function testMysqlSortSearchFindsAKeywordHoldingAHash()
		{
			self::assertStringContainsString('<mark>See #wobble</mark>',
				$this->searchProbe('"See #wobble"', 1, 1),
				'A hash following a space has to reach the server as the visitor typed it, not as a table name.');
		}

		/**
		 * The probe rows a MySQL-sorted search of an InnoDB probe returned, named by each title's first word.
		 *
		 * @return string[]
		 */
		private function innoDbProbeRowsFound($searchQuery)
		{
			$text = $this->searchProbe($searchQuery, 1, 0, '', array(), 0, 'InnoDB');

			return array_values(array_filter(array('Release', 'Second', 'Third'), function ($firstWord) use ($text)
			{
				return strpos($text, $firstWord) !== false;
			}));
		}

		/**
		 * The first probe row holds wibbleXwobble only, the second both words, the third entry only.
		 *
		 * @see https://github.com/e107inc/e107/issues/6678
		 */
		public function testMysqlSortSearchOnInnoDbKeepsAnItemLackingTheSecondWord()
		{
			self::assertSame(array('Release', 'Second', 'Third'), $this->innoDbProbeRowsFound('wibbleXwobble entry'),
				'Neither of two plain keywords is required, so a row holding either one is a match.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6678
		 */
		public function testMysqlSortSearchOnInnoDbHonoursPlusAndMinus()
		{
			self::assertSame(array('Release'), $this->innoDbProbeRowsFound('+wibbleXwobble -entry'),
				'A required keyword beside an excluded one finds the row with the first and without the second.');
			self::assertSame(array('Release'), $this->innoDbProbeRowsFound('wibbleXwobble -entry'),
				'An excluded keyword after a plain one finds the row without it.');
			self::assertSame(array('Second'), $this->innoDbProbeRowsFound('+wibbleXwobble +entry'),
				'Two required keywords find the row holding both.');
		}

		/**
		 * On InnoDB this search scores the probe's second row below zero.
		 *
		 * @see https://github.com/e107inc/e107/issues/6678
		 */
		public function testMysqlSortSearchOnInnoDbKeepsARowATildeKeywordRatesLower()
		{
			self::assertSame(array('Release', 'Second'), $this->innoDbProbeRowsFound('wibbleXwobble ~entry'),
				'A ~ keyword rates a row lower without excluding it.');
		}

		/**
		 * The shipped default: MySQL sorting, and the word boundary the admin panel writes.
		 *
		 * @see https://github.com/e107inc/e107/issues/6311
		 */
		public function testHighlightingKeepsAResultWithWordBoundariesOn()
		{
			self::assertStringContainsString('<mark>wibble#wobble</mark>',
				$this->searchProbe('wibble#wobble', 1, 1),
				'A word boundary must not cost the highlight of a keyword that ends in punctuation.');
		}

		/**
		 * A keyword whose edge is not a word character is the case a word boundary cannot assert beside.
		 *
		 * @see https://github.com/e107inc/e107/issues/6311
		 */
		public function testHighlightingKeepsAKeywordThatEndsOnPunctuation()
		{
			self::assertStringContainsString('<mark>wibble-</mark>',
				$this->searchProbe('wibble-', 1, 1),
				'A word boundary asks about the neighbouring character, not about the keyword.');
		}

		/**
		 * The other edge, where the neighbour is the word character and the keyword's own edge is not.
		 *
		 * @see https://github.com/e107inc/e107/issues/6311
		 */
		public function testHighlightingKeepsAKeywordThatStartsOnPunctuation()
		{
			$text = $this->searchProbe('#wobble', 1, 1);

			self::assertStringContainsString('wibble<mark>#wobble</mark>', $text,
				'A keyword that starts on punctuation is marked where it follows a word character.');
			self::assertStringContainsString('See <mark>#wobble</mark>', $text,
				'The same keyword standing on its own is marked as well.');
		}

		/**
		 * A wildcard runs the mark to the end of the word, whatever the keyword's own last character is.
		 *
		 * @see https://github.com/e107inc/e107/issues/6311
		 */
		public function testHighlightingExtendsAWildcardToTheEndOfTheWord()
		{
			self::assertStringContainsString('<mark>wibble</mark>', $this->searchProbe('wibb*', 1, 1),
				'A wildcard keyword marks the whole of the word it matched.');
			self::assertStringContainsString('<mark>wibble#wobble</mark>', $this->searchProbe('wibble#*', 1, 1),
				'A keyword ending on punctuation keeps its wildcard.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6311
		 */
		public function testHighlightingMarksOnlyTheKeywordItself()
		{
			$text = $this->searchProbe('wibble.wobble', 0, 0);

			self::assertStringContainsString('<mark>wibble.wobble</mark>', $text,
				'The keyword the reader typed is what gets marked.');
			self::assertStringNotContainsString('<mark>wibbleXwobble</mark>', $text,
				'A dot in the keyword matches a dot, not any character.');
		}

		public function testGetCommentHandlerPath()
		{
			self::assertSame(e_HANDLER . 'search/comments_news.php',
				e_search::getCommentHandlerPath('news', array('id' => 0, 'dir' => 'core', 'class' => '0')));

			self::assertSame(e_PLUGIN . 'poll/search/search_comments.php',
				e_search::getCommentHandlerPath('poll', array('id' => 4, 'dir' => 'poll', 'class' => '0')));

			// A malformed entry with no directory is treated as a core handler,
			// which is what the pref writers have always assumed.
			self::assertSame(e_HANDLER . 'search/comments_page.php',
				e_search::getCommentHandlerPath('page', array('id' => 'page', 'class' => '0')));
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/5267
		 */
		public function testIsCommentHandlerAvailableFollowsPluginDirectory()
		{
			$handler = array('id' => 4, 'dir' => 'poll', 'class' => '0');

			e107::getConfig()->removePref('plug_installed/poll');
			self::assertFalse(e_search::isCommentHandlerAvailable('poll', $handler),
				'A handler in an uninstalled plugin is not usable.');

			e107::getConfig()->setPref('plug_installed/poll', '1.0');
			self::assertTrue(e_search::isCommentHandlerAvailable('poll', $handler),
				'A handler in an installed plugin is usable.');
		}

		/**
		 * The entry e107 ships for the download plugin claims 'core' as its
		 * directory, so the plugin it belongs to is named by the key alone.
		 *
		 * @see https://github.com/e107inc/e107/issues/2003
		 */
		public function testIsCommentHandlerAvailableFollowsKeyForCoreEntries()
		{
			$handler = array('id' => 2, 'dir' => 'core', 'class' => '0');

			e107::getConfig()->removePref('plug_installed/download');
			self::assertFalse(e_search::isCommentHandlerAvailable('download', $handler),
				'A core-flagged handler provided by an uninstalled plugin is not usable.');

			e107::getConfig()->setPref('plug_installed/download', '1.0');
			self::assertTrue(e_search::isCommentHandlerAvailable('download', $handler),
				'A core-flagged handler provided by an installed plugin is usable.');
		}

		/**
		 * news, page and user declare installRequired="false", so their
		 * handlers must never depend on the plug_installed pref.
		 */
		public function testIsCommentHandlerAvailableKeepsHandlersThatNeedNoInstall()
		{
			foreach(array('news', 'page', 'user') as $key)
			{
				e107::getConfig()->removePref('plug_installed/' . $key);

				self::assertTrue(e_search::isCommentHandlerAvailable($key, array('dir' => 'core', 'class' => '0')),
					$key . ' does not require installation, so its handler must stay available.');
			}
		}

		/**
		 * The shipped download entry names core's own handler file, so a deleted plugin folder is the only sign that nothing backs it.
		 */
		public function testIsCommentHandlerAvailableRefusesAPluginWhoseFolderIsGone()
		{
			self::assertFalse(is_dir(e_PLUGIN . 'content'), 'The 0.7-era content plugin should not be on disk.');

			e107::getConfig()->setPref('plug_installed/content', '1.0');

			self::assertFalse(e_search::isCommentHandlerAvailable('content', array('id' => 5, 'dir' => 'content', 'class' => '0')),
				'A handler whose plugin folder is gone is not usable, even while the plugin is still listed as installed.');
			self::assertFalse(e_search::isCommentHandlerAvailable('content', array('id' => 5, 'dir' => 'core', 'class' => '0')),
				'A core-flagged handler whose plugin folder is gone is not usable either.');
		}

		/**
		 * A plugin without a plugin.xml declares nothing, so it counts as needing installation.
		 */
		public function testIsCommentHandlerAvailableRequiresALegacyPluginToBeInstalled()
		{
			$handler = array('id' => 9, 'dir' => 'newforumposts_main', 'class' => '0');

			self::assertFalse(is_readable(e_PLUGIN . 'newforumposts_main/plugin.xml'), 'newforumposts_main should still ship a plugin.php alone.');

			e107::getConfig()->removePref('plug_installed/newforumposts_main');
			self::assertFalse(e_search::isCommentHandlerAvailable('newforumposts_main', $handler));

			e107::getConfig()->setPref('plug_installed/newforumposts_main', '1.0');
			self::assertTrue(e_search::isCommentHandlerAvailable('newforumposts_main', $handler));
		}

		/**
		 * An uninstalled plugin counts only when its plugin.xml names it and does not ask to be installed.
		 */
		public function testIsCommentHandlerAvailableReadsAnUninstalledPluginsOwnDeclaration()
		{
			$folder = 'e107_tests_comment_handler_plugin';
			$handler = array('id' => 'e107_tests', 'dir' => $folder, 'class' => '0');
			$declarations = array(
				'<e107Plugin name="Fixture" installRequired="false"></e107Plugin>' => true,
				'<e107Plugin name="Fixture"></e107Plugin>' => true,
				'<e107Plugin name="Fixture" installRequired="true"></e107Plugin>' => false,
				'<e107Plugin><name>Fixture</name></e107Plugin>' => false,
				'<e107Plugin name="Fixture"' => false,
			);

			e107::getConfig()->removePref('plug_installed/' . $folder);

			foreach($declarations as $xml => $available)
			{
				$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/' . $folder . '/plugin.xml', $xml);

				self::assertSame($available, e_search::isCommentHandlerAvailable($folder, $handler), $xml);
			}
		}

		public function testIsCommentHandlerAvailableToleratesMalformedEntries()
		{
			self::assertTrue(e_search::isCommentHandlerAvailable('news', array()),
				'A handler with no directory falls back to core.');
			self::assertTrue(e_search::isCommentHandlerAvailable('', array('dir' => '')),
				'A handler with nothing to check must not be silently dropped.');
		}

		/**
		 * The crop sizes its window against the text it is about to cut, so an offset left behind by the title or by an earlier row cannot move it.
		 *
		 * @see https://github.com/e107inc/e107/issues/6318
		 */
		public function testCropWithoutKeywordMatchIgnoresTheOffsetFromAnotherField()
		{
			$GLOBALS['search_chars'] = 60;
			$text = str_repeat('lorem ipsum dolor sit amet ', 8);

			$search = new e_search();
			$search->text = $text;
			$search->query = 'zebra';
			$search->pos = 120;

			$search->parsesearch_crop();

			self::assertSame(substr($text, 0, 60) . '...', $search->text,
				'A summary the keyword never matched crops from its start.');
		}

		/**
		 * An empty keyword, which the search box makes out of a bare '+', leaves the crop with nothing to centre on.
		 *
		 * @see https://github.com/e107inc/e107/issues/6318
		 */
		public function testCropTreatsAnEmptyKeywordAsNoMatch()
		{
			$GLOBALS['search_chars'] = 60;
			$text = str_repeat('lorem ipsum dolor sit amet ', 8);

			$search = new e_search();
			$search->text = $text;
			$search->query = '';
			$search->pos = 120;

			$search->parsesearch_crop();

			self::assertSame(substr($text, 0, 60) . '...', $search->text,
				'An empty keyword crops the summary from its start.');
		}

		/**
		 * The limit counts characters, so a short summary in a multibyte language is not cut and does not get the ellipsis that says it was.
		 *
		 * @see https://github.com/e107inc/e107/issues/6318
		 */
		public function testCropLeavesAShortMultibyteSummaryWhole()
		{
			$GLOBALS['search_chars'] = 60;
			e107::getParser()->setMultibyte(true);
			$text = str_repeat('привет ', 8);

			$search = new e_search();
			$search->text = $text;
			$search->query = 'zebra';
			$search->pos = 0;

			$search->parsesearch_crop();

			self::assertSame($text, $search->text,
				'56 characters in 104 bytes is under a 60 character limit.');
		}

		/**
		 * A keyword longer than two thirds of the limit cannot be centred, so the window starts at the first character and does not pretend otherwise.
		 *
		 * @see https://github.com/e107inc/e107/issues/6318
		 */
		public function testCropOmitsTheLeadingEllipsisWhenTheWindowStartsAtTheHead()
		{
			$GLOBALS['search_chars'] = 60;
			$text = str_repeat('a', 15) . str_repeat('b', 45) . str_repeat('c', 105);

			$search = new e_search();
			$search->text = $text;
			$search->query = str_repeat('b', 45);
			$search->pos = 15;

			$search->parsesearch_crop();

			self::assertSame(substr($text, 0, 60) . '...', $search->text,
				'A window that starts at the first character keeps the text before it.');
		}

		/**
		 * A crop that measures its own offset still centres the window on a keyword the text does carry.
		 *
		 * @see https://github.com/e107inc/e107/issues/6318
		 */
		public function testCropCentresTheWindowOnTheKeywordItFinds()
		{
			$GLOBALS['search_chars'] = 60;
			$text = str_repeat('lorem ipsum ', 8) . 'needle' . str_repeat(' dolor sit', 8);

			$search = new e_search();
			$search->text = $text;
			$search->query = 'needle';
			$search->pos = 0;

			$search->parsesearch_crop();

			self::assertSame('...' . substr($text, 76, 60) . '...', $search->text,
				'A keyword the summary carries keeps its window.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6299
		 */
		public function testExcerptTextDropsBbcodePayloads()
		{
			$excerpt = $this->toExcerptText(
				"Those are examples: [img]{e_MEDIA_IMAGE}2023-01/e107_dashboard_2_.png[/img]\n"
				. "[img]{e_MEDIA_IMAGE}2023-01/e107_dashboard_3_.png[/img] And admin panel");

			self::assertSame('Those are examples: And admin panel', $excerpt,
				'The image payload, the path constant and the line break all go.');
		}

		/**
		 * Plenty of bbcodes carry a payload in the opening tag, not only the nine {@see e_parse::isBBcode()} knows.
		 */
		public function testExcerptTextDropsPayloadsOfEveryBbcode()
		{
			self::assertSame('See click here please',
				$this->toExcerptText('See [url=https://example.com/p?token=abc123]click here[/url] please'));

			self::assertSame('Watch this now',
				$this->toExcerptText('Watch this [youtube]dQw4w9WgXcQ[/youtube] now'));

			self::assertSame('He said something quoted earlier',
				$this->toExcerptText('He said [quote]something quoted[/quote] earlier'));
		}

		/**
		 * A field cut to a byte count, as the faqs handler does, can end inside a bbcode.
		 */
		public function testExcerptTextOnAFieldCutMidBbcode()
		{
			self::assertSame('See click he',
				$this->toExcerptText('See [url=https://example.com/p?token=abc123]click he'),
				'The tag word and the parameter it carried both go, as they did before this change.');

			self::assertSame('Those are examples: {e_MEDIA_IMAGE}2023-01/e107_dashboard_2_.png',
				$this->toExcerptText('Those are examples: [img]{e_MEDIA_IMAGE}2023-01/e107_dashboard_2_.png'),
				'What the parser cannot render it cannot absorb, so the payload of a cut tag survives here as it did before. The cut is the defect, not the cleanup.');
		}

		public function testExcerptTextLeavesOutAHideBlockBehindAnIframe()
		{
			$excerpt = $this->toExcerptText('a <iframe src="/b">c <d</iframe> [hide]x9k[/hide] <iframe src="/e"></iframe>');

			self::assertStringStartsWith('a ', $excerpt);
			self::assertStringNotContainsString('x9k', $excerpt);
		}

		public function testExcerptTextKeepsTheAuthorsLineBreaksAsSpaces()
		{
			self::assertSame('He said something quoted earlier today',
				$this->toExcerptText("He said\n[quote]something quoted[/quote]\nearlier today"),
				'A block on its own line keeps the words either side of it apart.');

			self::assertSame('First para. Second para.',
				$this->toExcerptText("<p>First para.</p>\n<p>Second para.</p>"));

			self::assertSame('A B', $this->toExcerptText('A<BR>B'),
				'A line break written in capitals is still a line break.');
		}

		public function testExcerptTextAddsNoSpaceOfItsOwn()
		{
			self::assertSame('see this, ok', $this->toExcerptText('see <a href="/a">this</a>, ok'),
				'Punctuation after a link stays against the word it follows.');

			self::assertSame('unbelievable stuff', $this->toExcerptText('un[b]believ[/b]able stuff'),
				'Emphasis inside a word does not split it.');

			self::assertSame('這是粗體字', $this->toExcerptText('這是<b>粗體</b>字'),
				'A script that does not space its words keeps its shape.');
		}

		public function testExcerptTextLeavesTagRemovalToStripTags()
		{
			self::assertSame('a b', $this->toExcerptText('a<br title="x>y">b'),
				'A quoted attribute holding a bare angle bracket leaves nothing of the tag behind.');
		}

		public function testExcerptTextKeepsProseEmoticonsAndBrackets()
		{
			self::assertSame('This is bold and this is a heading',
				$this->toExcerptText('This is [b]bold[/b] and this is a [h]heading[/h]'));

			self::assertSame('Plain prose is left alone.',
				$this->toExcerptText('Plain prose is left alone.'));

			self::assertSame('Smile :) now', $this->toExcerptText('Smile :) now'),
				'An emoticon is text an excerpt can show; its image is not.');

			self::assertSame('See [Fig. 2] for details', $this->toExcerptText('See [Fig. 2] for details'),
				'Bracketed prose that no bbcode could be keeps its brackets, where the old cleanup deleted it.');

			self::assertSame('As shown in and', $this->toExcerptText('As shown in [1] and [2]'),
				'A bracketed word on its own is shaped exactly like a tag, so it goes, as it did before.');
		}

		/**
		 * {@see e_parse::toHTML()} renders markup rather than removing it, and leaves an unterminated tag alone.
		 */
		public function testExcerptTextStripsWhatTheParserLeavesBehind()
		{
			self::assertSame('Broken', $this->toExcerptText('Broken <img src=x onerror=alert(1)'));

			self::assertSame('Before after', $this->toExcerptText('Before <script>alert(1)</script> after'));
		}

		public function testExcerptTextEncodesAnAmpersandForTheResultsPage()
		{
			self::assertSame('Fish &amp; Chips', $this->toExcerptText('Fish & Chips'));
		}

		private function toExcerptText($text)
		{
			$method = new ReflectionMethod('e_search', 'toExcerptText');
			$method->setAccessible(true);

			return $method->invoke(new e_search(''), $text);
		}

		/**
		 * page_search declares its own constructor and does not chain to this one,
		 * so the keyword arrays have to stand without it.
		 *
		 * @see https://github.com/e107inc/e107/issues/6359
		 */
		public function testKeywordArraysStandWithoutTheConstructor()
		{
			$property = new ReflectionProperty('e_search', 'keywords');
			$property->setAccessible(true);
			$reflection = new ReflectionClass('e_search');

			self::assertSame(
				array('split' => array(), 'wildcard' => array(), 'boolean' => array(),
					'match' => array(), 'exact' => array()),
				$property->getValue($reflection->newInstanceWithoutConstructor()),
				'A search area whose own constructor does not chain still has every keyword array.'
			);
		}

		/**
		 * A bracket the reader typed is text. As a pattern it is a group, and a group
		 * matches something else entirely.
		 *
		 * @see https://github.com/e107inc/e107/issues/6313
		 */
		public function testPhpSortSearchFindsAKeywordCarryingARegexpMetacharacter()
		{
			self::assertStringContainsString('Release wibble', $this->searchProbe('wobble(12)', 0, 0),
				'A keyword is text to search for, not a pattern for the server to compile.');
		}

		/**
		 * The reported shape: a pattern the engine refuses is refused whole, so every row of the
		 * searched area goes with it and the visitor is told nothing was found.
		 *
		 * @see https://github.com/e107inc/e107/issues/6313
		 */
		public function testPhpSortSearchFindsAKeywordTheEngineWouldRefuse()
		{
			e107::getDb('search')->resetLastError();
			$text = $this->searchProbe('wobble(', 0, 0);

			self::assertStringContainsString('Release wibble', $text,
				'An unbalanced bracket is text to look for, not a pattern to compile.');
			self::assertSame('', e107::getDb('search')->getLastErrorText(),
				'A keyword the engine cannot compile must not take the statement down with it.');
		}

		/**
		 * The half that is invisible rather than empty: a metacharacter raises no error
		 * and quietly widens the search.
		 *
		 * @see https://github.com/e107inc/e107/issues/6313
		 */
		public function testPhpSortSearchDoesNotLetAMetacharacterMatchAnything()
		{
			$text = $this->searchProbe('wibble.wobble', 0, 0);

			self::assertStringContainsString('Release wibble', $text,
				'The row holding the literal text still matches.');
			self::assertStringNotContainsString('Second entry', $text,
				'A dot the reader typed matches a dot, not any character.');
			self::assertSame('nothing found', $this->searchProbe('zzzzabsent|builds', 0, 0),
				'A bar the reader typed is text, not a choice between two keywords.');
		}

		/**
		 * Green without the quoting too: what this one guards is the order, that the keyword is
		 * quoted after toDB() has written it, because the columns hold what toDB() wrote.
		 *
		 * @see https://github.com/e107inc/e107/issues/6313
		 */
		public function testPhpSortSearchFindsAKeywordCarryingAnApostrophe()
		{
			self::assertStringContainsString('Release wibble', $this->searchProbe("O'Brien", 0, 0),
				'An apostrophe in the search box still matches the text it was stored as.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6359
		 */
		public function testPhpSortSearchWithNothingLeftToAskAsksNothing()
		{
			e107::getDb('search')->resetLastError();

			self::assertSame('nothing found', $this->searchProbe('the and', 0, 0),
				'A query of nothing but stopwords finds nothing.');
			self::assertSame('', e107::getDb('search')->getLastErrorText(),
				'With no keywords left there is no statement to send, so there is no error to raise.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6359
		 */
		public function testPhpSortSearchExcludesAMinusKeyword()
		{
			self::assertStringContainsString('Release wibble', $this->searchProbe('builds -zzzzabsent', 0, 0),
				'Excluding a word no row holds leaves the rest of the query alone.');
			self::assertSame('nothing found', $this->searchProbe('builds -wibble', 0, 0),
				'Excluding a word the row holds drops the row.');
		}

		/**
		 * @return array[] the plugin folder of a search addon that splices the advanced Author box into the statement
		 */
		public function authorFilteringAddons()
		{
			return array(
				'chatbox' => array('chatbox_menu'),
				'blank'   => array('_blank'),
			);
		}

		/**
		 * @dataProvider authorFilteringAddons
		 * @see https://github.com/e107inc/e107/issues/6560
		 */
		public function testAnAuthorHoldingAHashReachesTheServerAsTyped($plugin)
		{
			$this->probeAuthor = (int) e107::getDb()->insert('user', array(
				'user_name'      => 'foo #bar',
				'user_loginname' => 'probe_author',
				'user_email'     => 'probe_author@example.com',
				'user_password'  => '',
				'user_ban'       => 0,
				'user_join'      => 1262304000,
				'user_class'     => '',
				'user_perms'     => '',
				'user_prefs'     => '',
				'user_realm'     => '',
				'user_xup'       => '',
			));
			self::assertGreaterThan(0, $this->probeAuthor);

			$where = $this->searchAddon($plugin)->where(array('author' => 'foo #bar'));

			self::assertStringContainsString('Release wibble#wobble', $this->searchProbe('builds', 0, 1, $where),
				'An author with a hash in it is matched as typed, not rewritten into the table prefix.');
		}

		/**
		 * @dataProvider authorFilteringAddons
		 * @see https://github.com/e107inc/e107/issues/6560
		 */
		public function testAnAuthorHoldingABacktickBesideAHashStillLetsTheSearchRun($plugin)
		{
			$where = $this->searchAddon($plugin)->where(array('author' => '`#x'));
			e107::getDb('search')->resetLastError();

			self::assertSame('nothing found', $this->searchProbe('builds', 0, 1, $where),
				'No row has that author, so the search finds nothing.');
			self::assertSame('', e107::getDb('search')->getLastErrorText(),
				'A backtick beside a hash in the Author box must not leave the statement\'s own table marker unrewritten.');
		}

		/**
		 * @return array[] a search area, and the advanced filters a visitor sends to it as lists rather than text
		 */
		public function advancedFiltersSentAsLists()
		{
			return array(
				'chatbox author'  => array('chatbox_menu', array('author' => array('x'))),
				'blank author'    => array('_blank', array('author' => array('x'))),
				'download author' => array('download', array('author' => array('x'))),
				'forum author'    => array('forum', array('author' => array('x'))),
				'comments author' => array('comments', array('author' => array('x'))),
				'comments type'   => array('comments', array('adv' => 1, 'type' => array('x'))),
			);
		}

		/**
		 * @dataProvider advancedFiltersSentAsLists
		 * @see https://github.com/e107inc/e107/issues/6560
		 */
		public function testAnAdvancedFilterSentAsAListStillGetsTheVisitorAPage($area, array $filters)
		{
			$html = $this->renderSearchPage($area, '', array('q' => 'welcome', 'r' => 0) + $filters);
			e107::coreLan('search');

			self::assertStringContainsString(LAN_198, $html, 'A filter sent as name[]= is a malformed request, not a reason to end the page: the area still answers.');
		}

		/**
		 * The operator shapes decide how the keyword groups are joined, which is where a
		 * reworked clause would silently return different rows.
		 *
		 * @see https://github.com/e107inc/e107/issues/6313
		 */
		public function testPhpSortSearchJoinsKeywordGroupsAsItAlwaysHas()
		{
			self::assertStringContainsString('Release wibble', $this->searchProbe('builds notes', 0, 0),
				'Two keywords the row holds match it.');
			self::assertStringContainsString('Release wibble', $this->searchProbe('builds zzzzabsent', 0, 0),
				'A second keyword widens the search rather than narrowing it.');
			self::assertSame('nothing found', $this->searchProbe('+builds +zzzzabsent', 0, 0),
				'Two required keywords both have to match.');
			self::assertStringContainsString('Release wibble', $this->searchProbe('+builds zzzzabsent', 0, 0),
				'A required keyword ends the clause, so an ordinary keyword after it is not asked for.');
		}

		/**
		 * What a search handler declares around the keywords: its own WHERE fragment,
		 * which ends in AND, and its own ordering.
		 *
		 * @see https://github.com/e107inc/e107/issues/6313
		 */
		public function testPhpSortSearchKeepsTheHandlersOwnWhereAndOrder()
		{
			self::assertStringContainsString('Release wibble',
				$this->searchProbe('builds', 0, 0, 'probe_id = 1 AND ', array('probe_id' => 'DESC')),
				'A handler fragment that keeps the row leaves it found.');
			self::assertSame('nothing found',
				$this->searchProbe('builds', 0, 0, 'probe_id = 2 AND ', array('probe_id' => 'DESC')),
				'A handler fragment that excludes the row is still applied.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6330
		 */
		public function testWordBoundarySearchAsksForAPatternEveryServerAccepts()
		{
			e107::getDb('search')->resetLastError();
			$this->searchProbe('builds', 0, 1);
			$emitted = e107::getDb('search')->getLastQuery();

			self::assertSame('', e107::getDb('search')->getLastErrorText(),
				'A pattern the server refuses costs every row, not just the boundary.');
			self::assertStringContainsString('REGEXP', $emitted,
				'The PHP sort method is the branch that sends a pattern to the server.');
			self::assertStringNotContainsString('[[:<:]]', $emitted,
				'MySQL 8.0.4 dropped the word markers and refuses the whole pattern.');
			self::assertStringNotContainsString('[[:>:]]', $emitted,
				'MySQL 8.0.4 dropped the word markers and refuses the whole pattern.');
		}

		/**
		 * The row itself has to come back, which is the half the highlighter cannot answer for.
		 *
		 * @see https://github.com/e107inc/e107/issues/6330
		 */
		public function testWordBoundarySearchFindsAKeywordThatEndsOnPunctuation()
		{
			self::assertStringContainsString('<mark>wibble-</mark>', $this->searchProbe('wibble-', 0, 1),
				'A word boundary asks about the neighbouring character, not about the keyword.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6357
		 */
		public function testSearchDropsAKeywordThatIsOnlyAnOperator()
		{
			self::assertSame('nothing found', $this->searchProbe('+ zzzzabsent', 0, 1),
				'A stray operator must not become an empty keyword that every row satisfies.');

			$text = $this->searchProbe('+ builds', 0, 1);

			self::assertStringContainsString('<mark>builds</mark>', $text,
				'Dropping the operator leaves the rest of the query to be searched.');
			self::assertStringNotContainsString('Second entry', $text,
				'The rows that come back are the ones holding the word, not every row an empty keyword reaches.');
		}

		/**
		 * What the replacement must go on meaning; the markers answer alike here, so only the MySQL 8 leg reds on a revert.
		 *
		 * @see https://github.com/e107inc/e107/issues/6330
		 */
		public function testWordBoundarySearchStillMatchesWholeWordsOnly()
		{
			self::assertStringContainsString('<mark>builds</mark>', $this->searchProbe('builds', 0, 1),
				'A whole word is still found with the boundary preference on.');
			self::assertSame('nothing found', $this->searchProbe('build', 0, 1),
				'A fragment of a longer word is still refused with the boundary preference on.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6327
		 */
		public function testTheCustomPrefixIsRenderedBeforeTheTitle()
		{
			$page = $this->renderNewsResults(2, self::CUSTOM_PREFIX);

			self::assertSame(self::CUSTOM_PREFIX . ' ' . self::HIGHLIGHTED_TITLE, self::headingOf($page),
				"A handler set to its own prefix text renders that text, then one space, then the title.\n" . $page);
			self::assertStringNotContainsString('pre_title_output', $page,
				"The prefix a handler renders must never be left undefined.\n" . $page);
		}

		public function testAnEmptyCustomPrefixLeavesTheTitleAlone()
		{
			$page = $this->renderNewsResults(2, '');

			self::assertSame(self::HIGHLIGHTED_TITLE, self::headingOf($page),
				"An empty prefix text puts nothing before the title, not even a space.\n" . $page);
		}

		public function testTheHandlerSuppliesItsOwnPrefixAndSeparator()
		{
			$page = $this->renderNewsResults(1, self::CUSTOM_PREFIX);

			self::assertSame(self::CATEGORY_NAME . ' | ' . self::HIGHLIGHTED_TITLE, self::headingOf($page),
				"The news handler's own prefix is the category name and the separator it carries with it.\n" . $page);
		}

		public function testADisabledPrefixRendersTheTitleOnly()
		{
			$page = $this->renderNewsResults(0, self::CUSTOM_PREFIX);

			self::assertSame(self::HIGHLIGHTED_TITLE, self::headingOf($page),
				"A disabled prefix renders neither the handler's own text nor the site's.\n" . $page);
		}

		/**
		 * Renders the search page for the news handler, over a news item seeded in the child.
		 *
		 * Word boundaries stay off so that the one regular expression path runs the same on MySQL 5.7 and 8.
		 *
		 * @param int $preTitle the pre_title pref: 0 none, 1 the handler's own, 2 the text in $preTitleAlt
		 * @param string $preTitleAlt the pre_title_alt pref
		 * @return string the page
		 */
		private function renderNewsResults($preTitle, $preTitleAlt)
		{
			$seed = self::seedNewsItem();
			$seed .= "e107::getConfig('search')->setPref('mysql_sort', 0); ";
			$seed .= "e107::getConfig('search')->setPref('boundary', 0); ";

			$this->newsSeeded = true;

			return $this->renderSearchPage('news', $seed, array('q' => self::SEARCH_QUERY, 'r' => 0), array('pre_title' => (int) $preTitle, 'pre_title_alt' => $preTitleAlt));
		}

		/**
		 * PHP that seeds one categorised news item, which only {@see e_searchTest::removeNewsItem()} takes out again.
		 *
		 * @return string
		 */
		private static function seedNewsItem()
		{
			$category = "'" . self::CATEGORY_NAME . "'";

			$php = "\$category = e107::getDb()->insert('news_category', array('category_name' => " . $category
				. ", 'category_meta_description' => '')); ";
			$php .= \Test\NewsSeed::php(self::NEWS_TITLE, '$category');

			return $php;
		}

		/**
		 * PHP that takes the seeded news item back out, run from here because a subprocess killed on its timeout cleans nothing up.
		 *
		 * @return string
		 */
		private static function removeNewsItem()
		{
			$php = "\$gone = e107::getDb()->delete('news', \"news_title = '" . self::NEWS_TITLE
				. "'\") !== false; ";
			$php .= "\$gone = e107::getDb()->delete('news_category', \"category_name = '" . self::CATEGORY_NAME
				. "'\") !== false && \$gone; ";
			$php .= "if(!\$gone) { echo 'The seeded news item outlived the case that put it there.'; exit(1); } ";

			return $php;
		}

		/**
		 * The text of the first result's link, which is the prefix and the title.
		 *
		 * @param string $html the rendered page
		 * @return string
		 */
		private static function headingOf($html)
		{
			$found = preg_match("~<h4><a class='title visit' href='[^']*'>(.*?)</a></h4>~s", $html, $matches);

			return $found ? $matches[1] : '';
		}

		const FIXTURE_DATESTAMP = 1600000000;

		/**
		 * The only result keys {@see e_search::parsesearch()} renders; a key outside this set reaches no page.
		 *
		 * @return array
		 */
		private static function renderedResultKeys()
		{
			return array('omit_result', 'pre_title', 'title', 'link', 'pre_summary', 'summary', 'detail', 'post_summary');
		}

		/**
		 * One fabricated row per addon covered here, keyed by plugin directory.
		 *
		 * @return array
		 */
		private function searchAddonRows()
		{
			$datestamp = self::FIXTURE_DATESTAMP;

			return array(
				'download' => array(
					'download_id' => 1,
					'download_sef' => 'a-download',
					'download_name' => 'A download',
					'download_url' => 'a-download.zip',
					'download_author' => 'Ahsanul',
					'download_author_website' => '',
					'download_description' => 'A description',
					'download_class' => 0,
					'download_category' => 1,
					'download_category_id' => 1,
					'download_category_sef' => 'a-category',
					'download_category_name' => 'A category',
					'download_category_class' => 0,
					'download_datestamp' => $datestamp,
				),
				'faqs' => array(
					'faq_id' => 1,
					'faq_info_id' => 1,
					'faq_info_title' => 'A category',
					'faq_info_sef' => 'a-category',
					'faq_info_class' => 0,
					'faq_question' => 'A question',
					'faq_answer' => 'An answer',
					'faq_tags' => 'a tag',
					'faq_datestamp' => $datestamp,
				),
				'forum' => array(
					'thread_id' => 1,
					'thread_name' => 'A thread',
					'thread_datestamp' => $datestamp,
					'thread_user' => 1,
					'thread_forum_id' => 1,
					'forum_id' => 1,
					'forum_sef' => 'a-forum',
					'forum_name' => 'A forum',
					'forum_class' => 0,
					'user_id' => 1,
					'user_name' => 'Ahsanul',
					'post_id' => 1,
					'post_entry' => 'A post',
				),
				'news' => array(
					'news_id' => 1,
					'news_sef' => 'a-news-item',
					'news_title' => 'A news item',
					'news_body' => 'A news body',
					'news_extended' => '',
					'news_summary' => 'A news summary',
					'news_meta_keywords' => 'a keyword',
					'news_meta_description' => 'A meta description',
					'news_allow_comments' => 0,
					'news_category' => 1,
					'category_name' => 'A category',
					'news_datestamp' => $datestamp,
				),
				'page' => array(
					'page_id' => 1,
					'page_sef' => 'a-page',
					'page_title' => 'A page',
					'page_text' => 'A page body',
					'page_metadscr' => 'A meta description',
					'page_metakeys' => 'a keyword',
					'page_fields' => '',
					'page_chapter' => 0,
					'menu_image' => '',
					'page_datestamp' => $datestamp,
				),
			);
		}

		/**
		 * Instantiates an addon the way search.php does, by naming its class after its directory.
		 *
		 * @param string $plugin
		 * @return e_search
		 */
		private function searchAddon($plugin)
		{
			e107::plugLan($plugin, 'global', true);
			require_once(e_PLUGIN.$plugin.'/e_search.php');

			$className = $plugin.'_search';
			$addon = new $className();
			$addon->setParams(array());

			return $addon;
		}

		/**
		 * Compiles one result through an addon.
		 *
		 * @param string $plugin
		 * @param array $row
		 * @return array
		 */
		private function compileSearchAddon($plugin, $row)
		{
			$addon = $this->searchAddon($plugin);

			return $addon->compile($row);
		}

		/**
		 * The column names an addon's own query selects, as they reach its compile().
		 *
		 * @param string $plugin
		 * @return array
		 */
		private function searchAddonColumns($plugin)
		{
			$config = $this->searchAddon($plugin)->config();

			return $this->searchAddonColumnNames($config['return_fields']);
		}

		/**
		 * Strips the table prefixes off e_search field names the way {@see e_search::parsesearch()} does before it scores a row.
		 *
		 * @param array $fields
		 * @return array
		 */
		private function searchAddonColumnNames(array $fields)
		{
			$columns = array();

			foreach($fields as $field)
			{
				$parts = explode('.', $field);
				$columns[] = end($parts);
			}

			return $columns;
		}

		/**
		 * Compiles one result the way a live search does, from the columns the addon's own query selects.
		 *
		 * @param string $plugin
		 * @param array $row
		 * @return array
		 */
		private function compileQueriedRow($plugin, $row)
		{
			$queried = array_intersect_key($row, array_flip($this->searchAddonColumns($plugin)));

			return $this->compileSearchAddon($plugin, $queried);
		}

		/**
		 * The row a compile() gets is the addon's own return_fields, all of them and nothing else, so a fixture that drifts either way proves the wrong thing.
		 */
		public function testEverySearchAddonFixtureCarriesExactlyItsReturnedColumns()
		{
			e107::coreLan('search');

			foreach($this->searchAddonRows() as $plugin => $row)
			{
				$selected = $this->searchAddonColumns($plugin);

				self::assertSame(array(), array_values(array_diff(array_keys($row), $selected)),
					$plugin.' is handed a column its own query never selects, so whatever this row proves is fiction.');

				self::assertSame(array(), array_values(array_diff($selected, array_keys($row))),
					$plugin.' selects a column this row leaves out, so nothing here can catch how compile() reads it.');
			}
		}

		/**
		 * The PHP sort method scores a weight against the fetched row, so a column an addon weights without selecting contributes nothing.
		 *
		 * @see https://github.com/e107inc/e107/issues/6439
		 */
		public function testEverySearchAddonSelectsEveryColumnItWeights()
		{
			e107::coreLan('search');

			foreach(glob(e_PLUGIN.'*/e_search.php') as $path)
			{
				$plugin = basename(dirname($path));
				$config = $this->searchAddon($plugin)->config();
				$weighted = $this->searchAddonColumnNames(array_keys($config['search_fields']));
				$unscored = array_values(array_diff($weighted, $this->searchAddonColumnNames($config['return_fields'])));

				self::assertSame(array(), $unscored,
					$plugin.' weights a column its own query never selects, so the PHP sort method scores that weight at zero.');
			}
		}

		/**
		 * What makes an unselected weight worth nothing: under the PHP sort method the score is read off the fetched row, column by column.
		 *
		 * @see https://github.com/e107inc/e107/issues/6439
		 */
		public function testPhpSortRanksAMatchByTheWeightOfTheColumnItMatched()
		{
			$text = $this->searchProbe('wibbleXwobble', 0, 1, '', array(), 1);
			$titleRow = strpos($text, 'Second entry, about');
			$titleScore = strpos($text, ': 1.2');
			$summaryRow = strpos($text, 'Release wibble#wobble notes');
			$summaryScore = strpos($text, ': 0.6');

			self::assertNotFalse($titleRow, 'the row whose title holds the keyword has to come back');
			self::assertNotFalse($summaryRow, 'and so does the row whose summary holds it');
			self::assertNotFalse($titleScore, 'probe_title is weighted 1.2, so a match in it scores 1.2');
			self::assertNotFalse($summaryScore, 'and probe_summary is weighted 0.6');
			self::assertLessThan($titleScore, $titleRow,
				'1.2 has to be the figure rendered against the title match, not merely present somewhere');
			self::assertLessThan($summaryRow, $titleScore,
				'which is what puts the title match, its figure, and only then the summary match in that order; asserting the order alone passes with the weights on the wrong columns.');
			self::assertLessThan($summaryScore, $summaryRow,
				'and 0.6 is the figure rendered against the summary match.');
		}

		/**
		 * A weighted column that is NULL on an upgraded site, p.page_fields being the one this change starts selecting.
		 *
		 * @see https://github.com/e107inc/e107/issues/6439
		 */
		public function testPhpSortScoresARowWhoseWeightedColumnIsNull()
		{
			$raised = array();
			set_error_handler(function ($severity, $message, $file) use (&$raised)
			{
				if(strpos($file, 'search_class.php') === false)
				{
					return false;
				}

				$raised[] = $message;

				return true;
			});

			try
			{
				$text = $this->searchProbe('wibbleZwobble', 0, 1, '', array(), 1);
			}
			finally
			{
				restore_error_handler();
			}

			self::assertStringContainsString('Third entry, about', $text,
				'a row whose probe_summary is NULL still matches on its title');
			self::assertStringContainsString(': 1.2', $text,
				'and still scores the weight of the column it did match in');
			self::assertSame(array(), $raised,
				'and the scorer reads the NULL column without raising anything, which stripos() does from PHP 8.1.');
		}

		/**
		 * A key the results page never reads renders nothing, so an addon that sets one is describing output it does not have.
		 *
		 * @see https://github.com/e107inc/e107/issues/6326
		 */
		public function testNoSearchAddonReturnsAKeyTheResultsPageIgnores()
		{
			e107::coreLan('search');

			foreach($this->searchAddonRows() as $plugin => $row)
			{
				$res = $this->compileSearchAddon($plugin, $row);
				$ignored = array_values(array_diff(array_keys($res), self::renderedResultKeys()));

				self::assertSame(array(), $ignored,
					$plugin.' returns a key the results page never reads, so whatever it holds reaches no page.');
			}
		}

		/**
		 * The forum search joins every post onto its thread, so the thread name in the row is already the topic title.
		 *
		 * @see https://github.com/e107inc/e107/issues/6326
		 */
		public function testForumResultIsTitledWithTheThreadTheRowBelongsTo()
		{
			e107::coreLan('search');

			$rows = $this->searchAddonRows();
			$res = $this->compileSearchAddon('forum', $rows['forum'] + array('thread_parent' => 1));

			self::assertStringEndsWith(' | '.$rows['forum']['thread_name'], $res['title'],
				'A forum result must be titled with the thread its post belongs to, whatever else the row carries.');
		}

		/**
		 * The author's own meta description is what a custom page result is summarised from.
		 *
		 * @see https://github.com/e107inc/e107/issues/6421
		 */
		public function testCustomPageSummaryComesFromItsMetaDescription()
		{
			e107::coreLan('search');

			$rows = $this->searchAddonRows();
			$res = $this->compileQueriedRow('page', $rows['page']);

			self::assertSame($rows['page']['page_metadscr'], $res['summary'],
				'A custom page with a meta description must be summarised from it rather than from its body.');
		}

		/**
		 * @see https://github.com/e107inc/e107/issues/6421
		 */
		public function testCustomPageWithoutAMetaDescriptionSummarisesFromTheBody()
		{
			e107::coreLan('search');

			$rows = $this->searchAddonRows();
			$row = $rows['page'];
			$row['page_metadscr'] = '';
			$res = $this->compileQueriedRow('page', $row);

			self::assertSame($rows['page']['page_text'], $res['summary'],
				'A custom page that left its meta description empty must still be summarised from its body.');
		}

		/**
		 * @dataProvider authorValues
		 * @param mixed $author
		 * @param int $expected
		 */
		public function testAnAuthorValueIsAUserIdOnlyWhenItIsOne($author, $expected)
		{
			self::assertSame($expected, (new e_search(''))->authorId($author));
		}

		/**
		 * @return array[]
		 */
		public function authorValues()
		{
			return array(
				'a user id'          => array('12', 12),
				'a name'             => array('Zebedee', 0),
				'a name with digits' => array('12monkeys', 0),
				'zero'               => array('0', 0),
				'an exponent'        => array('1e3', 0),
				'an array'           => array(array('1'), 0),
				'an integer id'      => array(12, 12),
				'a trailing newline' => array("12\n", 0),
				'too long for an id' => array('99999999999999999999', 0),
			);
		}
	}
