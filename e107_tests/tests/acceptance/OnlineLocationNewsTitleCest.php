<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The online page names a news item a member is commenting on only when a news page would show that item.
 */
class OnlineLocationNewsTitleCest
{
	const MEMBER = 'onlinenewsmember';

	/** @var int[] news_id by current, scheduled, ended and noone */
	private $items = array();

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('track_online', 1);
		foreach(array(
			'current'   => array(),
			'scheduled' => array('news_start' => time() + 86400),
			'ended'     => array('news_end' => time() - 86400),
			'noone'     => array('news_class' => '0,255'),
		) as $which => $columns)
		{
			$this->items[$which] = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('OnlineNewsTitle-'.$which, $columns));
		}
		$I->haveMember(self::MEMBER, self::MEMBER);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function theOnlinePageNamesOnlyAnItemANewsPageShows(AcceptanceTester $I)
	{
		foreach($this->items as $which => $id)
		{
			$I->loginAsMember(self::MEMBER, self::MEMBER);
			$I->stopFollowingRedirects();
			$I->amOnPage('/comment.php?x.php.comment.news.'.$id);
			$I->startFollowingRedirects();

			$I->resetAllCookies();
			$I->amOnPage('/online.php');
			$I->seeInSource(self::MEMBER);

			if($which === 'current')
			{
				$I->seeInSource('OnlineNewsTitle-current');
			}
			else
			{
				$I->dontSeeInSource('OnlineNewsTitle-'.$which);
			}
		}
	}
}
