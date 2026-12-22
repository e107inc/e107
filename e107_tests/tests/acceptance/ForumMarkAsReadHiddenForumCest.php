<?php

/**
 * Marking a forum read answers with that forum's address, name included, only to a member who may view it.
 */
class ForumMarkAsReadHiddenForumCest
{
	/** @var array */
	private $ids;

	/** @var int */
	private $hidden;

	/** @var int */
	private $nested;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveForumCsrfMode(2);

		$this->ids = $I->haveForumStructure();
		$this->hidden = $I->haveForum('Quiet Redundancies', 'quiet-redundancies', $this->ids['category'],
			\Helper\ForumFixture::CLASS_MOD_A, 3, \Helper\ForumFixture::CLASS_ADMINS);
		$adminsCategory = $I->haveForum('Fixture Admins Category', 'fixture-admins-category', 0, 0, 4, \Helper\ForumFixture::CLASS_ADMINS);
		$this->nested = $I->haveForum('Quiet Mergers', 'quiet-mergers', $adminsCategory, \Helper\ForumFixture::CLASS_MOD_A, 5, 0);
		$I->haveForumMember('markreadmember');

		$I->purgeForumPermCache();
		$I->logoutFromForum();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->haveForumCsrfMode('default');
		$I->dropForumProbe();
	}

	public function aMemberIsNotToldTheNameOfAForumTheyMayNotView(AcceptanceTester $I)
	{
		$I->loginToForum('markreadmember');

		$this->markRead($I, $this->hidden, $I->grabForumToken('/usersettings.php'));

		$this->seeTheForumIndexNamed($I);
	}

	public function aMemberIsNotToldTheNameOfAForumInACategoryTheyMayNotView(AcceptanceTester $I)
	{
		$I->loginToForum('markreadmember');

		$this->markRead($I, $this->nested, $I->grabForumToken('/usersettings.php'));

		$this->seeTheForumIndexNamed($I);
	}

	public function aGuestIsSentToTheForumIndex(AcceptanceTester $I)
	{
		$this->markRead($I, $this->hidden, $I->grabForumToken('/login.php'));

		$this->seeTheForumIndexNamed($I);
	}

	public function aMemberIsSentBackToAForumTheyMayView(AcceptanceTester $I)
	{
		$I->loginToForum('markreadmember');

		$this->markRead($I, $this->ids['forumA'], $I->grabForumToken('/usersettings.php'));

		$I->seeRedirectTo('fixture-forum-a');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seeTheForumIndexNamed(AcceptanceTester $I)
	{
		$I->seeResponseCodeIs(302);
		\PHPUnit\Framework\Assert::assertSame('/forum', substr($I->grabHttpHeader('Location'), -6));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $forumId
	 * @param string $token
	 * @return void
	 */
	private function markRead(AcceptanceTester $I, $forumId, $token)
	{
		$I->stopFollowingRedirects();
		$I->amOnPage('/e107_plugins/forum/forum.php?'.http_build_query(array('f' => 'mfar', 'id' => $forumId, 'e-token' => $token)));
	}
}
