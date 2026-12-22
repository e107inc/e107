<?php

/**
 * The forum index lists the forums its caller may view, and none to a caller who may view none.
 */
class ForumIndexViewListCest
{
	const INDEX = '/e107_plugins/forum/forum.php';

	/** e_UC_MEMBER */
	const CLASS_MEMBERS = 253;

	/** A class nobody below is in. */
	const CLASS_STAFF = 202;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_A, 'fixture_mod_a');
		$I->haveUserClass(self::CLASS_STAFF, 'fixture_staff');
		$I->logoutFromForum();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropThemeFixtures();
		$I->purgeForumPermCache();
		$I->dropForumProbe();
	}

	public function aGuestWhoMayViewNoForumIsListedNone(AcceptanceTester $I)
	{
		$this->haveForumIn($I, 'Members', self::CLASS_MEMBERS);
		$I->purgeForumPermCache();

		$I->resetAllCookies();
		$I->amOnPage(self::INDEX);

		$I->dontSee('Fixture Members Category');
		$I->dontSee('Fixture Members Forum');
		$I->see('No forums yet');
	}

	public function aMemberWhoMayViewNoForumIsListedNone(AcceptanceTester $I)
	{
		$this->haveForumIn($I, 'Staff', self::CLASS_STAFF);
		$I->haveForumMember('indexreader', (string) self::CLASS_MEMBERS);
		$I->purgeForumPermCache();

		$I->loginToForum('indexreader');
		$I->amOnPage(self::INDEX);

		$I->dontSee('Fixture Staff Category');
		$I->dontSee('Fixture Staff Forum');
		$I->see('No forums yet');

		$this->haveForumIn($I, 'Members', self::CLASS_MEMBERS);
		$I->purgeForumPermCache();
		$I->amOnPage(self::INDEX);

		$I->see('Fixture Members Forum');
		$I->dontSee('Fixture Staff Forum');
	}

	public function aGuestWhoMayViewOneForumIsListedThatOneAlone(AcceptanceTester $I)
	{
		$this->haveForumIn($I, 'Members', self::CLASS_MEMBERS);
		$this->haveForumIn($I, 'Public', 0);
		$I->purgeForumPermCache();

		$I->resetAllCookies();
		$I->amOnPage(self::INDEX);

		$I->see('Fixture Public Forum');
		$I->dontSee('Fixture Members Category');
		$I->dontSee('Fixture Members Forum');
		$I->dontSee('No forums yet');
	}

	/**
	 * A category is listed for its sub-forums even when the forum they sit under belongs to another category.
	 */
	public function aSectionListedForItsSubForumsAloneIsClosedLikeAnyOther(AcceptanceTester $I)
	{
		$I->writeAppFile('e107_themes/bootstrap5/templates/forum/forum_template.php', <<<'PHP'
<?php
$FORUM_TEMPLATE['main']['start'] = "<div id='fixture-index'>";
$FORUM_TEMPLATE['main']['parent_start'] = "<section><h3>{PARENTNAME}</h3>";
$FORUM_TEMPLATE['main']['forum'] = "<p>{FORUMNAME}</p>";
$FORUM_TEMPLATE['main']['parent_end'] = "<hr></section>";
$FORUM_TEMPLATE['main']['end'] = "</div>";
PHP
		);
		$I->haveSiteTheme('bootstrap5');
		$host = $this->haveForumIn($I, 'Public', 0);
		$left = $I->haveForum('Fixture Left Category', 'fixture-left-category', 0, 0, 3);
		$I->haveForum('Fixture Sub-forum', 'fixture-sub-forum', $left, \Helper\ForumFixture::CLASS_MOD_A, 4, 0, null, null, $host);
		$I->purgeForumPermCache();

		$I->resetAllCookies();
		$I->amOnPage(self::INDEX);

		$I->see('Fixture Public Forum', '#fixture-index p');
		$I->see('Fixture Left Category', '#fixture-index h3');
		$I->seeNumberOfElements('#fixture-index h3', 2);
		$I->seeNumberOfElements('#fixture-index hr', 2);
	}

	/**
	 * A category open to $categoryClass holding a forum, a thread and a post open to everyone.
	 *
	 * @param AcceptanceTester $I
	 * @param string $label
	 * @param int $categoryClass
	 * @return int the forum's id
	 */
	private function haveForumIn(AcceptanceTester $I, $label, $categoryClass)
	{
		$sef = 'fixture-'.strtolower($label);

		$category = $I->haveForum('Fixture '.$label.' Category', $sef.'-category', 0, 0, 1, $categoryClass);
		$forum = $I->haveForum('Fixture '.$label.' Forum', $sef.'-forum', $category, \Helper\ForumFixture::CLASS_MOD_A, 2);
		$thread = $I->haveForumThread('Fixture '.$label.' Thread', $forum, 1);
		$I->haveForumPost('Opening post in '.$label, $thread, $forum, 1);

		return $forum;
	}
}
