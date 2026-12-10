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
	use \Test\NewsfeedsFromCache;

	/** @var int */
	private $feedId = 4242;

	protected function _before()
	{
		$this->holdNewsfeeds();
	}

	protected function _after()
	{
		$this->releaseNewsfeeds();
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
		$info = $this->newsfeedsFromCache(array($this->feedId => array(array(), $data)))->newsfeedInfo($this->feedId, 'menu');

		return $info['text'];
	}
}
