<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The most active topics section of top.php.
 *
 * @see https://github.com/e107inc/e107/issues/6939
 */
class topPageTest extends \Test\Unit
{
	use \Test\ForumRows;

	protected function _before()
	{
		$this->haveForumTables();
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	public function testThePageLinksCountOnlyTheThreadsTheVisitorMayRead()
	{
		$this->haveTwoReadableThreadsAndTwoHidden();

		$page = $this->renderInBootedCli('top.php', '', '', array('e_QUERY' => '0.active.forum.1'));

		$this->assertActiveTopicsPagedOverTwoThreads($page);
	}
}
