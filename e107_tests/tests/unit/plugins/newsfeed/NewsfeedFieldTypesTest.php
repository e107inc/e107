<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 */
class NewsfeedFieldTypesTest extends \Codeception\Test\Unit
{
	/** @var array<string, string> plug_installed as found, restored in {@see NewsfeedFieldTypesTest::_after()} */
	private $installed;

	/** @var int */
	private $feedId = 4242;

	protected function _before()
	{
		$this->installed = e107::getConfig()->get('plug_installed');
		e107::getConfig()->setPref('plug_installed/newsfeed', '2.0');
		e107::includeLan(e_PLUGIN.'newsfeed/languages/'.e_LANGUAGE.'_newsfeed.php');
		require_once(e_PLUGIN.'newsfeed/newsfeed_functions.php');
	}

	protected function _after()
	{
		e107::getCache()->clear(NEWSFEED_NEWS_CACHE_TAG.$this->feedId);
		e107::getConfig()->set('plug_installed', $this->installed);
	}

	public function testFieldsAFeedFilledWithTheWrongTypeRenderEmpty()
	{
		$wrong = array('a' => 'x');

		$html = $this->renderMenu(array(
			'channel'       => array('title' => $wrong, 'link' => $wrong, 'language' => $wrong, 'copyright' => $wrong, 'lastbuilddate' => $wrong, 'dc' => 'x'),
			'items'         => array(
				array('title' => $wrong, 'link' => $wrong, 'description' => $wrong, 'author' => $wrong),
				array('title' => 'Kept title', 'link' => 'https://example.test/kept', 'description' => 'Kept text'),
			),
			'channel_image' => array('link' => $wrong, 'url' => $wrong, 'title' => $wrong),
		));

		$this->assertStringContainsString("<a href='https://example.test/kept' rel='external'>Kept title</a>", $html);
		$this->assertStringContainsString('Kept text', $html);
	}

	public function testItemWithoutFieldsRendersEmpty()
	{
		$html = $this->renderMenu(array(
			'channel' => array('title' => 'Partner', 'link' => 'https://example.test/'),
			'items'   => array(array(), array('title' => 'Kept title', 'link' => 'https://example.test/kept')),
		));

		$this->assertStringContainsString("<a href='' rel='external'></a>", $html);
		$this->assertStringContainsString("<a href='https://example.test/kept' rel='external'>Kept title</a>", $html);
	}

	public function testChannelWithoutItsOwnLinkLinksToTheFeed()
	{
		$html = $this->renderMenu(array('channel' => array('title' => 'Partner', 'link' => '/'), 'items' => array()));

		$this->assertStringContainsString("<a href='https://example.test/feed.xml' rel='external'>Partner</a>", $html);
	}

	public function testFieldsHoldingZeroRenderAsBefore()
	{
		$html = $this->renderMenu(array(
			'channel' => array('title' => '0', 'link' => 'https://example.test/'),
			'items'   => array(array('title' => '0', 'link' => 'https://example.test/0')),
		));

		$this->assertStringContainsString("<a href='https://example.test/' rel='external'></a>", $html);
		$this->assertStringContainsString("<a href='https://example.test/0' rel='external'>0</a>", $html);
	}

	/**
	 * The menu {@see newsfeedClass::newsfeedInfo()} renders for a feed whose stored data is $data, served from the cache as a feed inside its update interval is.
	 *
	 * @param array<string, mixed> $data
	 * @return string
	 */
	private function renderMenu($data)
	{
		$json = e107::serialize($data, 'json');
		e107::getCache()->set(NEWSFEED_NEWS_CACHE_TAG.$this->feedId, $json, true);

		$feeds = new newsfeedClass;
		$feeds->validFeedList = true;
		$feeds->feedList = array($this->feedId => array(
			'newsfeed_id'          => $this->feedId,
			'newsfeed_name'        => 'Partner feed',
			'newsfeed_url'         => 'https://example.test/feed.xml',
			'newsfeed_timestamp'   => time(),
			'newsfeed_description' => 'default',
			'newsfeed_image'       => 'default::5::5',
			'newsfeed_active'      => 3,
			'newsfeed_updateint'   => 3600,
		));
		$feeds->newsList = array($this->feedId => array('newsfeed_timestamp' => time(), 'newsfeed_data' => $json));

		$info = $feeds->newsfeedInfo($this->feedId, 'menu');

		return $info['text'];
	}
}
