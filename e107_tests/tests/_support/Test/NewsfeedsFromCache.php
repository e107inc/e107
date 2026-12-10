<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107;

/**
 * Newsfeeds served from the cache as a feed inside its update interval is, so that no test fetches one; {@see NewsfeedsFromCache::releaseNewsfeeds()} puts everything back.
 */
trait NewsfeedsFromCache
{
	/** @var array plug_installed and the feed view's template globals as they were found */
	private $heldNewsfeedState = array();

	/** @var int[] the feeds whose data a test cached */
	private $cachedNewsfeeds = array();

	/**
	 * Marks the plugin installed, loads its class and language, and empties the feed view's templates, which newsfeed.php loads before it renders.
	 *
	 * @return void
	 */
	protected function holdNewsfeeds()
	{
		$this->heldNewsfeedState = array('plug_installed' => e107::getConfig()->get('plug_installed'));

		foreach(array('NEWSFEED_MAIN_START', 'NEWSFEED_MAIN', 'NEWSFEED_MAIN_END') as $template)
		{
			$this->heldNewsfeedState[$template] = isset($GLOBALS[$template]) ? $GLOBALS[$template] : null;
			$GLOBALS[$template] = '';
		}

		e107::getConfig()->setPref('plug_installed/newsfeed', '2.0');
		e107::includeLan(e_PLUGIN.'newsfeed/languages/'.e_LANGUAGE.'_newsfeed.php');
		require_once(e_PLUGIN.'newsfeed/newsfeed_functions.php');
	}

	/**
	 * @return void
	 */
	protected function releaseNewsfeeds()
	{
		foreach($this->cachedNewsfeeds as $id)
		{
			e107::getCache()->clear(NEWSFEED_NEWS_CACHE_TAG.$id);
		}
		$this->cachedNewsfeeds = array();

		e107::getConfig()->set('plug_installed', $this->heldNewsfeedState['plug_installed']);
		unset($this->heldNewsfeedState['plug_installed']);

		foreach($this->heldNewsfeedState as $template => $value)
		{
			$GLOBALS[$template] = $value;
		}
		$this->heldNewsfeedState = array();
	}

	/**
	 * @param array<int, array{0: array<string, mixed>, 1: array<string, mixed>}> $feeds feed id => array(the newsfeed row's fields that differ from an active feed's defaults, the feed data stored for it)
	 * @return \newsfeedClass listing those feeds, each with its data in the cache
	 */
	protected function newsfeedsFromCache($feeds)
	{
		$newsfeeds = new \newsfeedClass;
		$newsfeeds->validFeedList = true;

		foreach($feeds as $id => $feed)
		{
			$json = e107::serialize($feed[1], 'json');
			e107::getCache()->set(NEWSFEED_NEWS_CACHE_TAG.$id, $json, true);
			$this->cachedNewsfeeds[] = $id;

			$newsfeeds->feedList[$id] = array_merge(array(
				'newsfeed_id'          => $id,
				'newsfeed_name'        => 'Partner feed',
				'newsfeed_url'         => 'https://example.test/feed.xml',
				'newsfeed_timestamp'   => time(),
				'newsfeed_description' => 'default',
				'newsfeed_image'       => 'default::5::5',
				'newsfeed_active'      => 3,
				'newsfeed_updateint'   => 3600,
			), $feed[0]);
			$newsfeeds->newsList[$id] = array('newsfeed_timestamp' => time(), 'newsfeed_data' => $json);
		}

		return $newsfeeds;
	}
}
