<?php

use Codeception\Example;

/**
 * faqs.php keeps a visitor's question only when it holds enough text to be one.
 */
class FaqsQuestionLengthCest
{
	const PAGE = '/e107_plugins/faqs/faqs.php';

	const PREFS_PAGE = '/e107_plugins/faqs/admin_config.php?mode=main&action=prefs';

	/** e_UC_PUBLIC, which the test process does not define. */
	const EVERYONE = 0;

	const TOO_SHORT = 'Your question is too short';

	const LEFT_BLANK = 'left blank';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');
		$I->havePluginPrefUntilAfter('faqs', 'submit_question', self::EVERYONE);
		$I->havePluginPrefUntilAfter('faqs', 'submit_question_limit', 0);
		$I->havePluginPrefUntilAfter('faqs', 'submit_question_char_min', 20);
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

	/**
	 * @example {"question": "Why?"}
	 * @example {"question": "Why?                "}
	 * @example {"question": "Is \"it\" 'on'?"}
	 * @example {"question": "如何重置我的密码？"}
	 */
	public function aQuestionShorterThanTheMinimumIsNotKept(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('be told that my question is shorter than the site asks for');

		$before = $I->grabNumRecords('e107_faqs');
		$this->ask($I, $example['question']);

		$I->seeInSource(self::TOO_SHORT);
		$I->seeNumRecords($before, 'e107_faqs');
	}

	public function aQuestionOfTheMinimumLengthIsKept(AcceptanceTester $I)
	{
		$I->wantTo('ask a question that is exactly as long as the site asks for');

		$question = 'Prečo je tráva zlá?!';
		$I->assertSame(20, mb_strlen($question, 'UTF-8'));

		$this->ask($I, $question);

		$I->seeInDatabase('e107_faqs', array('faq_question' => $question));
	}

	/** The page stores such a question without what looks like a tag, which must not count against the visitor. */
	public function aLongEnoughQuestionWithALessThanSignIsKept(AcceptanceTester $I)
	{
		$I->wantTo('ask a question about HTML without being told that it is too short');

		$before = $I->grabNumRecords('e107_faqs');
		$this->ask($I, 'How does <div class=x> work?');

		$I->dontSeeInSource(self::TOO_SHORT);
		$I->seeNumRecords($before + 1, 'e107_faqs');
	}

	/**
	 * @example {"minimum": 0}
	 * @example {"minimum": null}
	 */
	public function aSiteWithNoMinimumRefusesABlankQuestionOnly(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('ask a very short question where the site sets no minimum');

		$I->havePluginPrefUntilAfter('faqs', 'submit_question_char_min', $example['minimum']);

		$before = $I->grabNumRecords('e107_faqs');
		$this->ask($I, ' ');
		$I->seeNumRecords($before, 'e107_faqs');

		$this->ask($I, 'Why?');
		$I->seeInDatabase('e107_faqs', array('faq_question' => 'Why?'));
	}

	public function theFormAsksTheBrowserForTheSameMinimum(AcceptanceTester $I)
	{
		$I->wantTo('be stopped by my browser before I send a question that is too short');

		$I->amOnPage(self::PAGE);

		$I->seeElement('textarea[name=ask_a_question][required][minlength="20"]');
	}

	public function aStoredMinimumOfZeroIsShownAsZero(AcceptanceTester $I)
	{
		$I->wantTo('see the zero I saved when I open the FAQ preferences again');

		$I->havePluginPrefUntilAfter('faqs', 'submit_question_char_min', 0);
		$I->loginAsAdmin();
		$I->amOnPage(self::PREFS_PAGE);

		$I->seeInField('submit_question_char_min', '0');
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
