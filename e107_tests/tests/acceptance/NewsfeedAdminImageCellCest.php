<?php

/**
 * The newsfeed admin list prints a feed's stored image as the HTML its stored form stands for.
 */
class NewsfeedAdminImageCellCest
{
	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('newsfeed');
		$I->dropPluginProbe();
	}

	public function aStoredImageKeepsItsAttributeValueQuotedInTheList(AcceptanceTester $I)
	{
		$I->havePluginInstalled('newsfeed');
		$I->haveInDatabase('e107_newsfeed', $this->feed('Plain q7i', 'https://example.test/q7i.png?a=1&b=2::5::5'));
		$I->haveInDatabase('e107_newsfeed', $this->feed('Hostile q7i', 'Imgq7i <span title=&quot;x autofocus onfocus=imgq7i() y&quot;>S</span>::5::5'));

		$I->loginAsDelegatedAdmin('nfq7i', '0', array('user_prefs' => serialize(array('admin_cols_newsfeed' => array('newsfeed_name', 'newsfeed_image')))));
		$I->amOnPage('/e107_plugins/newsfeed/admin_config.php?mode=main&action=list');
		$I->see('Imgq7i');
		$I->dontSeeElement('span[onfocus]');
		$I->seeElement('span[title="x autofocus onfocus=imgq7i() y"]');
		$I->seeInSource('https://example.test/q7i.png?a=1&b=2::5::5');
	}

	/**
	 * @param string $name
	 * @param string $image as the admin page stores it: the image, then the menu and page item counts, joined by ::
	 * @return array<string, int|string> an e107_newsfeed row
	 */
	private function feed($name, $image)
	{
		return array(
			'newsfeed_name' => $name, 'newsfeed_url' => 'https://example.test/q7i.xml', 'newsfeed_data' => '', 'newsfeed_timestamp' => time(),
			'newsfeed_description' => 'default', 'newsfeed_image' => $image, 'newsfeed_active' => 3, 'newsfeed_updateint' => 3600,
		);
	}
}
