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
	/** @var string[][] by engine: XPath to the editor whose frame has the id in %s, and to its menubar, toolbar, open menu and open dialog */
	private static $drawn = array(
		'tinymce4' => array(
			'editor'  => '//iframe[@id="%s_ifr"]/ancestor::div[contains(@class,"mce-tinymce")][1]',
			'menubar' => '//div[contains(@class,"mce-menubar")]//button',
			'button'  => '//div[contains(@class,"mce-toolbar")]//div[@aria-label="%s"]//button',
			'items'   => '//div[contains(concat(" ",@class," ")," mce-menu ") and not(contains(@style,"display: none"))]//span[contains(@class,"mce-text")]',
			'dialog'  => '//div[contains(@class,"mce-window")]',
		),
		'hugerte'  => array(
			'editor'  => '//iframe[@id="%s_ifr"]/ancestor::div[contains(@class,"tox-hugerte")][1]',
			'menubar' => '//div[contains(@class,"tox-menubar")]//button',
			'button'  => '//div[contains(@class,"tox-toolbar")]//button[@aria-label="%s"]',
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
	 * @param \WebDriverTester $I
	 * @param string $engine a folder name under the plugin's engines/
	 * @return void
	 */
	protected function haveEngine(\WebDriverTester $I, $engine)
	{
		$I->havePluginPrefUntilAfter('tinymce4', 'engine', $engine);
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
