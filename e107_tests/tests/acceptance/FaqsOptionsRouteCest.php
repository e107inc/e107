<?php

/**
 * Who may open the FAQs plugin's options, which hold the classes that may add, edit and delete its questions and categories.
 *
 * @see e107_plugins/faqs/admin_config.php  faq_admin::init()
 */
class FaqsOptionsRouteCest
{
	const OPTIONS = '/e107_plugins/faqs/admin_config.php?mode=main&action=prefs';

	const QUESTIONS = '/e107_plugins/faqs/admin_config.php?mode=main&action=list';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');
		$I->havePluginPrefUntilAfter('faqs', 'admin_faq_create', 250);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropPluginInstall('faqs');
	}

	public function anAdministratorOfThePluginCannotChangeWhoMayAddQuestions(AcceptanceTester $I)
	{
		$plugin = (int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_path' => 'faqs'));
		$I->loginAsDelegatedAdmin('p7faqopt', 'P'.$plugin.'.');

		$this->postTheOptions($I);

		$I->assertSame('250', (string) $I->havePluginPref('faqs', 'admin_faq_create', 250));

		$I->amOnPage(self::OPTIONS);
		$I->dontSeeElement('[name=admin_faq_create]');
	}

	public function theMainAdministratorChangesWhoMayAddQuestions(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$this->postTheOptions($I);

		$I->assertSame('254', (string) $I->havePluginPref('faqs', 'admin_faq_create', 250));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function postTheOptions(AcceptanceTester $I)
	{
		$I->sendPostRequest(self::OPTIONS, array(
			'admin_faq_create' => '254',
			'etrigger_save'    => 'update',
			'e-token'          => $I->grabFreshAdminToken(self::QUESTIONS),
		));
	}
}
