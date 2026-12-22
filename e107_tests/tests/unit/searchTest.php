<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Covers the front-end search page, whose results caption is assembled in
 * search.php itself rather than in any handler.
 */
class searchTest extends \Test\Unit
{
	use \Helper\SearchPage;

	/** Long enough to clear the minimum search length, and matched by nothing. */
	const NO_MATCH_QUERY = 'zzqqxxnomatchzz';

	/**
	 * A v2.3 theme's search template may still print the switch, which no shipped template does (#7328).
	 */
	public function testAThemeTemplateMayStillPrintTheAdvancedSwitch()
	{
		$switch = self::echoedAfterPage($this->renderSearchPage('news', self::echoAfterPage("echo e107::getParser()->parseTemplate('{SEARCH_TYPE_SEL}', true, new search_front);")));

		self::assertSame(2, substr_count($switch, "name='adv'"), $switch);
		self::assertStringContainsString("data-target='search-advanced'", $switch);
	}

	/**
	 * The range clause is empty whenever nothing matched, and its two fixed spaces used to survive it.
	 *
	 * @see https://github.com/e107inc/e107/issues/6298
	 */
	public function testResultsCaptionDropsTheEmptyRangeClause()
	{
		e107::coreLan('search');

		$page = $this->renderSearchPage('news', '', array('q' => self::NO_MATCH_QUERY, 'r' => 0));

		self::assertStringContainsString(LAN_SEARCH_11.' '.LAN_SEARCH_13.' '.LAN_SEARCH_98, $page,
			"A search that matched nothing must still caption its own section, with one space between each word.\n".$page);
		self::assertStringNotContainsString(LAN_SEARCH_11.'  '.LAN_SEARCH_13, $page,
			"The caption must not keep the spaces that belonged to the range clause.\n".$page);
	}
}
