<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The sitemap plugin's event handlers.
 */
class gsitemap_e_eventTest extends \Test\Unit
{
	use \Test\InstalledPlugins;

	const NAME = 'gsitemap_e_eventTest';

	protected function _before()
	{
		$this->installPluginFor('gsitemap', 'gsitemap');
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('gsitemap')->whereLike('gsitemap_name', self::NAME.'%')->execute();

		$this->uninstallInstalledPlugins();
	}

	public function testUninstallingAPluginDeletesItsSitemapLinksAndNoOthers()
	{
		$this->haveLink('forum', 'forum imported');
		$this->haveLink('forum', 'forum hand-edited');
		$this->haveLink('download', 'download');
		$this->haveLink('', 'added by hand');

		$this->uninstalled('forum');

		self::assertSame(array('added by hand', 'download'), $this->linkNames());
	}

	public function testUninstallingTheSitemapPluginItselfDeletesNothing()
	{
		$this->haveLink('gsitemap', 'sitemap');
		$this->haveLink('', 'added by hand');

		$this->uninstalled('gsitemap');
		$this->uninstalled('');

		self::assertSame(array('added by hand', 'sitemap'), $this->linkNames());
	}

	/**
	 * Calls the sitemap plugin's admin_plugin_uninstall handler as core's uninstall of $folder would, with only the record's plugin_path.
	 *
	 * @param string $folder
	 */
	private function uninstalled($folder)
	{
		$handler = e107::getAddon('gsitemap', 'e_event');
		$handlers = array();

		foreach($handler->config() as $event)
		{
			$handlers[$event['name']] = $event['function'];
		}

		self::assertArrayHasKey('admin_plugin_uninstall', $handlers, 'The sitemap plugin does not listen for a plugin being uninstalled');

		$handler->{$handlers['admin_plugin_uninstall']}(array('plugin_path' => $folder));
	}

	/**
	 * @param string $plugin
	 * @param string $name
	 */
	private function haveLink($plugin, $name)
	{
		e107::getDb()->createQueryBuilder()->insert('gsitemap')->values(array(
			'gsitemap_name'     => self::NAME.' '.$name,
			'gsitemap_url'      => 'https://example.test/'.rawurlencode($name),
			'gsitemap_plugin'   => $plugin,
			'gsitemap_lastmod'  => '0',
		))->execute();
	}

	/**
	 * @return string[] this test's link names, without the test's prefix, in order
	 */
	private function linkNames()
	{
		$names = e107::getDb()->createQueryBuilder()->select('gsitemap_name')->from('gsitemap')
			->whereLike('gsitemap_name', self::NAME.'%')
			->orderBy('gsitemap_name')
			->fetchColumn();

		return str_replace(self::NAME.' ', '', $names);
	}
}
