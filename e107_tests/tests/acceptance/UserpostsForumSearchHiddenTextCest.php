<?php

/**
 * Searching a member's forum posts on userposts.php finds the text of a [hide] block only for a member who has posted in the thread and for those who moderate its forum, and the text in front of the block for everybody.
 */
class UserpostsForumSearchHiddenTextCest
{
	/** @var int */
	private $author;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_A, 'fixture_mod_a');

		$ids = $I->haveForumStructure();
		$this->author = $I->haveForumMember('userpostsauthor');
		$I->haveForumPost('Pelicanfeather [HIDE]The code is quokkavoucher[/HIDE] outro', $ids['threadA'], $ids['forumA'], $this->author);
		$I->haveForumPost('Anybody may read quokkavoucher', $ids['threadB'], $ids['forumB'], $this->author);

		$replier = $I->haveForumMember('userpostsreplier');
		$I->haveForumPost('My own reply', $ids['threadA'], $ids['forumA'], $replier);
		$lurker = $I->haveForumMember('userpostslurker');
		$I->haveForumPost('A post whose topic is gone', null, $ids['forumA'], $lurker);
		$I->haveForumMember('userpostsmoderator', '253,'.\Helper\ForumFixture::CLASS_MOD_A);

		$I->purgeForumPermCache();
		$I->logoutFromForum();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->deleteHeader('Sec-Fetch-Site');
		$I->dropForumProbe();
	}

	public function aMemberWhoHasNotPostedInTheThreadDoesNotFindTheBlock(AcceptanceTester $I)
	{
		$I->loginToForum('userpostslurker');

		$this->search($I, 'quokka(voucher|ticket)');

		$I->seeInSource('Anybody may read quokkavoucher');
		$I->dontSeeInSource('Pelicanfeather');

		$this->search($I, 'pelican');

		$I->dontSeeInSource('Anybody may read quokkavoucher');
		$I->seeInSource('Pelicanfeather');
	}

	/**
	 * @example ["userpostsauthor"]
	 * @example ["userpostsreplier"]
	 * @example ["userpostsmoderator"]
	 */
	public function aMemberWhoMayOpenTheBlockFindsIt(AcceptanceTester $I, \Codeception\Example $member)
	{
		$I->loginToForum($member[0]);

		$this->search($I, 'quokka(voucher|ticket)');

		$I->seeInSource('Anybody may read quokkavoucher');
		$I->seeInSource('Pelicanfeather');

		$this->search($I, 'pelican');

		$I->dontSeeInSource('Anybody may read quokkavoucher');
		$I->seeInSource('Pelicanfeather');
	}

	public function aPostHoldingABlockIsStillFoundByItsThreadsName(AcceptanceTester $I)
	{
		$I->loginToForum('userpostslurker');

		$this->search($I, 'Fixture Thread A');

		$I->seeInSource('Pelicanfeather');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $pattern
	 * @return void
	 */
	private function search(AcceptanceTester $I, $pattern)
	{
		$I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
		$I->sendPostRequest('/userposts.php?0.forums.'.$this->author, array('fsearch' => '1', 'f_query' => $pattern));
		$I->seeResponseCodeIs(200);
	}
}
