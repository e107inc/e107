<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Reflection\ReflectionMethod;
use e107\Reflection\ReflectionProperty;

/**
 * The picture a news item's page offers link previews (og:image, twitter:image), taken from its stored thumbnail.
 */
class newsMetaImageTest extends \Codeception\Test\Unit
{
	use \Test\NewsRows;
	use \Test\RenderStyle;

	const LIST_CACHE = 'news.php_newsMetaImageTest';

	/** @var news_front */
	private $news;

	/** @var array<string, array> what the page's response held in each property the item page writes, before the test */
	private $savedResponse = array();

	protected function _before()
	{
		foreach(array('_meta', '_e_PAGETITLE') as $name)
		{
			$this->savedResponse[$name] = (new ReflectionProperty('eResponse', $name))->getValue(e107::getSingleton('eResponse'));
		}

		$this->loadPageScript(e_PLUGIN.'news/news.php');

		$this->news = new news_front();
	}

	protected function _after()
	{
		e107::getCache()->clear(self::LIST_CACHE);

		foreach($this->savedResponse as $name => $value)
		{
			(new ReflectionProperty('eResponse', $name))->setValue(e107::getSingleton('eResponse'), $value);
		}

		$this->removeNewsItems();
	}

	public function testAnItemSavedWithNoThumbnailOffersNoThumbnailPicture()
	{
		$meta = $this->itemPageMeta(',,,,');

		self::assertArrayNotHasKey('og:image', $meta);
		self::assertArrayNotHasKey('og:image:width', $meta);
		self::assertArrayNotHasKey('twitter:image', $meta);
		self::assertSame('summary', $meta['twitter:card']['content']);
	}

	public function testAFileNameThumbnailIsOfferedFromTheNewsImageFolder()
	{
		$meta = $this->itemPageMeta('legacy.jpg');

		self::assertSame($this->thumbnailAddress('{e_IMAGE}newspost_images/legacy.jpg'), $meta['og:image']['content']);
		self::assertSame($meta['og:image']['content'], $meta['twitter:image']['content']);
		self::assertStringNotContainsString('src=http', $meta['og:image']['content'], 'thumb.php refuses a source that carries a scheme');
		self::assertSame('summary_large_image', $meta['twitter:card']['content']);
	}

	public function testTheFirstFilledSlotIsOfferedWhenTheFirstIsEmpty()
	{
		$meta = $this->itemPageMeta(',{e_MEDIA_IMAGE}2026-12/second.jpg,,,');

		self::assertSame($this->thumbnailAddress('{e_MEDIA_IMAGE}2026-12/second.jpg'), $meta['og:image']['content']);
	}

	public function testAMediaManagerThumbnailIsOfferedAsBefore()
	{
		$meta = $this->itemPageMeta('{e_MEDIA_IMAGE}2026-12/first.jpg,{e_MEDIA_IMAGE}2026-12/second.jpg');

		self::assertSame($this->thumbnailAddress('{e_MEDIA_IMAGE}2026-12/first.jpg'), $meta['og:image']['content']);
	}

	public function testAVideoThumbnailIsNotOffered()
	{
		foreach(array('Abc123xyz.youtube', 'PLabc123xyz.youtubepl', '{e_MEDIA_FILE}2026-12/clip.mp4') as $video)
		{
			self::assertArrayNotHasKey('og:image', $this->itemPageMeta($video), $video);
		}
	}

	public function testTheListPageOffersAFileNameThumbnailFromTheNewsImageFolder()
	{
		$this->haveNewsItem('A file-name thumbnail', array('news_thumbnail' => 'legacy.jpg', 'news_meta_keywords' => 'newsmetaimagetest'));

		$meta = $this->tagPageMeta('newsmetaimagetest');

		self::assertSame(e107::getParser()->thumbUrl('{e_IMAGE}newspost_images/legacy.jpg', 'w=500', false, true), $meta['og:image']['content']);
	}

	public function testTheListPageOffersTheFirstFilledSlot()
	{
		$this->haveNewsItem('A second-slot thumbnail', array('news_thumbnail' => ',{e_MEDIA_IMAGE}2026-12/second.jpg,,,', 'news_meta_keywords' => 'newsmetaimagetest'));

		$meta = $this->tagPageMeta('newsmetaimagetest');

		self::assertSame(e107::getParser()->thumbUrl('{e_MEDIA_IMAGE}2026-12/second.jpg', 'w=500', false, true), $meta['og:image']['content']);
	}

	/**
	 * @param string $thumbnail the item's stored news_thumbnail
	 * @return array the meta tags the item page registered, by name
	 */
	private function itemPageMeta($thumbnail)
	{
		(new ReflectionProperty('eResponse', '_meta'))->setValue(e107::getSingleton('eResponse'), array());

		$method = new ReflectionMethod($this->news, 'setNewsFrontMeta');
		$method->invoke($this->news, array(
			'news_meta_robots'      => '',
			'news_title'            => 'A news item',
			'news_meta_title'       => '',
			'news_meta_description' => '',
			'news_summary'          => '',
			'news_thumbnail'        => $thumbnail,
			'news_body'             => 'No pictures in here.',
			'news_modified'         => 0,
			'news_datestamp'        => 1765000000,
			'category_name'         => 'News',
			'news_meta_keywords'    => '',
		), 'news');

		return e107::getSingleton('eResponse')->getMeta();
	}

	/**
	 * @param string $tag a keyword only the items this test planted carry
	 * @return array the meta tags the news list for that tag registered, by name
	 */
	private function tagPageMeta($tag)
	{
		(new ReflectionProperty('eResponse', '_meta'))->setValue(e107::getSingleton('eResponse'), array());
		(new ReflectionProperty($this->news, 'action'))->setValue($this->news, 'tag');
		(new ReflectionProperty($this->news, 'cacheString'))->setValue($this->news, self::LIST_CACHE);
		e107::getCache()->clear(self::LIST_CACHE);

		$get = $_GET;
		$_GET['tag'] = $tag;
		ob_start();

		try
		{
			(new ReflectionMethod($this->news, 'renderListTemplate'))->invoke($this->news);
		}
		finally
		{
			ob_end_clean();
			$_GET = $get;
		}

		return e107::getSingleton('eResponse')->getMeta();
	}

	/**
	 * @param string $path
	 * @return string
	 */
	private function thumbnailAddress($path)
	{
		return e107::getParser()->thumbUrl($path, 'w=1200', false, true);
	}
}
