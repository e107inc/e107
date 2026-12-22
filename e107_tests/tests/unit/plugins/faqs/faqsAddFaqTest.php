<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * Code written for v2.3 may still call {@see faq::add_faq()}, which now prints the ask-a-question form (#7328).
 */
class faqsAddFaqTest extends \Test\Unit
{
	public function testAddFaqPrintsTheAskAQuestionForm()
	{
		$printed = $this->printedByAddFaq('e_UC_PUBLIC');

		self::assertStringContainsString("name='ask_a_question'", $printed);
		self::assertStringContainsString('faqs.php?main', $printed);
		self::assertStringNotContainsString('faq_submit', $printed);
	}

	public function testAddFaqPrintsNoFormForAVisitorWhoMayNotAsk()
	{
		$printed = $this->printedByAddFaq('e_UC_NOBODY');

		self::assertStringNotContainsString('ask_a_question', $printed);
		self::assertStringContainsString('faqs.php?main', $printed);
	}

	/**
	 * @param string $class the constant naming who may ask a question
	 * @return string what add_faq() prints once the FAQ page that declares its class has run
	 */
	private function printedByAddFaq($class)
	{
		$seed = "e107::getPlugConfig('faqs')->setPref(array('submit_question' => ".$class.", 'submit_question_language' => 1)); "
			.self::echoAfterPage("(new faq)->add_faq('new', 1, 0);");

		return self::echoedAfterPage($this->renderInBootedCli('e107_plugins/faqs/faqs.php', $seed, self::BUFFERED));
	}
}
