<?php

use Codeception\Example;

/**
 * faqs.php keeps a visitor's question only when there is text in it.
 */
class FaqsBlankQuestionCest
{
	const PAGE = '/e107_plugins/faqs/faqs.php';

	/** e_UC_PUBLIC, which the test process does not define. */
	const EVERYONE = 0;

	const LEFT_BLANK = 'left blank';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');
		$I->havePluginPrefUntilAfter('faqs', 'submit_question', self::EVERYONE);
		$I->havePluginPrefUntilAfter('faqs', 'submit_question_limit', 0);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropPluginInstall('faqs');
		$I->dropPluginProbe();
	}

	/**
	 * @example {"question": ""}
	 * @example {"question": "   "}
	 * @example {"question": "\r\n\r\n\t"}
	 * @example {"question": "<b></b><i></i><u></u>"}
	 * @example {"question": "\u00a0\u3000\u200b"}
	 * @example {"question": "&nbsp;&nbsp;&nbsp;&nbsp;"}
	 */
	public function aBlankQuestionIsNotKept(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('be told that I sent the question form without a question');

		$before = $I->grabNumRecords('e107_faqs');
		$this->ask($I, $example['question']);

		$I->seeInSource(self::LEFT_BLANK);
		$I->seeNumRecords($before, 'e107_faqs');
	}

	public function aShortQuestionIsKept(AcceptanceTester $I)
	{
		$I->wantTo('ask a question of one word');

		$this->ask($I, 'Why?');

		$I->seeInDatabase('e107_faqs', array('faq_question' => 'Why?'));
	}

	public function theFormAsksTheBrowserToRequireAQuestion(AcceptanceTester $I)
	{
		$I->wantTo('be stopped by my browser before I send an empty question');

		$I->amOnPage(self::PAGE);

		$I->seeElement('textarea[name=ask_a_question][required]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $question
	 * @return void
	 */
	private function ask(AcceptanceTester $I, $question)
	{
		$I->amOnPage(self::PAGE);

		$I->sendPostRequest(self::PAGE, array(
			'submit_a_question' => 'Submit',
			'ask_a_question'    => $question,
			'e-token'           => $I->grabToken(),
		));
	}
}
