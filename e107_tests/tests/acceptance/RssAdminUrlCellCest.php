<?php

/**
 * The RSS admin list prints a feed's stored URL as the HTML its stored form stands for.
 */
class RssAdminUrlCellCest
{
	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('rss_menu');
		$I->dropPluginProbe();
	}

	public function aStoredUrlKeepsItsAttributeValueQuotedInTheList(AcceptanceTester $I)
	{
		$I->havePluginInstalled('rss_menu');
		$I->haveInDatabase('e107_rss', $this->feed('Plain q7r', 'plainq7r'));
		$I->haveInDatabase('e107_rss', $this->feed('Hostile q7r', 'urlq7r<span title=&quot;x autofocus onfocus=urlq7r() y&quot;>S</span>'));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/rss_menu/admin_prefs.php?mode=main&action=list&field=rss_id&asc=desc');
		$I->see('Hostile q7r');
		$I->dontSeeElement('span[onfocus]');
		$I->seeElement('span[title="x autofocus onfocus=urlq7r() y"]');
		$I->seeInSource("'>plainq7r</a>");
	}

	/**
	 * @param string $name
	 * @param string $url as {@see e_parse::toDB()} stores it
	 * @return array<string, int|string> an e107_rss row
	 */
	private function feed($name, $url)
	{
		return array(
			'rss_name' => $name, 'rss_url' => $url, 'rss_topicid' => '', 'rss_path' => 'news', 'rss_text' => 'q7r',
			'rss_datestamp' => time(), 'rss_class' => 0, 'rss_limit' => 10,
		);
	}
}
