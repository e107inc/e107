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
 * download_shortcodes::breadcrumb() picks which breadcrumb to build from the
 * query state and the row the page hands the shortcode batch, and that batch is
 * one cached instance for the whole request. Every page here renders with a row
 * already in it, because a menu that rendered before the page controller is how
 * a visitor meets this, and because that row is what makes a page taking the
 * wrong branch visible at all.
 *
 * Each case runs in its own subprocess: the plugin's handlers exit unless the
 * plugin is installed, its templates and language files load once per process,
 * and the batch would otherwise carry a previous case's row.
 *
 * A case that needs a download to be there installs the plugin for its tables
 * when the site lacks them, and seeds the rows it reads.
 */
class download_classTest extends \Test\Unit
{
	use \Test\InstalledPlugins;

	/** Printed once e107 has booted, so the boot's own diagnostics are not read as the plugin's. */
	const BUILDING = '@@e107help-building@@';

	const OPEN = '@@e107help-breadcrumb@@';

	const CLOSE = '@@e107help-rendered@@';

	/** The sef, or for a mirror the name, of every row a case seeds, so _after can take them back out. */
	const MARKER = 'e107help-mirror-page';

	const HEADER = '@@e107help-template-header@@';

	const FOOTER = '@@e107help-template-footer@@';

	/** A header and a footer that carry the markers, as a theme's own copy of the template may set them. */
	const MARKED = array('header' => '<h1>'.self::HEADER.'</h1>', 'footer' => '<p>'.self::FOOTER.'</p>');

	/** Child setup that puts back user 1's comment count and last post time, which every comment a CLI child enters moves. */
	const KEEP_COMMENTER = "\$kept = e107::getDb()->createQueryBuilder()->select('user_comments', 'user_lastpost')->from('user')->where('user_id', 1)->fetchRow(); register_shutdown_function(function () use (\$kept) { e107::getDb()->createQueryBuilder()->update('user')->set('user_comments', (int) \$kept['user_comments'])->set('user_lastpost', (int) \$kept['user_lastpost'])->where('user_id', 1)->execute(); }); ";

	/** The name of the download a case seeds for a visitor who may see it. */
	const SEEN = 'A file the visitor may see';

	/** The row a menu leaves in the shared batch before the page controller runs. */
	private static $leftInTheBatch = array(
		'download_id'             => 1,
		'download_name'           => 'A file from a menu',
		'download_sef'            => 'a-file-from-a-menu',
		'download_category_id'    => 1,
		'download_category_name'  => 'A category from a menu',
		'download_category_sef'   => 'a-category-from-a-menu',
		'download_category_class' => 0,
	);

	/** @var bool whether this case seeded rows */
	private $seeded = false;

	protected function _after()
	{
		if($this->seeded)
		{
			e107::getDb()->createQueryBuilder()->delete('download')->where('download_sef', self::MARKER)->execute();
			e107::getDb()->createQueryBuilder()->delete('download_category')->where('download_category_sef', self::MARKER)->execute();
			e107::getDb()->createQueryBuilder()->delete('download_mirror')->where('mirror_name', self::MARKER)->execute();
			e107::getDb()->createQueryBuilder()->delete('comments')->where('comment_subject', self::MARKER)->execute();
			e107::getDb()->createQueryBuilder()->delete('generic')->where('gen_chardata', self::MARKER)->execute();
			$this->seeded = false;
		}

		$this->uninstallInstalledPlugins();
	}

	/**
	 * Renders one Downloads page in a child that has the plugin installed and whose batch already holds a row, and returns what the page rendered and left in the breadcrumb.
	 *
	 * What the child printed while it rendered the page has to be the page's
	 * report and nothing else, which the boot's own diagnostics are kept out of
	 * by the marker. The labels refused are the ones the interpreters that
	 * phrase these conditions as warnings print: PHP 5.6 and 7.x call an
	 * undefined key a notice and are not held to this, and a deprecation is
	 * printed by the legacy database path on every page either branch serves.
	 *
	 * @param array $get the query string the page is opened with
	 * @param array $post the form the page is sent
	 * @param string $setup PHP the child runs once booted, before the page is built
	 * @return array the page under 'page', its title under 'title', the breadcrumb's texts under 'crumbs' and its addresses under 'links', and the phrases the page builds them from under 'plugin' and 'mirror'
	 */
	private function renderDownloadPage(array $get, array $post = array(), $setup = '')
	{
		$php = "\$_POST = ".var_export($post, true)."; ".$setup."echo '".self::BUILDING."'; ";
		$php .= "e107::plugLan('download', 'global', true); ";
		$php .= "require_once(e_PLUGIN.'download/handlers/download_class.php'); ";
		$php .= "require_once(e_PLUGIN.'download/handlers/category_class.php'); ";
		$php .= "e107::getScBatch('download', true)->setVars(".var_export(self::$leftInTheBatch, true)."); ";
		$php .= "\$dl = new download(); \$dl->init(); \$dl->load(); \$page = \$dl->render(); ";
		$php .= "\$texts = array(); \$links = array(); foreach((array) e107::breadcrumb() as \$crumb) { \$texts[] = \$crumb['text']; \$links[] = \$crumb['url']; } ";
		$php .= "echo '".self::OPEN."'.json_encode(array('page' => \$page, 'title' => defined('e_PAGETITLE') ? e_PAGETITLE : '', "
			."'crumbs' => \$texts, 'links' => \$links, 'plugin' => LAN_PLUGIN_DOWNLOAD_NAME, 'mirror' => LAN_dl_67)).'".self::CLOSE."'; ";

		list($output, $status) = $this->bootPluginInCli('download', '1.3', $get, $php);

		$printed = implode("\n", $output);
		$matches = array();
		$pattern = '/'.preg_quote(self::BUILDING, '/').'(.*)'
			.preg_quote(self::OPEN, '/').'(.*)'.preg_quote(self::CLOSE, '/').'/s';

		self::assertSame(0, $status, "the child did not return:\n".$printed);
		self::assertSame(1, preg_match($pattern, $printed, $matches),
			"the child never reported the page:\n".$printed);
		self::assertDoesNotMatchRegularExpression('/(^|\n)(PHP )?(Warning|Fatal error|Parse error|Uncaught)\b/', $matches[1],
			"rendering the page printed a diagnostic:\n".$printed);

		$answer = json_decode($matches[2], true);

		self::assertNotNull($answer, "the child reported nothing that could be read back:\n".$printed);

		return $answer;
	}

	/**
	 * Child setup that stands in for a theme's own copy of the download template, setting each key given and leaving out each one given as null.
	 *
	 * @param array $keys template keys and their markup
	 * @return string
	 */
	private static function themedTemplate(array $keys)
	{
		$php = "e107::plugLan('download', 'front', true); \$template = e107::getTemplate('download', 'download'); ";

		foreach($keys as $key => $markup)
		{
			$php .= ($markup === null) ? "unset(\$template[".var_export($key, true)."]); " : "\$template[".var_export($key, true)."] = ".var_export($markup, true)."; ";
		}

		return $php."e107::setRegistry('plugin/download/templates/download/ext', \$template); ";
	}

	/**
	 * The index asks for the 'maincats' breadcrumb, which is the plugin name on
	 * its own and reads no row at all. Anything else means it took the branch
	 * that reads whatever row the batch is carrying.
	 */
	public function testTheIndexBreadcrumbNamesTheDownloadsPageAndNothingElse()
	{
		$answer = $this->renderDownloadPage(array());

		self::assertSame(array($answer['plugin']), $answer['crumbs'],
			'the index breadcrumb is the plugin name, whatever another render left in the batch');
	}

	/**
	 * A listing opened with parts of its request missing, through the core list
	 * template, which has no caption, prints no warning and still says there is
	 * nothing to list.
	 */
	public function testAListingWithPartsOfItsRequestMissingOpensWithoutAWarning()
	{
		$requests = array(
			'a link without a category'            => array(array('action' => 'list'), array()),
			'a legacy query ending at its action'  => array(array('0.list' => ''), array()),
			'a posted page size without its sort'  => array(array('action' => 'list', 'id' => '0'), array('view' => '5')),
		);

		foreach($requests as $name => $request)
		{
			$page = $this->renderDownloadPage($request[0], $request[1])['page'];

			self::assertStringContainsString(LAN_NO_RECORDS_FOUND, $page, $name.': the page has to say there is nothing to list');
		}
	}

	/**
	 * A listing sent a list where its request takes text prints no warning and
	 * is not cut off; an action sent as a list renders nothing, as an action the
	 * page does not know always has.
	 */
	public function testAListingSentAListWhereTextBelongsOpensWithoutAWarning()
	{
		$requests = array(
			'an order sent as a list'       => array(array('action' => 'list', 'id' => '0', 'order' => array('name')), array()),
			'a posted order sent as a list' => array(array('action' => 'list', 'id' => '0'), array('view' => '5', 'order' => array('name'))),
			'a posted sort sent as a list'  => array(array('action' => 'list', 'id' => '0'), array('view' => '5', 'sort' => array('asc'))),
		);

		foreach($requests as $name => $request)
		{
			$page = $this->renderDownloadPage($request[0], $request[1])['page'];

			self::assertStringContainsString(LAN_NO_RECORDS_FOUND, $page, $name.': the page has to say there is nothing to list');
		}

		self::assertEmpty($this->renderDownloadPage(array('action' => array('list')))['page'],
			'an action sent as a list is no action the page knows');
	}

	/**
	 * @return array the query string of each page that can have nothing to show
	 */
	public function pagesWithNothingToShow()
	{
		return array(
			'the index with no download in it'              => array(array()),
			'a listing of a category that is not there'     => array(array('action' => 'list', 'id' => '0')),
			'an item page of a download that is not there'  => array(array('action' => 'view', 'id' => '0')),
			'a mirror page of a download that is not there' => array(array('action' => 'mirror', 'id' => '0')),
		);
	}

	/**
	 * A page with nothing to show says so between the template's header and footer, as it does when it has records.
	 *
	 * @dataProvider pagesWithNothingToShow
	 * @param array $get
	 * @return void
	 */
	public function testAPageWithNothingToShowSaysSoBetweenTheTemplatesHeaderAndFooter(array $get)
	{
		$page = $this->renderDownloadPage($get, array(), self::themedTemplate(self::MARKED))['page'];

		self::assertMatchesRegularExpression('/'.self::HEADER.'.*'.preg_quote(LAN_NO_RECORDS_FOUND, '/').'.*'.self::FOOTER.'/s', $page,
			'the page has to say there is nothing to show between the header and the footer');
	}

	/**
	 * A header or footer key the theme's template leaves out adds nothing to the page.
	 *
	 * @dataProvider pagesWithNothingToShow
	 * @param array $get
	 * @return void
	 */
	public function testAHeaderOrFooterTheTemplateLeavesOutAddsNothing(array $get)
	{
		$page = $this->renderDownloadPage($get, array(), self::themedTemplate(array('header' => null, 'footer' => null)))['page'];

		self::assertStringContainsString(LAN_NO_RECORDS_FOUND, $page, 'the page has to say there is nothing to show');
		self::assertStringNotContainsString('Array', $page, 'a header or footer the template leaves out was printed as Array');
	}

	/**
	 * The error page shows its message between the same header and footer.
	 */
	public function testAnErrorPageSaysWhatWentWrongBetweenTheTemplatesHeaderAndFooter()
	{
		$page = $this->renderDownloadPage(array('action' => 'error', 'id' => '2'), array(), self::themedTemplate(self::MARKED))['page'];

		self::assertMatchesRegularExpression('/'.self::HEADER.'.*alert-danger.*'.self::FOOTER.'/s', $page,
			'the error page has to show its message between the header and the footer');
	}

	/**
	 * A mirror page for a download nobody can see says there are no records, so
	 * it has no file of its own to name and must not borrow one.
	 */
	public function testTheMirrorPageBreadcrumbDoesNotNameAnotherPagesFile()
	{
		$answer = $this->renderDownloadPage(array('action' => 'mirror', 'id' => '0'));

		self::assertNotContains(self::$leftInTheBatch['download_name'], $answer['crumbs'],
			'the mirror page named a file it never rendered');
		self::assertNotContains(self::$leftInTheBatch['download_category_name'], $answer['crumbs'],
			'the mirror page named a category it never rendered');
	}

	/**
	 * The same for an item page: when the row is missing the page says so, and
	 * the breadcrumb has to say the same.
	 */
	public function testTheItemPageBreadcrumbDoesNotNameAnotherPagesFile()
	{
		$answer = $this->renderDownloadPage(array('action' => 'view', 'id' => '0'));

		self::assertNotContains(self::$leftInTheBatch['download_name'], $answer['crumbs'],
			'the item page named a file it never rendered');
		self::assertNotContains(self::$leftInTheBatch['download_category_name'], $answer['crumbs'],
			'the item page named a category it never rendered');
	}

	/**
	 * The mirror page reads its download as the item page does, so a download
	 * the visitor could not open there is not listed with its mirrors here.
	 *
	 * @dataProvider downloadsTheVisitorMayNotSee
	 * @param string $name
	 */
	public function testTheMirrorPageOfADownloadTheVisitorMayNotSeeSaysNoRecords($name)
	{
		$page = $this->renderDownloadPage(array('action' => 'mirror', 'id' => (string) $this->haveDownloadTheVisitorMayNotSee($name)))['page'];

		self::assertStringContainsString(LAN_NO_RECORDS_FOUND, $page, $name.': the page has to say there is nothing to show');
		self::assertStringNotContainsString($name, $page, $name.': the page listed a download the visitor may not see');
	}

	/**
	 * The report page reads its download as the item page does, so it names no download the visitor could not open there.
	 *
	 * @dataProvider downloadsTheVisitorMayNotSee
	 * @param string $name
	 */
	public function testTheReportPageOfADownloadTheVisitorMayNotSeeSaysNoRecords($name)
	{
		$answer = $this->renderDownloadPage(array('action' => 'report', 'id' => (string) $this->haveDownloadTheVisitorMayNotSee($name)));

		self::assertStringNotContainsString($name, $answer['title'], $name.': the title named a download the visitor may not see');
		self::assertStringNotContainsString($name, $answer['page'], $name.': the page named a download the visitor may not see');
		self::assertStringContainsString(LAN_NO_RECORDS_FOUND, $answer['page'], $name.': the page has to say there is nothing to report');
	}

	/** The report page of a download the visitor may see names it in its title and on the page, and offers the form. */
	public function testTheReportPageOfADownloadTheVisitorMaySeeOffersTheForm()
	{
		list($id) = $this->haveDownloadTheVisitorMaySee();

		$answer = $this->renderDownloadPage(array('action' => 'report', 'id' => (string) $id));

		self::assertStringContainsString(self::SEEN, $answer['title'], 'the title has to name the download the page reports');
		self::assertStringContainsString(self::SEEN, $answer['page'], 'the page has to name the download it reports');
		self::assertStringContainsString("name='report_add'", $answer['page'], 'the page has to offer the report form');
	}

	/**
	 * A report sent for a download the visitor may not see is not filed, while one sent for a download they may see is.
	 *
	 * @dataProvider downloadsTheVisitorMayNotSee
	 * @param string $name
	 */
	public function testAReportSentForADownloadTheVisitorMayNotSeeIsNotFiled($name)
	{
		$hidden = $this->haveDownloadTheVisitorMayNotSee($name);
		list($shown) = $this->haveDownloadTheVisitorMaySee();
		$form = array('report_download' => 'Report', 'report_add' => self::MARKER);

		$this->renderDownloadPage(array('action' => 'report', 'id' => (string) $hidden), $form);
		$this->renderDownloadPage(array('action' => 'report', 'id' => (string) $shown), $form);

		self::assertSame(0, $this->reportsOn($hidden), $name.': a report was filed on a download the visitor may not see');
		self::assertSame(1, $this->reportsOn($shown), $name.': the report on a download the visitor may see was not filed');
	}

	/**
	 * The download button on each mirror row hands the choice to request.php,
	 * which serves the file; download.php would only render this page again.
	 */
	public function testTheMirrorPageOffersEachMirrorThroughTheRequestScript()
	{
		list($id, $mirrorId) = $this->haveDownloadTheVisitorMaySee();

		$page = $this->renderDownloadPage(array('action' => 'mirror', 'id' => (string) $id))['page'];

		self::assertStringContainsString(self::SEEN, $page, 'the page has to name the download it lists mirrors for');
		self::assertStringContainsString('download/request.php?mirror.'.$id.'.'.$mirrorId, $page, 'the mirror has to be requested through request.php');
		self::assertStringNotContainsString('download/download.php?mirror.'.$id.'.'.$mirrorId, $page, 'the mirror button points back at this page');
	}

	/**
	 * The mirror page picks its breadcrumb arm by the query state and reads the
	 * row, so it has to hand the batch both before it asks, or the crumbs name
	 * whatever a menu left in the batch.
	 */
	public function testTheMirrorPageBreadcrumbWalksFromTheIndexDownToTheMirrorChoice()
	{
		list($id) = $this->haveMirroredDownload('A file with mirrors', array(), e_UC_PUBLIC);

		$answer = $this->renderDownloadPage(array('action' => 'mirror', 'id' => (string) $id));

		self::assertSame(array(
			$answer['plugin'],
			'A file with mirrors category',
			'A file with mirrors',
			$answer['mirror'],
		), $answer['crumbs'], 'the mirror breadcrumb walks from the index down to the mirror choice');
	}

	/**
	 * The report form links the download it is about to that download's page, where the page's own breadcrumb does.
	 */
	public function testTheReportFormLinksTheDownloadToItsPage()
	{
		list($id) = $this->haveMirroredDownload('A file to report', array(), e_UC_PUBLIC);

		$answer = $this->renderDownloadPage(array('action' => 'report', 'id' => (string) $id), array(), "e107::getConfig()->setPref('download_reportbroken', ".e_UC_PUBLIC."); ");
		$link = array();

		self::assertSame(1, preg_match("#<a href='([^']*)'>A file to report</a>#", $answer['page'], $link), 'the form has to link the download it reports');
		self::assertNotEmpty($answer['links'][2], 'the breadcrumb has to link the download');
		self::assertSame($answer['links'][2], $link[1], "the form has to link the download's page");
	}

	/**
	 * Without JavaScript the comment form posts to the download's own page,
	 * which enters a member's comment on the download it shows, and enters none
	 * on a download that takes no comments.
	 */
	public function testACommentPostedToADownloadPageIsEnteredOnThatDownload()
	{
		list($open) = $this->haveMirroredDownload('A file open to comments', array('download_comment' => 1), e_UC_PUBLIC);
		list($closed) = $this->haveMirroredDownload('A file closed to comments', array('download_comment' => 0), e_UC_PUBLIC);
		$signedIn = self::KEEP_COMMENTER."e107::getUser()->setData(e107::user(1)); ";

		$this->renderDownloadPage(array('action' => 'view', 'id' => (string) $open), self::commentForm('A comment without JavaScript'), $signedIn);
		$this->renderDownloadPage(array('action' => 'view', 'id' => (string) $closed), self::commentForm('A comment on a closed file'), $signedIn);

		self::assertSame(1, $this->commentsOn($open, 'A comment without JavaScript'), 'the page did not enter the comment on the download it shows');
		self::assertSame(0, $this->commentsOn($closed, 'A comment on a closed file'), 'the page entered a comment on a download that takes none');
	}

	/**
	 * A visitor who is not signed in comments there only while the site lets
	 * guests post, as comment.php allows.
	 */
	public function testAVisitorWhoIsNotSignedInCommentsOnADownloadPageOnlyWhileGuestsMayPost()
	{
		list($id) = $this->haveMirroredDownload('A file open to comments', array('download_comment' => 1), e_UC_PUBLIC);
		$item = array('action' => 'view', 'id' => (string) $id);

		$this->renderDownloadPage($item, self::commentForm('A guest comment while guests may not post'), self::KEEP_COMMENTER."e107::getConfig()->setPref('anon_post', 0); ");
		$this->renderDownloadPage($item, self::commentForm('A guest comment while guests may post'), self::KEEP_COMMENTER."e107::getConfig()->setPref('anon_post', 1); ");

		self::assertSame(0, $this->commentsOn($id, 'A guest comment while guests may not post'), 'a visitor who is not signed in commented while guests may not post');
		self::assertSame(1, $this->commentsOn($id, 'A guest comment while guests may post'), 'a visitor who is not signed in could not comment while guests may post');
	}

	/**
	 * The fields the comment form posts.
	 *
	 * @param string $text
	 * @return array
	 */
	private static function commentForm($text)
	{
		return array(
			'commentsubmit' => 'Submit',
			'comment'       => $text,
			'subject'       => self::MARKER,
		);
	}

	/**
	 * @param int $id
	 * @param string $text
	 * @return int how many comments with this text the download with this id holds
	 */
	private function commentsOn($id, $text)
	{
		return (int) e107::getDb()->createQueryBuilder()->from('comments')
			->where('comment_type', (string) e107::getComment()->getCommentType('download'))
			->where('comment_item_id', (int) $id)
			->where('comment_comment', $text)
			->count();
	}

	/**
	 * @param int $id
	 * @return int how many of this case's broken-download reports name the download with this id
	 */
	private function reportsOn($id)
	{
		return (int) e107::getDb()->createQueryBuilder()->from('generic')
			->where('gen_type', 'Broken Download')
			->where('gen_intdata', (int) $id)
			->where('gen_chardata', self::MARKER)
			->count();
	}

	/**
	 * One case for each way a download is kept from the visitor, by the name {@see download_classTest::haveDownloadTheVisitorMayNotSee()} seeds it under; the classes are read when it seeds, after e107 has booted.
	 *
	 * @return string[][]
	 */
	public function downloadsTheVisitorMayNotSee()
	{
		return array(
			array('A file visible to nobody'),
			array('A file in a nobody category'),
			array('An inactive file'),
		);
	}

	/**
	 * Seeds a download that is kept from the visitor the way its name says.
	 *
	 * @param string $name a name from {@see download_classTest::downloadsTheVisitorMayNotSee()}
	 * @return int the download's id
	 */
	private function haveDownloadTheVisitorMayNotSee($name)
	{
		$unseen = array(
			'A file visible to nobody'    => array(array('download_visible' => e_UC_NOBODY), e_UC_PUBLIC),
			'A file in a nobody category' => array(array(), e_UC_NOBODY),
			'An inactive file'            => array(array('download_active' => 0), e_UC_PUBLIC),
		);

		list($id) = $this->haveMirroredDownload($name, $unseen[$name][0], $unseen[$name][1]);

		return $id;
	}

	/**
	 * Seeds a download the visitor may see.
	 *
	 * @return int[] the download's id, then its mirror's
	 */
	private function haveDownloadTheVisitorMaySee()
	{
		return $this->haveMirroredDownload(self::SEEN, array(), e_UC_PUBLIC);
	}

	/**
	 * Seeds a mirror and a download offered through it, in a category of its own.
	 *
	 * @param string $name
	 * @param array $download columns that set this download apart from a visible, active one
	 * @param int $categoryClass
	 * @return int[] the download's id, then the mirror's
	 */
	private function haveMirroredDownload($name, array $download, $categoryClass)
	{
		$this->installPluginFor('download', 'download_mirror');
		$this->seeded = true;

		$db = e107::getDb();

		$categoryId = (int) $db->createQueryBuilder()->insert('download_category')->insertGetId(array(
			'download_category_name'        => $name.' category',
			'download_category_description' => '',
			'download_category_icon'        => '',
			'download_category_parent'      => 0,
			'download_category_class'       => $categoryClass,
			'download_category_order'       => 0,
			'download_category_sef'         => self::MARKER,
		));

		$mirrorId = (int) $db->createQueryBuilder()->insert('download_mirror')->insertGetId(array(
			'mirror_name'        => self::MARKER,
			'mirror_url'         => 'https://example.test/',
			'mirror_image'       => '',
			'mirror_location'    => '',
			'mirror_description' => '',
		));

		$id = (int) $db->createQueryBuilder()->insert('download')->insertGetId(array_merge(array(
			'download_name'        => $name,
			'download_url'         => '',
			'download_sef'         => self::MARKER,
			'download_description' => '',
			'download_keywords'    => '',
			'download_category'    => $categoryId,
			'download_active'      => 1,
			'download_thumb'       => '',
			'download_image'       => '',
			'download_class'       => e_UC_PUBLIC,
			'download_mirror'      => $mirrorId.',https://example.test/file.zip,0'.chr(1),
			'download_mirror_type' => 1,
			'download_visible'     => e_UC_PUBLIC,
		), $download));

		self::assertGreaterThan(0, $categoryId * $mirrorId * $id, 'the rows were not seeded');

		return array($id, $mirrorId);
	}
}
