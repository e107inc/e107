<?php

/**
 * The box that offers to share a news item once it is saved shows the item as it is stored.
 *
 * @see social_admin::process()
 */
class AdminNewsShareBoxCest
{
	const ROUTE = '/e107_admin/newspost.php?mode=main&action=edit&id=';

	public function theShareBoxShowsTheTitleAndDescriptionThatWereSaved(AcceptanceTester $I)
	{
		$item = $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title'            => 'k5 &lt;i&gt;title&lt;/i&gt;',
			'news_meta_description' => 'k5 &lt;i&gt;text&lt;/i&gt;',
			'news_class'            => '0',
		)));

		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE.$item);
		$I->submitForm(array('xpath' => "//form[.//input[@name='news_title']]"), array(), 'etrigger_submit');

		$I->seeInDatabase('e107_news', array('news_id' => $item, 'news_title' => 'k5 title', 'news_meta_description' => 'k5 text'));
		$I->see('k5 title', '.social-plugin h4');
		$I->see('k5 text', '.social-plugin small');
		$I->dontSeeElement('.social-plugin h4 i');
		$I->dontSeeElement('.social-plugin small i');
	}
}
