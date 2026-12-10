<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * With the content cache on, a cached news reader answers as a fresh one would once the clock starts or ends an item.
 */
class NewsCachedReadersTest extends \Test\Unit
{
	use \Test\NewsRows;
	use \Test\SitelinkRows;

	const LINK_CATEGORY = 96;

	/** @var bool */
	private $cacheWasActive;

	/** @var string */
	private $marker;

	/** @var int category_id of the category the items are planted in */
	private $category;

	protected function _before()
	{
		require_once(e_HANDLER.'news_class.php');

		$this->marker = uniqid('NewsCachedReadersTest', false);
		$this->category = (int) e107::getDb()->createQueryBuilder()->insert('news_category')->insertGetId(array(
			'category_name'             => $this->marker,
			'category_sef'              => strtolower($this->marker),
			'category_meta_description' => '',
		));
		$this->assertNotEmpty($this->category, 'could not plant the news category this test needs');

		require_once(e_HANDLER.'sitelinks_class.php');
		$link = self::linkRow(array(
			'link_name'     => $this->marker,
			'link_url'      => '',
			'link_category' => self::LINK_CATEGORY,
			'link_function' => 'news::last_ten',
		));
		unset($link['link_id']);
		e107::getDb()->createQueryBuilder()->insert('links')->insertGetId($link);

		$this->cacheWasActive = e107::getCache()->UserCacheActive;
		e107::getCache()->UserCacheActive = true;
		e107::getCache()->clearAll('content');
	}

	protected function _after()
	{
		e107::getCache()->clearAll('content');
		e107::getCache()->UserCacheActive = $this->cacheWasActive;
		e107::getDb()->createQueryBuilder()->delete('news_category')->where('category_id', $this->category)->execute();
		e107::getDb()->createQueryBuilder()->delete('links')->where('link_category', self::LINK_CATEGORY)->execute();
		$this->removeNewsItems();
	}

	/**
	 * @return array[] reader, the news columns that put an item in it, and whether it caches only when it lists something
	 */
	public function readers()
	{
		$firstOfThisMonth = mktime(0, 0, 1, (int) date('n'), 1, (int) date('Y'));

		return array(
			'other news'           => array('other_news', array('news_render_type' => '2'), true),
			'other news 2'         => array('other_news2', array('news_render_type' => '3'), true),
			'latest news'          => array('latest', array(), false),
			'news categories'      => array('categories_sc', array(), false),
			'news categories menu' => array('categories_menu', array(), false),
			'news grid'            => array('grid', array(), false),
			'months'               => array('months', array('news_datestamp' => mktime(12, 0, 0, 6, 15, 2003)), false),
			'blog calendar'        => array('blogcalendar', array('news_datestamp' => $firstOfThisMonth), false),
			'last ten news links'  => array('sitelinks', array(), false),
		);
	}

	/**
	 * @return array[] the date column, when the entry was written in seconds after that date, and whether it is served
	 */
	public function entriesAroundADate()
	{
		return array(
			'written within a minute after an item ended'          => array('news_end', 59, false),
			'written a minute after an item ended'                 => array('news_end', 60, true),
			'written within a minute after an item came into view' => array('news_start', 60, false),
			'written a minute after an item came into view'        => array('news_start', 61, true),
		);
	}

	/**
	 * @dataProvider entriesAroundADate
	 * @param string $column
	 * @param int $writtenAfter
	 * @param bool $served
	 */
	public function testAnEntryIsServedOnlyIfWrittenAMinuteAfterTheLastDateToPass($column, $writtenAfter, $served)
	{
		$date = time() - 120;
		$this->haveNewsItem($this->marker.'-dated', array($column => $date));

		$cache = e107::getCache();
		for($tries = 0; $tries < 3; $tries++)
		{
			$second = time();
			$cache->set('nq_NewsCachedReadersTest', 'entry');
			touch($cache->cache_fname('nq_NewsCachedReadersTest'), $date + $writtenAfter);
			$entry = $cache->retrieve('nq_NewsCachedReadersTest', e_news_item::cacheAge($cache, e107::getDb()));

			if(time() === $second)
			{
				break;
			}
		}

		$this->assertLessThan(3, $tries, 'the clock ticked between cacheAge() and retrieve() on every try');
		$this->assertSame($served ? 'entry' : false, $entry);
	}

	public function testWithTheCacheOffTheCallersOwnLimitStands()
	{
		$this->haveNewsItem($this->marker.'-ended', array('news_end' => time() - 30));
		e107::getCache()->UserCacheActive = false;

		$this->assertSame(5, e_news_item::cacheAge(e107::getCache(), e107::getDb(), 5));
	}

	/**
	 * @dataProvider readers
	 * @param string $reader
	 * @param array $columns
	 * @param bool $cachesOnlyAList
	 */
	public function testACachedReaderDropsAnItemOnceItsEndDatePasses($reader, array $columns, $cachesOnlyAList)
	{
		$id = $this->haveItemIn($columns, array('news_end' => time() + 3600), $cachesOnlyAList);
		$withItem = $this->render($reader);

		e107::getDb()->createQueryBuilder()->update('news')->set('news_end', time() - 30)->where('news_id', $id)->execute();

		$this->assertTheCacheAnswersAsAFreshRender($reader, $withItem);
	}

	/**
	 * @dataProvider readers
	 * @param string $reader
	 * @param array $columns
	 * @param bool $cachesOnlyAList
	 */
	public function testACachedReaderTakesUpAnItemOnceItsStartDatePasses($reader, array $columns, $cachesOnlyAList)
	{
		$id = $this->haveItemIn($columns, array('news_start' => time() + 3600), $cachesOnlyAList);
		$withoutItem = $this->render($reader);

		e107::getDb()->createQueryBuilder()->update('news')->set('news_start', time() - 30)->where('news_id', $id)->execute();

		$this->assertTheCacheAnswersAsAFreshRender($reader, $withoutItem);
	}

	/**
	 * @dataProvider readers
	 * @param string $reader
	 * @param array $columns
	 * @param bool $cachesOnlyAList
	 */
	public function testACachedReaderAnswersAsTheRenderThatWroteTheEntry($reader, array $columns, $cachesOnlyAList)
	{
		$this->haveItemIn($columns, array(), $cachesOnlyAList);
		$written = $this->render($reader);

		$this->assertNotEmpty(glob(e_CACHE_CONTENT.'C_*.cache.php'), 'the reader wrote no entry to answer from');
		$this->assertSame($written, $this->render($reader));
	}

	/**
	 * @param array $columns the news columns that put an item in the reader
	 * @param array $dates the item's start or end date
	 * @param bool $cachesOnlyAList whether to plant first an item that stays listed, so that the reader has something to cache
	 * @return int news_id of the item
	 */
	private function haveItemIn(array $columns, array $dates, $cachesOnlyAList)
	{
		$columns += array('news_category' => $this->category, 'news_datestamp' => time() + 3600);
		if($cachesOnlyAList)
		{
			$this->haveNewsItem($this->marker.'-listed', array('news_datestamp' => $columns['news_datestamp'] - 100) + $columns);
		}

		return $this->haveNewsItem($this->marker.'-dated', $dates + $columns);
	}

	/**
	 * Back-dates every cached entry to before the item's date passed, renders through the cache, then renders afresh.
	 *
	 * @param string $reader
	 * @param string $beforeTheDatePassed what the reader gave while the item's old dates held
	 * @return void
	 */
	private function assertTheCacheAnswersAsAFreshRender($reader, $beforeTheDatePassed)
	{
		\Test\ContentCache::backdate(e_CACHE_CONTENT, 120);
		$throughTheCache = $this->render($reader);

		e107::getCache()->clearAll('content');
		$fresh = $this->render($reader);

		$this->assertNotSame($beforeTheDatePassed, $fresh, 'the item made no difference to this reader');
		$this->assertSame($fresh, $throughTheCache);
	}

	/**
	 * @param string $reader
	 * @return string
	 */
	private function render($reader)
	{
		switch($reader)
		{
			case 'other_news':
				return e107::getMenu()->renderMenu('news', 'other_news_menu', '', true);
			case 'other_news2':
				return e107::getMenu()->renderMenu('news', 'other_news2_menu', '', true);
			case 'latest':
				return e107::getMenu()->renderMenu('news', 'latestnews_menu', '', true);
			case 'categories_sc':
				return e107::getParser()->parseTemplate('{NEWS_CATEGORIES}', true);
			case 'categories_menu':
				return e107::getMenu()->renderMenu('news', 'news_categories_menu', '', true);
			case 'grid':
				$news = new news();

				return $news->render_newsgrid(array('count' => 10, 'layout' => 'col-md-4'));
			case 'months':
				return e107::getMenu()->renderMenu('news', 'news_months_menu', 'year=2003 6', true);
			case 'blogcalendar':
				return e107::getMenu()->renderMenu('blogcalendar_menu', 'blogcalendar_menu', '', true);
			case 'sitelinks':
				return self::withParserGlobal(function ()
				{
					$links = new sitelinks();

					return $links->get(self::LINK_CATEGORY);
				});
		}

		$this->fail('no such reader: '.$reader);

		return '';
	}
}
