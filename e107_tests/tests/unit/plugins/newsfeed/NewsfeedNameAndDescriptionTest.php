<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A feed's name and description render through {@see newsfeedClass::renderFeedName()} and {@see newsfeedClass::renderFeedDescription()}, the same in the feed view as in the list.
 *
 * @group plugins
 */
class NewsfeedNameAndDescriptionTest extends \Codeception\Test\Unit
{
	use \Test\NewsfeedsFromCache;

	/** @var array<string, mixed> stored data of a feed that offers no items */
	private $emptyFeed = array('channel' => array('title' => 'Channel', 'link' => 'https://example.test/'), 'items' => array());

	protected function _before()
	{
		$this->holdNewsfeeds();
	}

	protected function _after()
	{
		$this->releaseNewsfeeds();
	}

	public function testAFeedNameShowsALanguageConstantAsWritten()
	{
		$this->assertSame('LAN_SEARCH', (new newsfeedClass)->renderFeedName(array('newsfeed_name' => 'LAN_SEARCH')));
	}

	public function testAFeedNameShowsAShortcodeAsWritten()
	{
		$html = (new newsfeedClass)->renderFeedName(array('newsfeed_name' => 'Partner {SITENAME}'));

		$this->assertSame(1, preg_match('/^Partner (\{|&#123;)SITENAME(\}|&#125;)$/', $html), $html);
	}

	public function testADescriptionIsEncodedOnce()
	{
		$html = (new newsfeedClass)->renderFeedDescription(array('newsfeed_description' => "<b>R&amp;D</b> & 'more'"));

		$this->assertSame('&lt;b&gt;R&amp;D&lt;/b&gt; &amp; &#039;more&#039;', $html);
	}

	/**
	 * @dataProvider descriptions
	 * @param string $stored
	 * @param string $shown
	 */
	public function testADescriptionShowsUnlessItIsEmptyOrStillWaitingForTheFeeds($stored, $shown)
	{
		$this->assertSame($shown, (new newsfeedClass)->renderFeedDescription(array('newsfeed_description' => $stored)));
	}

	/**
	 * @return array<string, array{string, string}> what newsfeed_description holds, and what it renders as
	 */
	public function descriptions()
	{
		return array(
			'empty'                       => array('', ''),
			'waiting for the first fetch' => array('default', ''),
			'zero'                        => array('0', '0'),
		);
	}

	public function testAThemesFeedViewTemplateShowsTheNameAndDescriptionAsTheListDoes()
	{
		$GLOBALS['NEWSFEED_MAIN_START'] = '[{FEEDNAME}|{FEEDDESCRIPTION}]';
		$feeds = $this->newsfeedsFromCache(array(4243 => array(array('newsfeed_name' => 'LAN_SEARCH'), $this->emptyFeed)));

		$info = $feeds->newsfeedInfo(4243, 'main');

		$this->assertSame(1, preg_match('#>LAN_SEARCH</a>\|\]#', $info['text']), $info['text']);
	}

	public function testTheCaptionOfOneFeedNamesThatFeed()
	{
		$feeds = $this->newsfeedsFromCache(array(
			4243 => array(array('newsfeed_name' => 'First feed'), $this->emptyFeed),
			4244 => array(array('newsfeed_name' => 'Second feed'), $this->emptyFeed),
		));

		foreach(array(4243 => 'First feed ', 4244 => 'Second feed ') as $id => $caption)
		{
			$info = $feeds->newsfeedInfo($id, 'main');

			$this->assertStringStartsWith($caption, $info['title']);
		}
	}
}
