<?php

/**
 * A forum's own page names the people who moderate that forum, as its topics do.
 */
class ForumModeratorListCest
{
	/** e_UC_ADMIN */
	const CLASS_ADMINS = 254;

	/** @var array ids from {@see Helper\ForumFixture::haveForumStructure()} */
	private $ids;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_A, 'fixture_mod_a');
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_B, 'fixture_mod_b');

		$this->ids = $I->haveForumStructure();
		$I->updateInDatabase('e107_forum_thread', array('thread_active' => 0), array('thread_id' => $this->ids['threadA']));
		$I->updateInDatabase('e107_forum_thread', array('thread_active' => 0), array('thread_id' => $this->ids['threadB']));
		$I->haveForumMember('fixture_moderator', '253,'.\Helper\ForumFixture::CLASS_MOD_A);
		$I->purgeForumPermCache();

		$I->haveThemeFixture('tpstate1_legacy');
		$I->haveSiteTheme('tpstate1_legacy');
		$I->logoutFromForum();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropThemeFixtures();
		$I->dropForumProbe();
	}

	public function aForumNamesTheMembersOfItsModeratorClass(AcceptanceTester $I)
	{
		$this->seeModerators($I, 'forumA', 'threadA', 'fixture_moderator');
	}

	public function aForumWhoseModeratorClassIsEmptyNamesNobody(AcceptanceTester $I)
	{
		$this->seeModerators($I, 'forumB', 'threadB', '');
	}

	public function aForumModeratedByAdministratorsNamesThem(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_forum', array('forum_moderators' => self::CLASS_ADMINS), array('forum_id' => $this->ids['forumA']));
		$admin = $I->grabFromDatabase('e107_user', 'user_name', array('user_id' => 1));

		$this->seeModerators($I, 'forumA', 'threadA', $admin);
	}

	private function seeModerators(AcceptanceTester $I, $forum, $thread, $names)
	{
		$I->amOnPage('/e107_plugins/forum/forum_viewforum.php?id='.$this->ids[$forum]);
		$this->seeLine($I, 'span', 'This forum is moderated by:', $names);

		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$this->ids[$thread]);
		$this->seeLine($I, 'div', 'Moderator(s):', $names);
	}

	private function seeLine(AcceptanceTester $I, $element, $label, $names)
	{
		$line = $I->grabTextFrom('//'.$element.'[not(.//'.$element.')]'."[starts-with(normalize-space(.), '".$label."')]");
		$I->assertSame(trim($label.' '.$names), trim($line));
	}
}
