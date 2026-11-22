<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * With the content cache on, a guest is not handed the tag cloud a member was shown.
 */
class TagcloudCacheClassCest
{
	const MEMBERS_TAG = 'TagcloudMembersOnlyTag';
	const PUBLIC_TAG = 'TagcloudPublicTag';
	const MEMBER = 'tagcloudmember';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('tagcloud');
		$I->haveInDatabase('e107_menus', \Test\Rows::menu(array(
			'menu_name'     => 'tagcloud_menu',
			'menu_path'     => 'tagcloud/',
			'menu_location' => 1,
			'menu_order'    => 9,
		)));
		$I->haveInDatabase('e107_news', \Test\Rows::publishedNews(self::PUBLIC_TAG, array('news_meta_keywords' => self::PUBLIC_TAG)));
		$I->haveInDatabase('e107_news', \Test\Rows::publishedNews(self::MEMBERS_TAG, array('news_meta_keywords' => self::MEMBERS_TAG, 'news_class' => '253')));
		$I->haveMember(self::MEMBER, self::MEMBER);
		$I->haveSitePrefUntilAfter('cachestatus', 1);
		$I->purgeContentCache();
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->purgeContentCache();
		$I->dropPluginProbe();
	}

	public function aGuestIsNotHandedTheCloudAMemberWasShown(AcceptanceTester $I)
	{
		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->amOnPage('/search.php');
		$I->seeInSource(self::MEMBERS_TAG);

		$I->resetAllCookies();
		$I->amOnPage('/search.php');
		$I->seeInSource(self::PUBLIC_TAG);
		$I->dontSeeInSource(self::MEMBERS_TAG);
	}
}
