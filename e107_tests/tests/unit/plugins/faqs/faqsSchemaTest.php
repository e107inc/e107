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
 * The answers in the FAQ page's structured data: plain text in the schema template of one piece, and as v2.3 filled them in a theme's own start, item and end.
 */
class faqsSchemaTest extends \Test\Unit
{
	protected function _before()
	{
		e107::getPlugin()->install('faqs');
		e107::getDb()->createQueryBuilder()->delete('faqs')->where('faq_id', '>', 0)->execute();

		$category = e107::getDb()->createQueryBuilder()->insert('faqs_info')->insertGetId(array(
			'faq_info_title' => 'Probe', 'faq_info_about' => '', 'faq_info_class' => e_UC_PUBLIC, 'faq_info_sef' => 'probe'));
		e107::getDb()->createQueryBuilder()->insert('faqs')->insertGetId(array(
			'faq_parent' => $category, 'faq_question' => 'Probe?', 'faq_answer' => '<p>One<br />two</p>', 'faq_datestamp' => 1262304000, 'faq_author' => 1));
	}

	protected function _after()
	{
		e107::getPlugin()->uninstall('faqs', array('delete_tables' => true));
	}

	public function testTheShippedTemplateGetsTheAnswerAsText()
	{
		self::assertSame("One\ntwo", $this->answer(''));
	}

	public function testAThemesV23TemplateGetsItAsBefore()
	{
		self::assertSame('Onetwo', $this->answer("\$template = e107::getTemplate('faqs', true); "
			."\$template['schema'] = array('start' => '{\"@type\": \"FAQPage\", \"mainEntity\": [', 'item' => '{\"acceptedAnswer\": {\"text\": \"{FAQ_ANSWER}\"}}', 'end' => ']}'); "
			."e107::setRegistry('plugin/faqs/templates/faqs/ext', \$template); "));
	}

	/**
	 * @param string $seed PHP run before the FAQ page
	 * @return string the answer in the page's structured data
	 */
	private function answer($seed)
	{
		$page = $this->renderInBootedCli('e107_plugins/faqs/faqs.php', $seed, self::BUFFERED);

		self::assertSame(1, preg_match('#<script type="application/ld\+json">(.*?FAQPage.*?)</script>#s', $page, $schema), $page);

		$data = json_decode($schema[1], true);

		return trim($data['mainEntity'][0]['acceptedAnswer']['text']);
	}
}
