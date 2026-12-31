<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An e_rss.php written for e107 v1 holds no class: as it is included it assigns the feeds it offers and builds the items of the one asked for.
 *
 * @group plugins
 */
class rss_addonsV1Test extends \Test\Unit
{
	const PLUGIN = 'e107_tests_v1feed';

	/** The file queries for its items as it is included, as e107 v1.0.4's own chatbox addon does. */
	const ADDON = <<<'PHP'
<?php
if(!defined('e107_INIT')) { exit; }

$feed = array('name' => 'V1 feed', 'url' => 'v1feed', 'topic_id' => '', 'text' => 'Items', 'class' => '0', 'limit' => '9');
$eplug_rss_feed[] = $feed;

$rss = array();
if($items = $sql->select('user', 'user_id', 'user_id > 0 LIMIT 0,'.$this->limit))
{
	$rss[] = array('title' => $tp->toHTML('parm '.$this->parm.' limit '.$this->limit), 'link' => 'http://example.test/', 'description' => 'Item');
}
$eplug_rss_data[] = $rss;
PHP;

	/** The plugins with a feed, as the core pref e_rss_list holds them. */
	const FEED_PLUGINS = array('news' => 'news', self::PLUGIN => self::PLUGIN);

	/** @var callable|null puts e_rss_list back */
	private $restore;

	protected function _before()
	{
		require_once(e_PLUGIN.'rss_menu/rss_addons.php');

		$this->writeAppFile('e107_plugins/'.self::PLUGIN.'/e_rss.php', self::ADDON);
		$this->restore = $this->withCorePrefs(array('e_rss_list' => self::FEED_PLUGINS));
	}

	protected function _after()
	{
		call_user_func($this->restore);
		e107::getDb()->createQueryBuilder()->delete('rss')->where('rss_name', 'V1 feed')->execute();
	}

	public function testTheImportListOffersItsFeed()
	{
		$offered = array_values(array_filter(rss_addons::feeds(), function ($feed) { return $feed['path'] === rss_addonsV1Test::PLUGIN; }));

		self::assertCount(1, $offered);
		self::assertSame('v1feed', $offered[0]['url']);
	}

	/**
	 * @dataProvider rowsThatNameItsFeed
	 * @param string $url
	 * @param string $path
	 * @param string $title
	 */
	public function testItsFeedIsServedWithItsOwnLimitAndParameter($url, $path, $title)
	{
		e107::getDb()->createQueryBuilder()->insert('rss')->values(array(
			'rss_name' => 'V1 feed', 'rss_url' => $url, 'rss_topicid' => '', 'rss_path' => $path,
			'rss_text' => '', 'rss_datestamp' => time(), 'rss_class' => 0, 'rss_limit' => 9,
		))->execute();

		list($output) = $this->bootPluginInCli('rss_menu', '1.4', array('cat' => $url, 'type' => '2', 'topic' => ''),
			$this->feedPluginsInTheChild()."require(e_PLUGIN.'rss_menu/rss.php'); ");

		self::assertStringContainsString('<title>'.$title.'</title>', implode("\n", $output));
	}

	public function rowsThatNameItsFeed()
	{
		return array(
			'by name'                       => array('v1feed', self::PLUGIN, 'parm  limit 9'),
			'by name, with a parameter'     => array('v1items', self::PLUGIN.'|items', 'parm items limit 9'),
			'by a number, with a parameter' => array('99', self::PLUGIN.'|items', 'parm items limit 9'),
		);
	}

	/**
	 * A request for an old number, or for a feed whose row has no path, reads the old numbers of every installed plugin.
	 */
	public function testReadingTheOldNumbersLeavesItAlone()
	{
		list($output) = $this->runInBootedCli($this->feedPluginsInTheChild()
			."require_once(e_PLUGIN.'rss_menu/rss_addons.php'); \$keys = rss_addons::legacyKeys(); "
			."echo '@@'.\$keys[1]['plugin'].' '.count(preg_grep('/".self::PLUGIN."/', get_included_files())).'@@';");

		self::assertStringContainsString('@@news 0@@', implode("\n", $output));
	}

	/**
	 * @return string PHP that names the plugins with a feed in a booted child's own copy of the preferences
	 */
	private function feedPluginsInTheChild()
	{
		return "e107::getConfig()->setPref('e_rss_list', ".var_export(self::FEED_PLUGINS, true)."); ";
	}
}
