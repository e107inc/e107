<?php

/**
 * The forum pages print a Forum Title an HTML author saved as that HTML, with each attribute value quoted.
 */
class ForumStoredTitleCest
{
	const TITLE = 'Forumq2t <b title=&quot;x autofocus onfocus=forumq2t() y&quot;>Boards</b>';

	/** @var array ids from Helper\ForumFixture::haveForumStructure() */
	private $ids;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$this->ids = $I->haveForumStructure();
		$I->havePluginPrefUntilAfter('forum', 'title', self::TITLE);
		$I->havePluginPrefUntilAfter('forum', 'enclose', 1);
		$I->purgeForumPermCache();
		$I->logoutFromForum();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->purgeForumPermCache();
		$I->dropForumProbe();
	}

	public function theIndexKeepsTheTitlesAttributeValueQuoted(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/forum/forum.php');

		$I->see('Boards');
		$I->seeElement('b[title="x autofocus onfocus=forumq2t() y"]');
		$I->dontSeeElement('[onfocus^="forumq2t"]');
	}

	public function aForumAndItsThreadKeepTheTitlesAttributeValueQuoted(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/forum/forum_viewforum.php?id='.$this->ids['forumA']);
		$I->seeElement('b[title="x autofocus onfocus=forumq2t() y"]');
		$I->dontSeeElement('[onfocus^="forumq2t"]');

		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids['threadA']);
		$I->seeElement('b[title="x autofocus onfocus=forumq2t() y"]');
		$I->dontSeeElement('[onfocus^="forumq2t"]');
	}
}
