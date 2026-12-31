<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The options save stores an option kept per language as it stores an option kept once, at the level of the administrator saving it.
 */
class adminUiMultilanPrefSaveTest extends \Codeception\Test\Unit
{
	use \Test\PostClasses;

	const POSTED = '<b onmouseover="adminUiMultilanPrefSaveTest()">Questions</b> &amp; answers';

	/**
	 * @return array whether the administrator saving may post HTML; none may post script
	 */
	public function savers()
	{
		return array(
			'one who may post HTML but not script' => array(true),
			'one who may post neither'             => array(false),
		);
	}

	/**
	 * @dataProvider savers
	 * @param bool $postsHtml
	 */
	public function testAnOptionKeptPerLanguageIsStoredAsOneKeptOnce($postsHtml)
	{
		$config = $this->savedAs($postsHtml ? e_UC_PUBLIC : e_UC_NOBODY, e_UC_NOBODY, self::POSTED);
		$stored = $config->getPref('page_title/'.e_LANGUAGE);

		self::assertSame($config->getPref('page_heading'), $stored);
		self::assertStringNotContainsString('onmouseover', $stored);
		self::assertSame('Titre', $config->getPref('page_title/Klingon'), 'the other languages have to be kept as they were');
	}

	/**
	 * @dataProvider savers
	 * @param bool $postsHtml
	 */
	public function testTheFirstSaveOfAnOptionThatWasKeptOnceStoresItPerLanguage($postsHtml)
	{
		$config = $this->savedAs($postsHtml ? e_UC_PUBLIC : e_UC_NOBODY, e_UC_NOBODY, self::POSTED, 'Kept once');

		self::assertSame($config->getPref('page_heading'), $config->getPref('page_title/'.e_LANGUAGE));
	}

	public function testAPlainTitlePrintsAsBefore()
	{
		$tp = e107::getParser();
		$stored = $this->savedAs(e_UC_PUBLIC, e_UC_NOBODY, "Questions & answers: what's \"new\"")->getPref('page_title/'.e_LANGUAGE);

		self::assertSame('Questions &amp; answers: what\'s "new"', $tp->toHTML($stored, true, 'TITLE'));
		self::assertSame('Questions &amp; answers: what\'s "new"', $tp->toHTML($stored, true));
	}

	/**
	 * @param int $html the class that may post HTML
	 * @param int $script the class that may post script
	 * @param string $posted the value posted for both options
	 * @param array|string $before what the option kept per language held
	 * @return AdminUiPrefsSaveMemoryPref the options as the save left them
	 */
	private function savedAs($html, $script, $posted, $before = array(e_LANGUAGE => 'Before', 'Klingon' => 'Titre'))
	{
		require_once(e_HANDLER.'admin_ui.php');
		require_once(__DIR__.'/fixtures/AdminUiPrefsSaveProbeFixture.php');

		$config = new AdminUiPrefsSaveMemoryPref('adminUiMultilanPrefSaveTest', '', array(
			'page_title'   => $before,
			'page_heading' => 'Before',
		), false);
		$config->setDataFields(array('page_title' => 'string', 'page_heading' => 'string'));

		$screen = new AdminUiPrefsSaveProbeFixture(array(
			'page_title'   => array('title' => 'Page Title', 'type' => 'text', 'multilan' => true),
			'page_heading' => array('title' => 'Page Heading', 'type' => 'text'),
		), array('page_title' => array(e_LANGUAGE => $posted), 'page_heading' => $posted), null, $config);

		$parser = e107::getParser();
		e107::setRegistry('core/e107/singleton/e_parse', new e_parse());

		try
		{
			$this->withPostClasses($html, $script, function () use ($screen)
			{
				$screen->PrefsSaveTrigger();
			});
		}
		finally
		{
			e107::setRegistry('core/e107/singleton/e_parse', $parser);
		}

		return $config;
	}
}
