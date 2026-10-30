<?php

/**
 * A moderator's delete button on a legacy theme names the post's author as a script string.
 */
class ForumModeratorDeleteNameCest
{
	/** A display name signup accepts, with the quotes and ampersand its rule keeps. */
	const NAME = "Al O'Neil & \"Co\"";

	/** The same name as the profile settings form stores it. */
	const STORED = 'Al O&#039;Neil &amp; &quot;Co&quot;';

	/** @var array ids from {@see Helper\ForumFixture::haveForumStructure()} */
	private $ids;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_A, 'fixture_mod_a');
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_B, 'fixture_mod_b');

		$this->ids = $I->haveForumStructure();
		$I->purgeForumPermCache();
		$I->logoutFromForum();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropForumProbe();
	}

	public function theDeleteButtonNamesAnAuthorStoredAsTypedAsAScriptString(AcceptanceTester $I)
	{
		$this->seeTheDeleteButtonName($I, self::NAME);
	}

	public function theDeleteButtonNamesAnAuthorStoredEncodedAsTheyTypedIt(AcceptanceTester $I)
	{
		$this->seeTheDeleteButtonName($I, self::STORED);
	}

	private function seeTheDeleteButtonName(AcceptanceTester $I, $stored)
	{
		$author = $I->haveForumMember('fixture_author');
		$I->updateInDatabase('e107_user', array('user_name' => $stored), array('user_id' => $author));
		$post = $I->haveForumPost('A reply to delete', $this->ids['threadA'], $this->ids['forumA'], $author);
		$I->updateInDatabase('e107_forum_thread', array('thread_active' => 0), array('thread_id' => $this->ids['threadA']));

		$I->haveForumMember('fixture_moderator', '253,'.\Helper\ForumFixture::CLASS_MOD_A);
		$I->haveThemeFixture('tpstate1_legacy');
		$I->haveSiteTheme('tpstate1_legacy');
		$I->loginToForum('fixture_moderator');
		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids['threadA']);

		$onclick = $I->grabAttributeFrom("input[name='deletePost_".$post."']", 'onclick');
		$prefix = "return confirm_('Post', ".$this->ids['forumA'].", ".$this->ids['threadA'].", ";
		$I->assertStringStartsWith($prefix, $onclick);
		$I->assertStringEndsWith(')', $onclick);

		$argument = (string) substr($onclick, strlen($prefix), -1);
		$I->assertSame(0, preg_match('/[\'<>&]/', $argument), $argument);
		$I->assertSame(self::NAME, json_decode($argument), $argument);
	}
}
