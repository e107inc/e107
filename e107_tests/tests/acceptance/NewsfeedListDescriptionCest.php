<?php

/**
 * The newsfeed lists never render a feed's stored description as markup.
 */
class NewsfeedListDescriptionCest
{
	const ROUTE_ADMIN_LIST = '/e107_plugins/newsfeed/admin_config.php?mode=main&action=list';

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

	public function theAdminListPrintsADescriptionWithoutItsMarkup(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsfeed');
		$I->haveInDatabase('e107_newsfeed', $this->feed('Marked q7n', 'Partner news q7n <kbd>q7n key</kbd>'));
		$I->loginAsDelegatedAdmin('p7nfdesc', '0');

		$I->sendPostRequest(self::ROUTE_ADMIN_LIST, array(
			'etrigger_ecolumns' => 'Save',
			'e-columns'         => array('newsfeed_name', 'newsfeed_description', 'options'),
			'e-token'           => $I->grabFreshAdminToken(self::ROUTE_ADMIN_LIST),
		));

		$I->amOnPage(self::ROUTE_ADMIN_LIST);

		$I->see('Partner news q7n q7n key');
		$I->dontSeeElement('kbd');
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
