<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The blog calendar's archive page links a guest only to the days of news items a news page would show.
 */
class BlogCalendarArchiveVisibilityCest
{
	public function aDayIsLinkedOnlyForAnItemANewsPageShows(AcceptanceTester $I)
	{
		$this->haveNews($I, 'current', mktime(12, 0, 0, 6, 15, 2003), array());
		$this->haveNews($I, 'scheduled', mktime(12, 0, 0, 6, 10, 2003), array('news_start' => time() + 86400));
		$this->haveNews($I, 'ended', mktime(12, 0, 0, 6, 11, 2003), array('news_end' => time() - 86400));
		$this->haveNews($I, 'noone', mktime(12, 0, 0, 6, 12, 2003), array('news_class' => '0,255'));

		$I->amOnPage('/e107_plugins/blogcalendar_menu/archive.php?year.2003');

		$I->seeInSource('20030615');
		$I->dontSeeInSource('20030610');
		$I->dontSeeInSource('20030611');
		$I->dontSeeInSource('20030612');
	}

	public function theYearListStartsAtTheFirstItemANewsPageShows(AcceptanceTester $I)
	{
		$this->haveNews($I, 'members-1990', mktime(12, 0, 0, 6, 15, 1990), array('news_class' => '253'));
		$this->haveNews($I, 'public-1991', mktime(12, 0, 0, 6, 15, 1991), array());

		$I->amOnPage('/e107_plugins/blogcalendar_menu/archive.php?year.1991');

		$I->seeInSource('archive.php?year.1991');
		$I->dontSeeInSource('archive.php?year.1990');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $which how the item differs from a published one everybody can read
	 * @param int $datestamp the day the archive files it under
	 * @param array $columns the news columns that make it differ
	 * @return int news_id
	 */
	private function haveNews(AcceptanceTester $I, $which, $datestamp, array $columns)
	{
		return $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('BlogCalendarArchive-'.$which, array('news_datestamp' => $datestamp) + $columns));
	}
}
