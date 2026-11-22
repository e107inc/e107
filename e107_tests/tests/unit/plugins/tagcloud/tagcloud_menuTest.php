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
class tagcloud_menuTest extends \Test\Unit
{
	/**
	 * The menu reads its cloud back from the content cache only while that cache is on, so it writes the cloud there only then, and renders the same cloud either way.
	 */
	public function testTheCloudIsCachedOnlyWhileTheContentCacheIsOn()
	{
		$report = $this->cloudReport(<<<'PHP'
$report = array();
foreach(array('off' => false, 'on' => true) as $state => $active)
{
	$cache->UserCacheActive = $active;
	$cache->clear('nq_tagcloud');
	$report[$state] = $menu->render();
	$report[$state.' entry'] = $cache->retrieve('nq_tagcloud_'.md5(serialize(null)), false, true);
	$report[$state.' again'] = $menu->render();
}
PHP
		);

		self::assertStringContainsString('welcome', $report['off'], "the sample news item's keywords should make the cloud");
		self::assertFalse($report['off entry'], 'with the content cache off nothing reads the entry back, so none should be written');
		self::assertSame($report['on'], $report['on entry'], 'with the content cache on the cloud rendered should be the entry written');
		self::assertSame($report['off'], $report['off again']);
		self::assertSame($report['off'], $report['on']);
		self::assertSame($report['on'], $report['on again']);
	}

	/**
	 * A cloud cached before an item's end date passed is not served once it has.
	 */
	public function testACachedCloudLosesTheTagsOfAnItemOnceItEnds()
	{
		$report = $this->cloudReport(<<<'PHP'
$cache->UserCacheActive = true;
$cache->clear('nq_tagcloud');
$report = array('before' => $menu->render());
e107::getDb()->createQueryBuilder()->update('news')->set('news_end', time() - 30)->where('news_id', $id)->execute();
\Test\ContentCache::backdate(e_CACHE_CONTENT, 120);
$report['cached'] = $menu->render();
$cache->clear('nq_tagcloud');
$report['fresh'] = $menu->render();
PHP
		, \Test\Rows::publishedNews('tagcloud_menuTest', array(
			'news_meta_keywords' => 'tagcloudendingtag',
			'news_end'           => time() + 3600,
		)));

		self::assertStringContainsString('tagcloudendingtag', $report['before']);
		self::assertStringNotContainsString('tagcloudendingtag', $report['fresh']);
		self::assertSame($report['fresh'], $report['cached']);
	}

	/**
	 * Two clouds asked for with different parameters are cached apart, so neither is handed the other.
	 */
	public function testACachedCloudIsKeptToTheParametersItWasBuiltWith()
	{
		$report = $this->cloudReport(<<<'PHP'
$cache->UserCacheActive = true;
$cache->clear('nq_tagcloud');
$report = array('one' => $menu->render('limit=1'), 'all' => $menu->render('limit=50'));
$cache->clear('nq_tagcloud');
$report['all fresh'] = $menu->render('limit=50');
PHP
		, \Test\Rows::publishedNews('tagcloud_menuTest', array(
			'news_meta_keywords' => 'tagcloudlimitedfirst,tagcloudlimitedsecond',
		)));

		self::assertNotSame($report['one'], $report['all fresh'], 'a limit of one should leave tags out');
		self::assertSame($report['all fresh'], $report['all']);
	}

	/**
	 * Runs $php in a child with the tag cloud installed, the menu loaded as $menu, the content cache as $cache and {@see \Test\ContentCache} at hand, and returns the $report it builds.
	 *
	 * The child plants $item as news item $id for the run, and empties the cloud's entries when it is done.
	 *
	 * @param string $php
	 * @param array $item the news row to plant, or none
	 * @return array
	 */
	private function cloudReport($php, array $item = array())
	{
		$child = <<<'PHP'
ob_start();
require_once(e_PLUGIN.'tagcloud/tagcloud_menu.php');
ob_end_clean();
require_once(SUPPORT);
$cache = e107::getCache();
$menu = new tagcloud_menu();
$id = INSERT;
BODY
DROP
$cache->clear('nq_tagcloud');
echo "\n@@CLOUD=", json_encode($report), "@@\n";
PHP;
		$child = strtr($child, array(
			'SUPPORT' => var_export((new \ReflectionClass('Test\ContentCache'))->getFileName(), true),
			'INSERT'  => $item ? "(int) e107::getDb()->createQueryBuilder()->insert('news')->insertGetId(".var_export($item, true).")" : '0',
			'BODY'    => $php,
			'DROP'    => $item ? "e107::getDb()->createQueryBuilder()->delete('news')->where('news_id', \$id)->execute();" : '',
		));

		list($output, $status) = $this->bootPluginInCli('tagcloud', '1.4', array(), $child);

		$printed = implode("\n", $output);

		self::assertSame(0, $status, "the menu never returned:\n".$printed);
		self::assertSame(1, preg_match('/@@CLOUD=(.*)@@/', $printed, $match), "the child printed no cloud:\n".$printed);

		return json_decode($match[1], true);
	}
}
