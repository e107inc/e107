<?php

/**
 * e107's own buttons, menu item, dialogs and page scripts reach the editor under each engine, pressed where the engine draws them. Structure only: what an insert puts in the editor, never how e107 renders it.
 */
class EditorGlueCest
{
	use \Test\EditorEngineCases;

	const MARKER = 'gluemarker';

	const TYPED_BBCODE = '[b]glue[/b]';

	const IMAGE = 'var image = '.\Helper\Editor::ENGINE.'.get(arguments[0]).getBody().querySelector("img"); return image ? [image.getAttribute("src"), image.getAttribute("title")] : null;';

	const SAVES = 'var html = '.\Helper\Editor::ENGINE.'.get(arguments[0]).getContent(); return new DOMParser().parseFromString(html, "text/html").querySelectorAll(arguments[1]).length;';

	const TEXT = 'return '.\Helper\Editor::ENGINE.'.get(arguments[0]).getBody().textContent;';

	const FULL_SCREEN = 'return '.\Helper\Editor::ENGINE.'.get(arguments[0]).plugins.fullscreen.isFullscreen();';

	const MAILOUT = '/e107_admin/mailout.php?mode=main&action=create';

	const MAIL_BODY = 'mail-body';

	const QUICK_REPLY = 'forum-quickreply-text';

	/** @var string[] by engine, the label of the source code dialog's button that applies it */
	private static $applySource = array(
		'tinymce4' => 'Ok',
		'hugerte'  => 'Save',
	);

	/** @var string[] by engine, XPath to the first smiley in the open smileys panel or dialog */
	private static $firstSmiley = array(
		'tinymce4' => '(//div[contains(@class,"mce-floatpanel")]//a[@data-mce-url])[1]',
		'hugerte'  => '//div[contains(@class,"tox-dialog")]//div[@data-collection-item-value="0"]',
	);

	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
		$I->amSignedInAs();
		$I->haveCurrentDatabaseStructure();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
	}

	/**
	 * @dataProvider engines
	 */
	public function theInsertMenuListsE107Bbcode(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->amOnPage(\Helper\NewsForm::CREATE);
		$I->waitForEditor(\Helper\NewsForm::BODY);

		$named = preg_split('/\s+/', trim($I->grabEditorOption(\Helper\NewsForm::BODY, 'menubar')));
		$I->assertCount(count($named), $this->grabEditorMenubar($I, $case['engine'], \Helper\NewsForm::BODY), 'the menubar draws every menu the template names');

		$I->assertContains('e107 BBcode', $this->openEditorMenu($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert'));
	}

	/**
	 * @dataProvider engines
	 */
	public function aBbcodeInsertedFromTheInsertMenuIsStoredAsTyped(\WebDriverTester $I, \Codeception\Example $case)
	{
		$id = $this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$dialog = $this->editorDialog($case['engine']);

		$this->chooseFromEditorMenu($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert', 'e107 BBcode');
		$I->waitForElementVisible($dialog.'//input', 10);
		$I->fillField($dialog.'//input', self::TYPED_BBCODE);
		$I->click($dialog.'//button[normalize-space(.)="Ok"]');
		$I->waitForElementNotVisible($dialog, 10);
		$I->saveNewsItem();

		$I->assertSame(array(self::TYPED_BBCODE), self::bbcodesIn($I->grabNewsBody($id)));
	}

	/**
	 * @dataProvider engines
	 */
	public function aBbcodeInsertedFromTheInsertMenuIsKeptWhenTheItemIsEditedElsewhere(\WebDriverTester $I, \Codeception\Example $case)
	{
		$corpus = \Test\EditorCorpus::fixtures();
		$stored = $corpus['inserted_bbcode']['stored'];
		$I->assertNotEmpty(self::bbcodesIn($stored), 'precondition: the item holds a bbcode inserted from the menu');
		$id = $this->openNewNewsItem($I, $stored);

		$I->typeInEditor(\Helper\NewsForm::BODY, self::MARKER);
		$I->saveNewsItem();

		$saved = $I->grabNewsBody($id);
		$I->assertNotSame(false, strpos($saved, self::MARKER), 'precondition: the edit was saved');
		$I->assertSame($stored, preg_replace('/(<x-bbcode [^>]*>).*?(<\/x-bbcode>)/s', '$1$2', str_replace(self::MARKER, '', $saved)), 'and nothing else changed but the rendering each element holds');
	}

	/**
	 * @dataProvider engines
	 */
	public function aSmileyPickedFromItsButtonLandsAsTheImageItNames(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveSitePrefUntilAfter('smiley_activate', 1);
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);

		$this->pressEditorButton($I, $case['engine'], \Helper\NewsForm::BODY, 'Smileys');
		$I->waitForElementVisible(self::$firstSmiley[$case['engine']], 10);
		$I->click(self::$firstSmiley[$case['engine']]);
		$I->waitForElementNotVisible(self::$firstSmiley[$case['engine']], 10);

		$rows = $I->grabEditorOption(\Helper\NewsForm::BODY, 'extended_smileys');
		$I->assertSame(array($rows[0][0]['url'], $rows[0][0]['title']), $I->executeJS(self::IMAGE, array(\Helper\NewsForm::BODY)));
	}

	/**
	 * @example { "engine": "hugerte" }
	 */
	public function theSmileysDialogNamesASmileyAsItsTitleIsWritten(\WebDriverTester $I)
	{
		$title = 'Fish &amp; <b>chips</b>';
		$I->haveSitePrefUntilAfter('smiley_activate', 1);
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$I->executeJS('window.hugerte.get(arguments[0]).options.get("extended_smileys")[0][0].title = arguments[1];', array(\Helper\NewsForm::BODY, $title));

		$this->pressEditorButton($I, 'hugerte', \Helper\NewsForm::BODY, 'Smileys');
		$I->waitForElementVisible(self::$firstSmiley['hugerte'], 10);

		$I->assertSame($title, $I->grabAttributeFrom(self::$firstSmiley['hugerte'], 'aria-label'));
	}

	/**
	 * Nothing here pins how e107 renders or stores an image (#5690): only that one landed.
	 *
	 * @dataProvider engines
	 */
	public function anImagePickedInTheMediaManagerLandsInTheEditor(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveMediaItem(array('media_name' => 'Editor glue', 'media_category' => 'news', 'media_url' => '{e_IMAGE}logo.png'));
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$I->assertSame(0, $I->executeJS(self::SAVES, array(\Helper\NewsForm::BODY, 'img')), 'precondition: the editor holds no image');

		$this->pickFromMediaManager($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert Media-Manager Image');

		$I->assertSame(1, $I->executeJS(self::SAVES, array(\Helper\NewsForm::BODY, 'img')));
	}

	/**
	 * @dataProvider engines
	 */
	public function aVideoPickedInTheMediaManagerLandsInTheEditor(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->expectOutboundRequest('www.googleapis.com');
		$I->haveMediaItem(array('media_type' => 'video/mp4', 'media_name' => 'Editor glue', 'media_category' => 'news', 'media_url' => '{e_MEDIA}videos/editor-glue.mp4'));
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$I->assertSame(0, $I->executeJS(self::SAVES, array(\Helper\NewsForm::BODY, 'video')), 'precondition: the editor holds no video');

		$this->pickFromMediaManager($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert Media-Manager Video');

		$I->assertSame(1, $I->executeJS(self::SAVES, array(\Helper\NewsForm::BODY, 'video')));
	}

	/**
	 * @dataProvider engines
	 */
	public function aGlyphPickedInTheMediaManagerLandsInTheEditor(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$I->assertSame(0, $I->executeJS(self::SAVES, array(\Helper\NewsForm::BODY, 'i')), 'precondition: the editor holds no glyph');

		$this->pickFromMediaManager($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert Media-Manager Glyph');

		$I->assertSame(1, $I->executeJS(self::SAVES, array(\Helper\NewsForm::BODY, 'i')));
	}

	/**
	 * @dataProvider engines
	 */
	public function cancellingTheMediaManagerClosesItAndLeavesTheEditorAsItWas(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$before = $I->grabEditorContent(\Helper\NewsForm::BODY);

		$this->openMediaManager($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert Media-Manager Glyph');
		$I->click('.e-dialog-cancel');
		$I->switchToIFrame();
		$I->waitForElementNotVisible($this->editorDialog($case['engine']), 10);

		$I->assertSame($before, $I->grabEditorContent(\Helper\NewsForm::BODY));
	}

	/**
	 * @dataProvider engines
	 */
	public function aPageBreakFromTheInsertMenuIsStoredAsANewPage(\WebDriverTester $I, \Codeception\Example $case)
	{
		$id = $this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);

		$this->chooseFromEditorMenu($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert', 'Page break');
		$I->saveNewsItem();

		$I->assertSame(1, substr_count($I->grabNewsBody($id), '[newpage]'));
	}

	/**
	 * @dataProvider engines
	 */
	public function theSourceCodeDialogShowsTheEditorsContentAndAppliesAChange(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$source = $this->editorDialog($case['engine']).'//textarea';

		$this->pressEditorButton($I, $case['engine'], \Helper\NewsForm::BODY, 'Source code');
		$I->waitForElementVisible($source, 10);
		$I->assertSame($I->grabEditorContent(\Helper\NewsForm::BODY), $I->grabValueFrom($source));

		$I->fillField($source, '<p>'.self::MARKER.'</p>');
		$I->click($this->editorDialog($case['engine']).'//button[normalize-space(.)="'.self::$applySource[$case['engine']].'"]');
		$I->waitForElementNotVisible($this->editorDialog($case['engine']), 10);

		$I->assertSame(self::MARKER, $I->executeJS(self::TEXT, array(\Helper\NewsForm::BODY)));
	}

	/**
	 * @dataProvider engines
	 */
	public function theFullScreenButtonTogglesFullScreen(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$I->assertFalse($I->executeJS(self::FULL_SCREEN, array(\Helper\NewsForm::BODY)), 'precondition: the editor starts in the page');

		$this->pressEditorButton($I, $case['engine'], \Helper\NewsForm::BODY, 'Fullscreen');
		$I->assertTrue($I->executeJS(self::FULL_SCREEN, array(\Helper\NewsForm::BODY)));

		$this->pressEditorButton($I, $case['engine'], \Helper\NewsForm::BODY, 'Fullscreen');
		$I->assertFalse($I->executeJS(self::FULL_SCREEN, array(\Helper\NewsForm::BODY)));
	}

	/**
	 * @dataProvider engines
	 */
	public function theSecondEditorOfANewsItemTakesWhatIsTypedAndPickedInIt(\WebDriverTester $I, \Codeception\Example $case)
	{
		$body = \Test\EditorFixtures::PARAGRAPH;
		$id = $this->openNewNewsItem($I, $body);
		$I->click('a[href="#news-extended-container"]');
		$I->waitForEditor(\Helper\NewsForm::EXTENDED);

		$I->typeInEditor(\Helper\NewsForm::EXTENDED, self::MARKER);
		$this->pickFromMediaManager($I, $case['engine'], \Helper\NewsForm::EXTENDED, 'Insert Media-Manager Glyph');

		$I->assertSame(1, $I->executeJS(self::SAVES, array(\Helper\NewsForm::EXTENDED, 'i')));
		$I->assertSame(0, $I->executeJS(self::SAVES, array(\Helper\NewsForm::BODY, 'i')));
		$I->saveNewsItem();
		$I->assertSame(1, substr_count($I->grabNewsExtended($id), self::MARKER));
		$I->assertSame($body, $I->grabNewsBody($id));
	}

	/**
	 * @dataProvider engines
	 */
	public function aMailoutPlaceholderButtonInsertsItsPlaceholder(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->amOnPage(self::MAILOUT);
		$I->waitForEditor(self::MAIL_BODY);
		$I->seeEditorEngine($case['engine']);

		$I->click('a.tinyInsert[data-value="|USERNAME|"]');

		$I->assertSame(1, substr_count($I->grabEditorContent(self::MAIL_BODY), '|USERNAME|'));
	}

	/**
	 * @dataProvider engines
	 */
	public function theForumQuickReplyPostsWhatWasTypedInItsEditor(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveForumPluginInstalled();
		$ids = $I->haveForumStructure();
		$I->purgeForumPermCache();
		$I->havePluginPrefUntilAfter('forum', 'quickreply', 'wysiwyg');
		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$ids['threadA']);
		$I->waitForEditor(self::QUICK_REPLY);
		$I->seeEditorEngine($case['engine']);

		$I->typeInEditor(self::QUICK_REPLY, self::MARKER);
		$I->click("input[data-forum-action='quickreply']");

		$thread = $ids['threadA'];
		$I->assertSame(1, \Test\Poll::until(function () use ($I, $thread)
		{
			return count(preg_grep('/'.EditorGlueCest::MARKER.'/', $I->grabColumnFromDatabase('e107_forum_post', 'post_entry', array('post_thread' => $thread))));
		}, 10), 'one post in the thread holds what was typed');
	}

	/**
	 * Open an e107 media-manager dialog from the editor's button and switch into its frame once its Save is there.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $label the button's tooltip
	 * @return void
	 */
	private function openMediaManager(\WebDriverTester $I, $engine, $id, $label)
	{
		$frame = $this->editorDialog($engine).'//iframe';

		$this->pressEditorButton($I, $engine, $id, $label);
		$I->waitForElementVisible($frame, 10);
		$I->switchToIFrame($frame);
		$I->waitForElementVisible('#etrigger-submit', 20);
	}

	/**
	 * Pick the first item the media-manager dialog offers and save it into the editor.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $label the button's tooltip
	 * @return void
	 */
	private function pickFromMediaManager(\WebDriverTester $I, $engine, $id, $label)
	{
		$this->openMediaManager($I, $engine, $id, $label);
		$I->click('.tab-pane.active .e-media-select');
		$I->click('#etrigger-submit');
		$I->switchToIFrame();
		$I->waitForElementNotVisible($this->editorDialog($engine), 10);
	}

	/**
	 * Store a news item and open it in the news form.
	 *
	 * @param \WebDriverTester $I
	 * @param string $body
	 * @return int the item's id
	 */
	private function openNewNewsItem(\WebDriverTester $I, $body)
	{
		$id = $this->haveNewsItem($I, $body);
		$I->amEditingNewsItem($id);
		$I->waitForEditor(\Helper\NewsForm::BODY);

		return $id;
	}

	/**
	 * @param string $stored a text as e107 stores it
	 * @return string[] the bbcode each of its e107 BBcode elements holds, in order
	 */
	private static function bbcodesIn($stored)
	{
		preg_match_all('/<x-bbcode alt=(?:&quot;|")([^&"]*)(?:&quot;|")/', $stored, $alts);

		return array_map('base64_decode', $alts[1]);
	}
}
