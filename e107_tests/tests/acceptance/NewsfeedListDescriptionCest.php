<?php

/**
 * The newsfeed list prints each feed's stored description as text.
 */
class NewsfeedListDescriptionCest
{
	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('newsfeed');
		$I->dropPluginProbe();
	}

	public function aDescriptionTakenFromTheFeedIsPrintedAsText(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsfeed');
		$I->haveInDatabase('e107_newsfeed', $this->feed('Hostile q7n', 'Partner news q7n <img src=&quot;x&quot; alt=&quot;a onerror=q7n()//&quot;>'));
		$I->haveInDatabase('e107_newsfeed', $this->feed('Plain q7n', 'R&amp;D news q7n'));

		$I->amOnPage('/e107_plugins/newsfeed/newsfeed.php');

		$I->see('Hostile q7n');
		$I->dontSeeElement('img[onerror]');
		$I->seeInSource('Partner news q7n &lt;img src=&quot;x&quot; alt=&quot;a onerror=q7n()//&quot;&gt;');
		$I->seeInSource('R&amp;D news q7n');
	}

	/**
	 * @param string $name
	 * @param string $description as {@see e_parse::toDB()} stores it
	 * @return array<string, int|string> an e107_newsfeed row the list shows
	 */
	private function feed($name, $description)
	{
		return array(
			'newsfeed_name' => $name, 'newsfeed_url' => 'https://example.test/q7n.xml', 'newsfeed_data' => '', 'newsfeed_timestamp' => time(),
			'newsfeed_description' => $description, 'newsfeed_image' => 'default::5::5', 'newsfeed_active' => 3, 'newsfeed_updateint' => 3600,
		);
	}
}
