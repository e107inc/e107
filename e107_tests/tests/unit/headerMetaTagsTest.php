<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The site's description and keywords from Meta Tags, as the head of a front-end page prints them.
 */
class headerMetaTagsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	const PAGE = 'contact.php';

	const DESCRIPTION = 'He said "hi" & <b>left</b>, didn\'t he?';

	const KEYWORDS = 'news,"quoted",<b>bold</b>';

	public function testTheSiteDescriptionAndKeywordsAreTheContentOfTheirTags()
	{
		$page = $this->page(self::DESCRIPTION, self::KEYWORDS);

		$this->assertSame(array(self::DESCRIPTION), $this->contentOf($page, 'description'));
		$this->assertSame(array(self::KEYWORDS), $this->contentOf($page, 'keywords'));
	}

	public function testAPlainDescriptionAndKeywordsPrintAsBefore()
	{
		$page = $this->page('A site about e107', 'e107,cms');

		$this->assertStringContainsString('<meta name="description" content="A site about e107" />', $page);
		$this->assertStringContainsString('<meta name="keywords" content="e107,cms" />', $page);
	}

	public function testAThemeMergingThePagesOwnTagsPrintsTheSiteDescriptionAndKeywordsAsText()
	{
		$page = $this->page(self::DESCRIPTION, self::KEYWORDS, "define('META_DESCRIPTION', 'The page'); define('META_KEYWORDS', 'page'); ", array('META_MERGE' => true));

		$this->assertSame(array(self::DESCRIPTION.' The page'), $this->contentOf($page, 'description'));
		$this->assertSame(array(self::KEYWORDS.',page'), $this->contentOf($page, 'keywords'));
	}

	/**
	 * @param string $description
	 * @param string $keywords
	 * @param string $seed PHP run once the site's tags are set
	 * @param array $constants name => value, defined before the boot
	 * @return string the page as served
	 */
	private function page($description, $keywords, $seed = '', array $constants = array())
	{
		$set = "e107::getConfig()->setPref('meta_description/'.e_LANGUAGE, ".var_export($description, true)."); ";
		$set .= "e107::getConfig()->setPref('meta_keywords/'.e_LANGUAGE, ".var_export($keywords, true)."); ";

		$page = $this->renderInBootedCli(self::PAGE, $set.$seed, '', $constants);

		$this->assertStringContainsString('</head>', $page, "the page printed no head:\n".$page);

		return $page;
	}

	/**
	 * @param string $page
	 * @param string $name
	 * @return array the content of every meta tag of that name
	 */
	private function contentOf($page, $name)
	{
		return $this->attributesOf($page, "//meta[@name='".$name."']/@content");
	}
}
