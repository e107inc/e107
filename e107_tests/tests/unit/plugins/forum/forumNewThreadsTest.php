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
 * forum.php?new, the list of threads with posts the visitor has not seen.
 */
class forumNewThreadsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ForumRows;

	protected function _before()
	{
		$this->haveForumTables();
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	public function testANewThreadLinksToItsLastPage()
	{
		$forumId = $this->haveForum('e107tests new forum', $this->haveForum('e107tests new category'));
		$threadId = $this->haveForumThread('e107tests new thread', $forumId);

		$addresses = array(
			1 => 'forum/e107tests-new-forum/'.$threadId.'/e107tests-new-thread/?last=1',
			0 => 'e107_plugins/forum/forum_viewtopic.php?last=1&amp;id='.$threadId,
		);

		foreach($addresses as $friendly => $address)
		{
			$page = $this->renderInBootedCli('e107_plugins/forum/forum.php', "e107::getConfig()->setPref('plug_installed/forum', '2.3.1')->setPref('e_url_list/forum', ".$friendly."); ", '', array('e_QUERY' => 'new'));

			self::assertStringContainsString("<a href='".e_HTTP.$address."'>e107tests new thread</a>", $page);
		}
	}
}
