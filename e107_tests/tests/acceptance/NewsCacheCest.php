<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * With the content cache on, the news pages, the Other News menus and the tag cloud stop showing an item once it ends or an administrator sets it to No One.
 */
class NewsCacheCest
{
	use \Test\AdminListPosting;

	const LIST_PATH = '/e107_admin/newspost.php?mode=main&action=list';
	const SELECTION = 'news_selected';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('tagcloud');
		$I->haveInDatabase('e107_menus', \Test\Rows::menu(array('menu_name' => 'tagcloud_menu', 'menu_path' => 'tagcloud/', 'menu_location' => 1, 'menu_order' => 11)));
		$I->haveInDatabase('e107_menus', \Test\Rows::menu(array('menu_name' => 'other_news_menu', 'menu_path' => 'news/', 'menu_location' => 1, 'menu_order' => 9)));
		$I->haveInDatabase('e107_menus', \Test\Rows::menu(array('menu_name' => 'other_news2_menu', 'menu_path' => 'news/', 'menu_location' => 1, 'menu_order' => 10)));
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

	public function anItemSetToNoOneInPlaceLeavesTheNewsMenus(AcceptanceTester $I)
	{
		$this->seeTheNewsMenusDropAnItemSetToNoOne($I, function ($id) use ($I)
		{
			$this->setClassInPlace($I, $id, '255');
		});
	}

	public function anItemSetToNoOneByABatchLeavesTheNewsMenus(AcceptanceTester $I)
	{
		$this->seeTheNewsMenusDropAnItemSetToNoOne($I, function ($id) use ($I)
		{
			$this->sendBatch($I, self::LIST_PATH, 'news_class__255', $id);
		});
	}

	public function aCachedNewsPageIsNotServedOnceItsItemEnds(AcceptanceTester $I)
	{
		$id = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('NewsCachePageEnding', array('news_body' => 'NewsCachePageEndingBody', 'news_end' => time() + 3600)));

		$I->amOnPage('/news.php?extend.'.$id);
		$I->seeInSource('NewsCachePageEndingBody');

		$I->updateInDatabase('e107_news', array('news_end' => time() - 30), array('news_id' => $id));
		$I->backdateContentCache(120);

		$I->amOnPage('/news.php?extend.'.$id);
		$I->dontSeeInSource('NewsCachePageEndingBody');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param callable $setToNoOne takes the news_id, and sets that item to No One as an administrator
	 * @return void
	 */
	private function seeTheNewsMenusDropAnItemSetToNoOne(AcceptanceTester $I, $setToNoOne)
	{
		$id = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('NewsCacheOtherNoOne', array('news_render_type' => '2,3', 'news_meta_keywords' => 'NewsCacheNoOneTag')));
		$I->haveInDatabase('e107_news', \Test\Rows::publishedNews('NewsCacheOtherKept', array('news_render_type' => '2,3', 'news_meta_keywords' => 'NewsCacheKeptTag', 'news_datestamp' => time() - 120)));

		$I->amOnPage('/search.php');
		$I->seeInSource('NewsCacheOtherNoOne');
		$I->seeInSource('NewsCacheOtherKept');
		$I->seeInSource('NewsCacheNoOneTag');
		$I->seeInSource('NewsCacheKeptTag');

		$I->loginAsAdmin();
		call_user_func($setToNoOne, $id);
		$I->seeInDatabase('e107_news', array('news_id' => $id, 'news_class' => '255'));

		$I->resetAllCookies();
		$I->amOnPage('/search.php');
		$I->seeInSource('NewsCacheOtherKept');
		$I->dontSeeInSource('NewsCacheOtherNoOne');
		$I->seeInSource('NewsCacheKeptTag');
		$I->dontSeeInSource('NewsCacheNoOneTag');
	}

	/**
	 * Sets news_class through the admin list's inline editor.
	 *
	 * @param AcceptanceTester $I
	 * @param int $id
	 * @param string $class
	 * @return void
	 */
	private function setClassInPlace(AcceptanceTester $I, $id, $class)
	{
		$I->amOnPage(self::LIST_PATH);

		$matches = array();
		if(!preg_match('/data-token=[\'"]([^\'"]+)[\'"]/', $I->grabPageSource(), $matches))
		{
			throw new \RuntimeException('No inline-edit data-token on '.self::LIST_PATH);
		}

		$I->sendPostRequest('/e107_admin/newspost.php?mode=main&action=inline&id='.$id.'&ajax_used=1', array(
			'name'    => 'news_class',
			'value'   => $class,
			'pk'      => $id,
			'token'   => $matches[1],
			'e-token' => $this->tokenFor($I, self::LIST_PATH),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $route
	 * @return string
	 */
	protected function tokenFor(AcceptanceTester $I, $route)
	{
		return $I->grabFreshAdminToken($route);
	}
}
