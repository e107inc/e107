<?php
/*
 * Copyright e107 Inc e107.org, Licensed under GNU GPL (http://www.gnu.org/licenses/gpl.txt)
 */

class news_classTest extends \Test\Unit
{
	/** @var news */
	protected $news;

	protected function _before()
	{
		try
		{
			$this->news = $this->make('news');
		}
		catch (Exception $e)
		{
			$this->fail($e->getMessage());
		}
	}

	/**
	 * Regression for issue #5649: render_newsgrid() must tolerate an array
	 * caption that has no key matching e_LANGUAGE. Before the fix the array
	 * was passed straight to defined(), which raises TypeError on PHP 8+:
	 *   "defined(): Argument #1 ($constant_name) must be of type string,
	 *    array given".
	 */
	public function testRenderNewsgridDoesNotTypeErrorOnArrayCaptionMissingLanguageKey()
	{
		$parm = array(
			'caption' => array(
				// Intentionally omit e_LANGUAGE so the first array→string
				// resolution does not fire and the array reaches defined().
				'NotARealLanguage' => 'LAN_NEWSLATEST_MENU_TITLE',
			),
			'count' => 0,
		);

		// Defeat any cached result so we exercise the code path under test.
		$cacheKey = 'nq_news_grid_menu_'.md5(serialize($parm));
		e107::getCache()->clear($cacheKey);

		try
		{
			$this->news->render_newsgrid($parm);
		}
		catch (\TypeError $e)
		{
			if (strpos($e->getMessage(), 'defined()') !== false)
			{
				$this->fail('render_newsgrid() leaked an array into defined(): '.$e->getMessage());
			}
			throw $e;
		}

		self::assertTrue(true, 'render_newsgrid() returned without leaking an array into defined()');
	}

	public function testLoadingTheActiveCategoriesAgainInALaterSecondWritesNoFurtherSystemCacheEntry()
	{
		$cache = e107::getCache();
		$wasActive = $cache->SystemCacheActive;
		$cache->SystemCacheActive = true;
		$before = (array) glob(e_CACHE_CONTENT.'S_*.cache.php');

		try
		{
			(new e_news_category_tree())->loadActive();
			$second = time();
			$this->assertTrue(\Test\Poll::until(function () use ($second)
			{
				return time() !== $second;
			}, 2), 'the clock did not reach the next second');
			(new e_news_category_tree())->loadActive();
		}
		finally
		{
			$cache->SystemCacheActive = $wasActive;
		}

		$written = array_diff((array) glob(e_CACHE_CONTENT.'S_*.cache.php'), $before);
		array_map('unlink', $written);

		$this->assertLessThanOrEqual(1, count($written), 'each second wrote its own entry, so none is read back: '.implode(', ', array_map('basename', $written)));
	}
}
