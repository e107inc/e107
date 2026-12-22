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
 */
class faqsV23SchemaTest extends \Test\Unit
{
	protected function _before()
	{
		e107::getPlugin()->install('faqs');
		e107::getDb()->createQueryBuilder()->delete('faqs')->where('faq_id', '>', 0)->execute();

		$category = e107::getDb()->createQueryBuilder()->insert('faqs_info')->insertGetId(array(
			'faq_info_title' => 'Probe', 'faq_info_about' => '', 'faq_info_class' => e_UC_PUBLIC, 'faq_info_sef' => 'probe'));

		$order = 0;

		foreach(array('First' => "<p>One &amp; <a href=\"https://example.test/\">\"two\"</a></p>\n<p>three</p>", 'Second' => 'Two') as $question => $answer)
		{
			e107::getDb()->createQueryBuilder()->insert('faqs')->insertGetId(array(
				'faq_parent' => $category, 'faq_question' => $question, 'faq_answer' => $answer, 'faq_datestamp' => 1262304000, 'faq_author' => 1, 'faq_order' => ++$order));
		}
	}

	protected function _after()
	{
		e107::getPlugin()->uninstall('faqs', array('delete_tables' => true));
	}

	public function testThePageOfV2314PublishesItsQuestionsAsAnFaqPage()
	{
		$files = codecept_data_dir('faqs_v2.3.14/');
		$page = $this->outputOfBootedCli("require_once(".var_export($files.'faqs_shortcodes.php', true)."); "
			."require(".var_export($files.'templates/faqs_template.php', true)."); "
			."e107::setRegistry('plugin/faqs/templates/faqs/ext', \$FAQS_TEMPLATE); "
			."require(".var_export($files.'faqs.php', true).");", self::BUFFERED);

		self::assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $page, $schema), $page);

		$data = json_decode($schema[1], true);

		self::assertSame('FAQPage', $data['@type'], $schema[1]);
		self::assertSame(array('First', 'Second'), array_column($data['mainEntity'], 'name'));
		self::assertSame('One & two three', trim(preg_replace('/\s+/', ' ', $data['mainEntity'][0]['acceptedAnswer']['text'])));
		self::assertSame('Two', $data['mainEntity'][1]['acceptedAnswer']['text']);
	}
}
