<?php

/**
 * The top posters list ranks each member by their own level, whoever is viewing it.
 */
class TopPostersRankCest
{
	const MEMBER = 'top_posters_rank';

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
	}

	public function aForumModeratorSeesAMembersLevelRankNotTheModeratorRank(AcceptanceTester $I)
	{
		$member = $I->haveForumMember(self::MEMBER);
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $member, 'user_plugin_forum_posts' => 5));

		$I->loginAsAdmin();
		$I->amOnPage('/top.php?0.top.forum.10');

		$rank = "//tr[td/a[normalize-space()='".self::MEMBER."']]/td[4]";
		$I->seeElement($rank."//img[contains(@src, '/ranks/lev')]");
		$I->dontSeeElement($rank."//img[contains(@src, 'moderator')]");
	}
}
