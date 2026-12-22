<?php

/**
 * A question asked on the FAQ page is saved once, however often the visitor refreshes the page that thanks them for it.
 */
class FaqsAskedQuestionCest
{
	const PAGE = '/e107_plugins/faqs/faqs.php';

	const QUESTION = 'Is a refreshed page asked twice?';

	/** LAN_FAQS_004 */
	const THANKS = 'Your question has been saved';

	/** e_UC_PUBLIC */
	const EVERYONE = 0;

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');
		$I->havePluginPrefUntilAfter('faqs', 'submit_question', self::EVERYONE);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
		$I->dropPluginInstall('faqs');
		$I->dropPluginProbe();
	}

	/**
	 * Going back repeats the last request here, its form included, as a refresh does in a browser.
	 */
	public function refreshingAfterAskingSavesNoSecondQuestion(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE);
		$I->submitForm('#faq-ask-question', array('ask_a_question' => self::QUESTION), 'submit_a_question');

		$I->seeResponseCodeIs(200);
		$I->see(self::THANKS);
		$I->seeNumRecords(1, 'e107_faqs', array('faq_question' => self::QUESTION));

		$I->amOnPage(self::PAGE);
		$I->moveBack();

		$I->seeNumRecords(1, 'e107_faqs', array('faq_question' => self::QUESTION));
		$I->dontSee(self::THANKS);
	}
}
