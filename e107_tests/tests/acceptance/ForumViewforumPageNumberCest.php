<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A forum's page number reaches its page links as a number, whatever the address carries.
 */
class ForumViewforumPageNumberCest
{
	/** @var array ids from Helper\ForumFixture::haveForumStructure() */
	private $ids;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();

		$this->ids = $I->haveForumStructure();

		for ($i = 1; $i <= 2; $i++)
		{
			$thread = $I->haveForumThread('Paged thread '.$i, $this->ids['forumA'], 1);
			$I->haveForumPost('Opening post', $thread, $this->ids['forumA'], 1);
		}

		$I->updateInDatabase('e107_forum', array('forum_threads' => 3), array('forum_id' => $this->ids['forumA']));

		$I->havePluginPrefUntilAfter('forum', 'threadspage', 2);
		$I->purgeForumPermCache();
		$I->logoutFromForum();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
	}

	public function textAfterThePageNumberStaysOutOfThePage(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/forum/forum_viewforum.php?id='.$this->ids['forumA'].'&p='.rawurlencode('2}<b id="page-number-probe">x</b>{x'));

		$I->dontSeeElement('#page-number-probe');
		$I->seeElement('select.nextprev-select option[selected]');
		$I->see('2', 'select.nextprev-select option[selected]');
	}
}
