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
class forumUpgradePermCacheTest extends \Codeception\Test\Unit
{
	use \Test\ForumRows;

	/** @var string|null the cache's page key before the test set its own */
	private $md5;

	protected function _before()
	{
		$this->md5 = e107::getCache()->getMD5();
		$this->haveForumTables();
		require_once(e_PLUGIN.'forum/forum_setup.php');
	}

	protected function _after()
	{
		e107::getCache()->CachePageMD5 = $this->md5;
		$this->dropForumRows();
	}

	public function testTheUpgradeForgetsWhichForumsEachVisitorMayRead()
	{
		$cache = e107::getCache();
		$cache->setMD5('forum upgrade probe')->set('forum_perms', 'from before the upgrade', true);
		$this->assertSame('from before the upgrade', $cache->setMD5('forum upgrade probe')->retrieve('forum_perms', false, true));

		$setup = new forum_setup();
		$setup->upgrade_post(null);

		$this->assertEmpty($cache->setMD5('forum upgrade probe')->retrieve('forum_perms', false, true));
	}
}
