<?php

/**
 * The search on the FAQ page finds an answer by the text in front of its [hide] block and not by the text in it, and the site search prints none of that text.
 *
 * @see e107_plugins/faqs/faqs.php faq::view_all_query()
 * @see e107_plugins/faqs/e_search.php
 */
class FaqsHiddenTextSearchCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');

		foreach(array(
			'Quokkaquestion' => 'Wombatword [hide]'.str_repeat('pelicanword ', 12).'[/hide]',
			'Dingoquestion' => 'Possumword [HIDE]'.str_repeat('pelicanword ', 12).'[h[/hide]',
			'Narwhalquestion' => 'An otterword for everybody',
		) as $question => $answer)
		{
			$I->haveInDatabase('e107_faqs', array('faq_parent' => 1, 'faq_question' => $question, 'faq_answer' => $answer, 'faq_comment' => 0, 'faq_datestamp' => time(), 'faq_author' => 1, 'faq_author_ip' => '', 'faq_tags' => '', 'faq_order' => 1));
		}
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('faqs');
	}

	public function aWordInABlockFindsNoAnswer(AcceptanceTester $I)
	{
		$this->search($I, 'pelicanword');
		$I->dontSee('Quokkaquestion');

		$this->search($I, 'otterword');
		$I->see('Narwhalquestion');
		$I->dontSee('Quokkaquestion');

		$this->search($I, 'wombatword');
		$I->see('Quokkaquestion');

		$this->search($I, 'quokkaquestion');
		$I->see('Quokkaquestion');
		$I->dontSeeInSource('pelicanword');
	}

	public function theSiteSearchPrintsNothingFromABlock(AcceptanceTester $I)
	{
		$I->amOnPage('/search.php?t=faqs&r=0&q=quokkaquestion');

		$I->see('Wombatword');
		$I->dontSeeInSource('pelicanword');

		$I->amOnPage('/search.php?t=faqs&r=0&q=dingoquestion');

		$I->see('Possumword');
		$I->dontSeeInSource('pelicanword');
	}

	private function search(AcceptanceTester $I, $words)
	{
		$I->amOnPage('/e107_plugins/faqs/faqs.php?srch='.rawurlencode($words));
		$I->seeResponseCodeIs(200);
	}
}
