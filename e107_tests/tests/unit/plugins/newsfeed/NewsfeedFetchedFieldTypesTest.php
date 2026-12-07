<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What {@see newsfeedClass::getFeed()} stores for a feed whose description is left to be filled in from the feed.
 *
 * @group plugins
 */
class NewsfeedFetchedFieldTypesTest extends \Test\Unit
{
	use \Test\InstalledPlugins;

	const NAME = 'Fetched field types fixture';

	/** @var mixed */
	private $savedXml;

	protected function _before()
	{
		$this->installPluginFor('newsfeed', 'newsfeed');

		if(!class_exists('newsfeedClass'))
		{
			require(e_PLUGIN.'newsfeed/newsfeed_functions.php');
		}

		require_once(e_HANDLER.'xml_class.php');
		$this->savedXml = e107::getRegistry('core/e107/singleton/xmlClass');
		$this->clearFeedCaches();
	}

	protected function _after()
	{
		e107::setRegistry('core/e107/singleton/xmlClass', $this->savedXml);
		$this->clearFeedCaches();
		e107::getDb()->createQueryBuilder()->delete('newsfeed')->whereLike('newsfeed_name', self::NAME.'%')->execute();
		$this->uninstallInstalledPlugins();
	}

	public function testADescriptionThatIsNotTextLeavesTheDefaultToBeFilledInLater()
	{
		$id = $this->haveFeed();
		$this->hostAnswers('<channel><title>Fixture</title><description:a>Prefixed</description:a>');

		$feed = (new newsfeedClass())->getFeed($id);

		self::assertSame('Kept item', $feed['items'][0]['title']);
		self::assertSame('default', $this->storedDescription($id), 'a description that is not text was stored in place of the default');
	}

	public function testADescriptionThatIsTextIsStored()
	{
		$id = $this->haveFeed();
		$this->hostAnswers('<channel><title>Fixture</title><description>Partner news</description>');

		(new newsfeedClass())->getFeed($id);

		self::assertSame('Partner news', $this->storedDescription($id));
	}

	public function testADescriptionIsStoredWithoutItsMarkup()
	{
		$id = $this->haveFeed();
		$this->hostAnswers('<channel><title>Fixture</title><description>&lt;b&gt;Partner&lt;/b&gt; news</description>');

		$this->withPostClasses(e_UC_ADMIN, e_UC_ADMIN, function () use ($id)
		{
			(new newsfeedClass())->getFeed($id);
		});

		self::assertSame('Partner news', $this->storedDescription($id));
	}

	/**
	 * @return int a feed due for its first fetch, its description left at 'default'
	 */
	private function haveFeed()
	{
		return (int) e107::getDb()->createQueryBuilder()->insert('newsfeed')->insertGetId(array(
			'newsfeed_name'        => self::NAME,
			'newsfeed_url'         => 'https://feed.example.test/rss.xml',
			'newsfeed_data'        => '',
			'newsfeed_timestamp'   => 0,
			'newsfeed_description' => 'default',
			'newsfeed_image'       => 'default::5::10',
			'newsfeed_active'      => 1,
			'newsfeed_updateint'   => 3600,
		));
	}

	/**
	 * @param string $channel the channel's opening tag and fields; one item and the closing tags follow
	 * @return void
	 */
	private function hostAnswers($channel)
	{
		$body = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0">'.$channel.
			'<item><title>Kept item</title><link>https://feed.example.test/1</link></item></channel></rss>';

		e107::setRegistry('core/e107/singleton/xmlClass', $this->make('xmlClass', array(
			'errors'        => '',
			'getRemoteFile' => function () use ($body)
			{
				return $body;
			},
		)));
	}

	/**
	 * @param int $id
	 * @return string
	 */
	private function storedDescription($id)
	{
		return (string) e107::getDb()->createQueryBuilder()->select(array('newsfeed_description'))
			->from('newsfeed')->where('newsfeed_id', $id)->fetchOne();
	}

	/**
	 * @return void
	 */
	private function clearFeedCaches()
	{
		e107::getCache()->clear(NEWSFEED_LIST_CACHE_TAG);
		e107::getCache()->clear(NEWSFEED_NEWS_CACHE_TAG);
	}
}
