<?php

/**
 * The FAQ category as an admin edits it and as a visitor opens it.
 */
class FaqsCategoryCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('faqs');
		$I->dropPluginProbe();
	}

	public function theFriendlyAddressIsGeneratedFromTheTitle(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/faqs/admin_config.php?mode=cat&action=create');

		$I->seeElement('.e-sef-generate', array('data-src' => 'faq-info-title', 'data-target' => 'faq-info-sef'));
	}

	public function aCategoryLeadsBackToAllTheFaqs(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_faqs_info', array('faq_info_sef' => 'general'), array('faq_info_id' => 1));
		$I->amOnPage('/e107_plugins/faqs/faqs.php?cat=general');

		$I->see('General', '.breadcrumb');
		$I->click('FAQs', '.breadcrumb');

		$I->seeResponseCodeIs(200);
		$I->see('What is FAQs?');
		$I->dontSee('General', '.breadcrumb');
	}
}
