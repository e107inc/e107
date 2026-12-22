<?php

/**
 * The feeds that name an author's address show what is stored of it as text.
 */
class ForumFeedAuthorAddressCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->havePluginInstalled('rss_menu');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropForumProbe();
		$I->dropPluginProbe();
	}

	public function markupInAnAddressIsTextInRss092(AcceptanceTester $I)
	{
		$I->assertSame('mlf<<i xmlns="urn:x">jo</i>@nospam.com>', $this->authorIn($I, 1, 'author', '<i xmlns="urn:x">jo</i>@example.com'));
	}

	public function markupInAnAddressIsTextInAtom(AcceptanceTester $I)
	{
		$I->assertSame('<i xmlns="urn:x">jo</i>@nospam.com', $this->authorIn($I, 4, 'email', '<i xmlns="urn:x">jo</i>@example.com'));
	}

	public function anAddressStoredEncodedReadsAsTyped(AcceptanceTester $I)
	{
		$I->assertSame("o'neill@nospam.com", $this->authorIn($I, 4, 'email', 'o&#039;neill@example.com'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $type the feed format rss.php builds: 1 for RSS 0.92, 4 for Atom
	 * @param string $element
	 * @param string $address as stored for the member whose topic the feed lists
	 * @return string the text of the feed's last $element
	 */
	private function authorIn(AcceptanceTester $I, $type, $element, $address)
	{
		$ids = $I->haveForumStructure();
		$member = $I->haveMember('mlf', 'CorrectHorse1', array('user_email' => $address));
		$thread = $I->haveForumThread('Topic', $ids['forumA'], $member);
		$I->haveForumPost('Post', $thread, $ids['forumA'], $member);
		$I->haveInDatabase('e107_rss', array(
			'rss_name' => 'Topics', 'rss_url' => 'forumtopic', 'rss_topicid' => '*', 'rss_path' => 'forum', 'rss_text' => 'fixture',
			'rss_datestamp' => time(), 'rss_class' => 0, 'rss_limit' => 10,
		));
		$I->purgeForumPermCache();
		$I->resetAllCookies();

		$I->amOnPage('/e107_plugins/rss_menu/rss.php?forumtopic.'.$type.'.'.$thread);

		$feed = new DOMDocument();
		$I->assertTrue($feed->loadXML(trim($I->grabPageSource())));
		$elements = $feed->getElementsByTagName($element);

		return $elements->item($elements->length - 1)->textContent;
	}
}
