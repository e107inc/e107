<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * The engines a browser test of the editor runs its cases under, and where each draws what a case presses.
 */
trait EditorEngineCases
{
	/** @var string[][] by engine: XPath to the editor whose frame has the id in %s, to its menubar, toolbar and list of styles, and to the items of an open menu, one of them by its label, and the open dialog */
	private static $drawn = array(
		'tinymce4' => array(
			'editor'  => '//iframe[@id="%s_ifr"]/ancestor::div[contains(@class,"mce-tinymce")][1]',
			'menubar' => '//div[contains(@class,"mce-menubar")]//button',
			'button'  => '//div[contains(@class,"mce-toolbar")]//div[@aria-label="%s"]//button',
			'styles'  => '//div[contains(@class,"mce-toolbar")]//button[normalize-space(.)="Formats"]',
			'item'    => '//div[contains(concat(" ",@class," ")," mce-menu-item ")][.//span[contains(@class,"mce-text") and normalize-space(.)="%s"]]',
			'items'   => '//div[contains(concat(" ",@class," ")," mce-menu ") and not(contains(@style,"display: none"))]//span[contains(@class,"mce-text")]',
			'dialog'  => '//div[contains(@class,"mce-window")]',
		),
		'hugerte'  => array(
			'editor'  => '//iframe[@id="%s_ifr"]/ancestor::div[contains(@class,"tox-hugerte")][1]',
			'menubar' => '//div[contains(@class,"tox-menubar")]//button',
			'button'  => '//div[contains(@class,"tox-toolbar")]//button[@aria-label="%s"]',
			'styles'  => '//div[contains(@class,"tox-toolbar")]//button[contains(@class,"tox-tbtn--bespoke")]',
			'item'    => '//div[contains(@class,"tox-collection__item")][.//div[contains(@class,"tox-collection__item-label") and normalize-space(.)="%s"]]',
			'items'   => '//div[contains(@class,"tox-menu")]//div[contains(@class,"tox-collection__item-label")]',
			'dialog'  => '//div[contains(@class,"tox-dialog")]',
		),
	);

	/**
	 * @return array[] every engine, each a folder name under the plugin's engines/, as a case
	 */
	protected function engines()
	{
		return array(array('engine' => 'tinymce4'), array('engine' => 'hugerte'));
	}

	/**
	 * @param array[] $cases
	 * @return array[] each of $cases under every engine
	 */
	protected function underEveryEngine(array $cases)
	{
		$under = array();

		foreach ($this->engines() as $engine)
		{
			foreach ($cases as $case)
			{
				$under[] = $engine + $case;
			}
		}

		return $under;
	}

	/**
	 * Has the site run the engine the running case names, or TinyMCE 4 where it names none, until {@see \Helper\ForumFixture::restoreSitePrefs()}; call it from a Cest's _before(), before a page loads.
	 *
	 * @param \WebDriverTester|\AcceptanceTester $I
	 * @param \Codeception\Scenario $scenario
	 * @return void
	 */
	protected function haveTheCasesEngine($I, \Codeception\Scenario $scenario)
	{
		$case = $scenario->current('example');
		$this->haveEngine($I, isset($case['engine']) ? $case['engine'] : 'tinymce4');
	}

	/**
	 * Has the site run $engine from the next page on, until {@see \Helper\ForumFixture::restoreSitePrefs()}.
	 *
	 * @param \WebDriverTester|\AcceptanceTester $I
	 * @param string $engine a folder name under the plugin's engines/
	 * @return void
	 */
	protected function haveEngine($I, $engine)
	{
		$I->havePluginPrefUntilAfter('tinymce4', 'engine', $engine);
	}

	/**
	 * Has the site's theme give the main administrator's editors a template of its own until the test ends; call it before a page loads.
	 *
	 * @param \WebDriverTester $I
	 * @param string $says what the template's root element holds
	 * @return void
	 */
	protected function haveThemeEditorTemplate(\WebDriverTester $I, $says)
	{
		$I->haveSiteTheme('bootstrap5');
		$I->writeAppFile('e107_themes/bootstrap5/templates/tinymce/mainadmin.xml', '<?xml version="1.0"?><tinymce name="Theme" version="4">'.$says.'</tinymce>');
	}

	/**
	 * Open a page under $engine and wait for the editor on it.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine a folder name under the plugin's engines/
	 * @param string $address
	 * @param string $id the editor area's id
	 * @return void
	 */
	protected function openEditorUnder(\WebDriverTester $I, $engine, $address, $id)
	{
		$this->haveEngine($I, $engine);
		$I->amOnPage($address);
		$I->waitForEditor($id);
		$I->seeEditorEngine($engine);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $name a fixture of tests/_data/editor/corpus.php
	 * @return array the fixture, with the preferences it needs set until {@see \Helper\ForumFixture::restoreSitePrefs()} and the hosts its markup asks for declared
	 */
	protected function haveCorpusFixture(\WebDriverTester $I, $name)
	{
		$corpus = EditorCorpus::fixtures();
		$fixture = $corpus[$name];
		$needs = isset($fixture['needs']) ? $fixture['needs'] : array();

		foreach (isset($needs['prefs']) ? $needs['prefs'] : array() as $pref => $value)
		{
			$I->haveSitePrefUntilAfter($pref, $value);
		}

		foreach (isset($needs['outbound']) ? $needs['outbound'] : array() as $host)
		{
			$I->expectOutboundRequest($host);
		}

		return $fixture;
	}

	/**
	 * See what each engine would save equal, or, where tests/_data/editor/ledger.php keeps an entry under $key, HugeRTE save exactly that entry and TinyMCE 4 something else.
	 *
	 * @param \WebDriverTester $I
	 * @param string $key a fixture of tests/_data/editor/corpus.php, or the name of an action
	 * @param string[] $saved what each engine would save, by its folder name
	 * @return void
	 */
	protected function seeTheEnginesSaveAlikeOrAsTheLedgerSays(\WebDriverTester $I, $key, array $saved)
	{
		$ledger = EditorCorpus::ledger();

		if (!isset($ledger[$key]))
		{
			$I->assertSame($saved['tinymce4'], $saved['hugerte'], 'both engines would save the same for '.$key);
			return;
		}

		$I->assertSame($ledger[$key]['hugerte'], $saved['hugerte'], 'HugeRTE would save what the ledger keeps for '.$key);
		$I->assertNotSame($saved['tinymce4'], $saved['hugerte'], 'and the ledger keeps an entry only where the engines differ');
		$I->assertSame($ledger[$key]['serialisation_only'], self::markupOf($saved['tinymce4']) === self::markupOf($saved['hugerte']), 'and says whether '.$key.' differs only in how the same markup is written');
	}

	/**
	 * @param string $saved what an engine would save
	 * @return string its elements and text, whatever the order of an element's attributes, the blanks at the ends of their values and the white space between elements
	 */
	private static function markupOf($saved)
	{
		$document = new \DOMDocument();
		$reporting = libxml_use_internal_errors(true);
		$document->loadHTML('<?xml encoding="utf-8"?><body>'.str_replace(array('[html]', '[/html]'), '', $saved).'</body>');
		libxml_clear_errors();
		libxml_use_internal_errors($reporting);

		return self::markupOfNode($document->getElementsByTagName('body')->item(0));
	}

	/**
	 * @param \DOMNode $node
	 * @return string
	 */
	private static function markupOfNode(\DOMNode $node)
	{
		if (!$node instanceof \DOMElement)
		{
			return trim($node->nodeValue, " \t\r\n") === '' ? '' : $node->nodeValue;
		}

		$attributes = array();
		$inside = '';

		foreach ($node->attributes as $attribute)
		{
			$attributes[$attribute->nodeName] = trim($attribute->nodeValue);
		}

		foreach ($node->childNodes as $child)
		{
			$inside .= self::markupOfNode($child);
		}

		ksort($attributes);

		return '<'.$node->nodeName.' '.json_encode($attributes).'>'.$inside.'</'.$node->nodeName.'>';
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $body the item's body as stored
	 * @param string $extended its extended text as stored
	 * @return int the id of a news item the signed-in administrator can open and save
	 */
	protected function haveNewsItem(\WebDriverTester $I, $body, $extended = '')
	{
		return $I->haveNewsItem(array(
			'news_title'    => 'Editor fixture',
			'news_sef'      => 'editor-fixture',
			'news_body'     => $body,
			'news_extended' => $extended,
			'news_author'   => 1,
			'news_category' => 1,
		));
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @return string[] the titles on the editor's menubar, in order
	 */
	protected function grabEditorMenubar(\WebDriverTester $I, $engine, $id)
	{
		return $I->grabMultiple($this->inEditor($engine, $id, 'menubar'));
	}

	/**
	 * Opens a menu of the editor's menubar and leaves it open.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $menu its title
	 * @return string[] the labels of its items, in order
	 */
	protected function openEditorMenu(\WebDriverTester $I, $engine, $id, $menu)
	{
		$I->click($this->inEditor($engine, $id, 'menubar').'[normalize-space(.)="'.$menu.'"]');
		$I->waitForElementVisible(self::$drawn[$engine]['items'], 10);

		return $I->grabMultiple(self::$drawn[$engine]['items']);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $menu the menu's title
	 * @param string $item the item's label
	 * @return void
	 */
	protected function chooseFromEditorMenu(\WebDriverTester $I, $engine, $id, $menu, $item)
	{
		$this->openEditorMenu($I, $engine, $id, $menu);
		$I->click(self::$drawn[$engine]['items'].'[normalize-space(.)="'.$item.'"]');
	}

	/**
	 * Point at an item of an open menu, which opens the menu below it.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $item the item's label
	 * @return void
	 */
	protected function pointAtEditorMenuItem(\WebDriverTester $I, $engine, $item)
	{
		$I->waitForElementVisible(sprintf(self::$drawn[$engine]['item'], $item), 10);
		$I->moveMouseOver(sprintf(self::$drawn[$engine]['item'], $item));
	}

	/**
	 * Choose from the menu below an item of the menu that is open.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $group the item's label
	 * @param string $item the label of the item below it
	 * @return void
	 */
	protected function chooseFromEditorSubmenu(\WebDriverTester $I, $engine, $group, $item)
	{
		$this->pointAtEditorMenuItem($I, $engine, $group);
		$this->pointAtEditorMenuItem($I, $engine, $item);
		$I->click(sprintf(self::$drawn[$engine]['item'], $item));
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $group the label of a group in the toolbar's list of styles
	 * @param string $style the label of a style in it
	 * @return void
	 */
	protected function chooseEditorStyle(\WebDriverTester $I, $engine, $id, $group, $style)
	{
		$I->click($this->inEditor($engine, $id, 'styles'));
		$this->chooseFromEditorSubmenu($I, $engine, $group, $style);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $label the button's tooltip
	 * @return void
	 */
	protected function pressEditorButton(\WebDriverTester $I, $engine, $id, $label)
	{
		$I->click($this->inEditor($engine, $id, 'button', $label));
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
	protected function openMediaManager(\WebDriverTester $I, $engine, $id, $label)
	{
		$frame = $this->editorDialog($engine).'//iframe';

		$this->pressEditorButton($I, $engine, $id, $label);
		$I->waitForElementVisible($frame, 10);
		$I->switchToIFrame($frame);
		$I->waitForElementVisible('#etrigger-submit', 20);
	}

	/**
	 * Insert $bbcode through Insert > e107 BBcode.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $bbcode
	 * @return void
	 */
	protected function insertBbcode(\WebDriverTester $I, $engine, $id, $bbcode)
	{
		$dialog = $this->editorDialog($engine);

		$this->chooseFromEditorMenu($I, $engine, $id, 'Insert', 'e107 BBcode');
		$I->waitForElementVisible($dialog.'//input', 10);
		$I->fillField($dialog.'//input', $bbcode);
		$I->click($dialog.'//button[normalize-space(.)="Ok"]');
		$I->waitForElementNotVisible($dialog, 10);
	}

	/**
	 * Has the media manager offer a video, and declares the request its video dialog's page has the server make.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	protected function haveVideoInTheMediaManager(\WebDriverTester $I)
	{
		$I->expectOutboundRequest('www.googleapis.com');
		$I->haveMediaItem(array('media_type' => 'video/mp4', 'media_name' => 'Editor video', 'media_category' => 'news', 'media_url' => '{e_MEDIA}videos/editor-video.mp4'));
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
	protected function pickFromMediaManager(\WebDriverTester $I, $engine, $id, $label)
	{
		$this->openMediaManager($I, $engine, $id, $label);
		$I->click('.tab-pane.active .e-media-select');
		$I->click('#etrigger-submit');
		$I->switchToIFrame();
		$I->waitForElementNotVisible($this->editorDialog($engine), 10);
	}

	/**
	 * @param string $engine
	 * @return string XPath to the dialog the editor has open
	 */
	protected function editorDialog($engine)
	{
		return self::$drawn[$engine]['dialog'];
	}

	/**
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @param string $part a key of {@see EditorEngineCases::$drawn}
	 * @param string $label what the part's %s stands for
	 * @return string XPath to that part of that editor
	 */
	private function inEditor($engine, $id, $part, $label = '')
	{
		return sprintf(self::$drawn[$engine]['editor'], $id).sprintf(self::$drawn[$engine][$part], $label);
	}
}
