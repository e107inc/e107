<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The feed page without a feed named lists every public feed, leaving out the ones whose topic is a wildcard.
 */
class rssFeedListTest extends \Test\Unit
{
	const NAMED = 'rssFeedListTest-topic';

	const WILDCARD = 'rssFeedListTest-wildcard';

	/** @var int[] */
	private $ids = array();

	protected function _before()
	{
		foreach(array(self::NAMED => '', self::WILDCARD => '*') as $name => $topic)
		{
			$this->ids[] = e107::getDb()->createQueryBuilder()->insert('rss')->insertGetId(array(
				'rss_name'      => $name,
				'rss_url'       => $name,
				'rss_topicid'   => $topic,
				'rss_path'      => 'news',
				'rss_text'      => $name,
				'rss_datestamp' => 1,
				'rss_class'     => 0,
				'rss_limit'     => 9,
			));
		}
	}

	protected function _after()
	{
		foreach($this->ids as $id)
		{
			e107::getDb()->createQueryBuilder()->delete('rss')->where('rss_id', $id)->execute();
		}

		$this->ids = array();
	}

	public function testThePageListsAFeedAndLeavesOutAWildcard()
	{
		list($output, $status) = $this->bootPluginInCli('rss_menu', '1.4', array(), "require(e_PLUGIN.'rss_menu/rss.php'); ");
		$page = implode("\n", $output);

		self::assertSame(0, $status, $page);
		self::assertStringContainsString("'>".self::NAMED.'</a>', $page);
		self::assertStringNotContainsString("'>".self::WILDCARD.'</a>', $page);
	}
}
