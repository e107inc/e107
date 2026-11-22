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
 *
 * A feed's items reach the import as the importing administrator's own post would be stored, and an imported link's address is judged as Navigation judges it.
 */
class rssFeedImportGovernedTest extends \Codeception\Test\Unit
{
	use \Test\PostClasses;

	/** @var string */
	private $feed;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/rss_import_class.php');
		require_once(e_PLUGIN.'import/import_news_class.php');
		require_once(e_PLUGIN.'import/import_page_class.php');
		require_once(e_PLUGIN.'import/import_links_class.php');

		$this->feed = e_TEMP.'importq7f.xml';
		$temp = str_replace(realpath(APP_PATH).'/', '', realpath(e_TEMP).'/');
		$this->getModule('\Helper\Unit')->writeAppFile($temp.'importq7f.xml', '<?xml version="1.0" encoding="utf-8"?>
<rss version="2.0"><channel><title>q7f</title>
<item><title>Itemq7f</title><link>https://example.test/q7f</link><category>q7f</category><description><![CDATA[<p>one q7f</p><script>document.title="q7f"</script>]]></description><pubDate>Sun, 22 Nov 2026 10:00:00 GMT</pubDate></item>
</channel></rss>');

		$_POST = array('rss_feed' => $this->feed, 'rss_saveimages' => '');
	}

	protected function _after()
	{
		$_POST = array();
	}

	public function testAnAdministratorWithoutScriptImportsAPageWithoutIt()
	{
		$row = $this->next('page', (new page_import())->getDefaults(), e_UC_NOBODY);

		$this->assertSame('Itemq7f', $row['page_title']);
		$this->assertStringContainsString('<p>one q7f</p>', $row['page_text']);
		$this->assertStringNotContainsString('<script', $row['page_text']);
	}

	public function testAnAdministratorWithoutScriptImportsNewsWithoutIt()
	{
		$row = $this->next('news', (new news_import())->getDefaults(), e_UC_NOBODY);

		$this->assertSame('Itemq7f', $row['news_title']);
		$this->assertStringContainsString('<p>one q7f</p>', $row['news_body']);
		$this->assertStringNotContainsString('<script', $row['news_body']);
	}

	public function testAnAdministratorWithScriptImportsAPageWithIt()
	{
		$row = $this->next('page', (new page_import())->getDefaults(), e_UC_PUBLIC);

		$this->assertStringContainsString('<script>', $row['page_text']);
	}

	public function testALinkKeepsItsAddress()
	{
		$row = $this->next('links', (new links_import())->getDefaults(), e_UC_NOBODY);

		$this->assertSame('Itemq7f', $row['link_name']);
		$this->assertSame('https://example.test/q7f', $row['link_url']);
	}

	public function testALinkWhoseAddressRunsScriptIsRefusedToAnAdministratorWithoutScript()
	{
		$this->assertSame(2, $this->saveLink('javascript:importq7f()', e_UC_NOBODY));
		$this->assertSame(0, (int) e107::getDb()->count('links', '(*)', "link_name = 'Linkq7f'"));
	}

	public function testAnAdministratorWithScriptSavesALinkWhoseAddressRunsScript()
	{
		$this->assertTrue($this->saveLink('javascript:importq7f()', e_UC_PUBLIC));
	}

	public function testAnAdministratorWithoutScriptSavesAnOrdinaryLink()
	{
		$this->assertTrue($this->saveLink('https://example.test/q7f', e_UC_NOBODY));
	}

	/**
	 * @param string $task as {@see rss_import::setupQuery()} takes it
	 * @param array $defaults the row the task's importer starts from
	 * @param int $script the class that may post script; everyone may post HTML
	 * @return array the first item of the feed as the import would store it
	 */
	private function next($task, array $defaults, $script)
	{
		$rss = new rss_import();
		$rss->init();
		$this->assertTrue($rss->setupQuery($task), 'The feed did not load');

		return $this->withFreshParser($script, function () use ($rss, $defaults)
		{
			return $rss->getNext($defaults, 'xml');
		});
	}

	/**
	 * @param string $address
	 * @param int $script the class that may post script; everyone may post HTML
	 * @return int|bool what {@see links_import::saveData()} answered for a link to $address
	 */
	private function saveLink($address, $script)
	{
		$links = new links_import();
		$row = array_merge($links->getDefaults(), array('link_name' => 'Linkq7f', 'link_url' => $address));

		try
		{
			return $this->withFreshParser($script, function () use ($links, $row)
			{
				return $links->saveData($row);
			});
		}
		finally
		{
			e107::getDb()->delete('links', "link_name = 'Linkq7f'");
		}
	}

	/**
	 * Runs $run with a parser made for the call, since booting granted the suite's own parser script tags.
	 *
	 * @param int $script the class that may post script; everyone may post HTML
	 * @param callable $run
	 * @return mixed what $run returned
	 */
	private function withFreshParser($script, $run)
	{
		$parser = e107::getParser();
		e107::setRegistry('core/e107/singleton/e_parse', new e_parse());

		try
		{
			return $this->withPostClasses(e_UC_PUBLIC, $script, $run);
		}
		finally
		{
			e107::setRegistry('core/e107/singleton/e_parse', $parser);
		}
	}
}
