<?php

/**
 * The newsfeed pages print a feed's stored name as the HTML its stored form stands for.
 */
class NewsfeedStoredNameCest
{
	const STORED = 'Hostq7n <span title=&quot;x autofocus onfocus=nameq7n() y&quot;>S</span>';

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('newsfeed');
		$I->dropPluginProbe();
	}

	public function theListKeepsAStoredNamesAttributeValueQuoted(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsfeed');
		$I->haveInDatabase('e107_newsfeed', $this->feed('Plain q7n {SITENAME}'));
		$I->haveInDatabase('e107_newsfeed', $this->feed(self::STORED));

		$I->amOnPage('/e107_plugins/newsfeed/newsfeed.php');
		$I->see('Hostq7n');
		$I->dontSeeElement('span[onfocus]');
		$I->seeElement('span[title="x autofocus onfocus=nameq7n() y"]');
		$I->seeInSource('>Plain q7n {SITENAME}</a>');
	}

	/**
	 * On bootstrap3, whose default style prints a caption as it is given, where bootstrap5 strips its tags.
	 *
	 * @param AcceptanceTester $I
	 * @return void
	 */
	public function aFeedsPageKeepsItsStoredNamesAttributeValueQuotedInTheCaption(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsfeed');
		$id = $I->haveInDatabase('e107_newsfeed', $this->feed(self::STORED));
		$I->haveSiteTheme('bootstrap3');

		$I->expectOutboundRequest('example.test');
		$I->amOnPage('/e107_plugins/newsfeed/newsfeed.php?show.'.$id);
		$I->see('Hostq7n');
		$I->dontSeeElement('span[onfocus]');
		$I->seeElement('span[title="x autofocus onfocus=nameq7n() y"]');
	}

	/**
	 * @param string $name as {@see e_parse::toDB()} stores it
	 * @return array<string, int|string> an e107_newsfeed row the list shows
	 */
	private function feed($name)
	{
		return array(
			'newsfeed_name' => $name, 'newsfeed_url' => 'https://example.test/q7n.xml', 'newsfeed_data' => '', 'newsfeed_timestamp' => time(),
			'newsfeed_description' => 'default', 'newsfeed_image' => 'default::5::5', 'newsfeed_active' => 3, 'newsfeed_updateint' => 3600,
		);
	}
}
