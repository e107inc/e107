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
 * A FAQ category's title, stored as toDB() stores an administrator's text, ahead of each of its questions in the search results.
 */
class faqs_searchCategoryTitleTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	const POSTED = '<b title="x onmouseover=faqs_searchCategoryTitleTest() y">Probe</b>';

	public function testAResultPrintsTheTitleAsItsAuthorWroteIt()
	{
		$preTitle = $this->preTitleFor(e107::getParser()->toDBWithoutScript(self::POSTED));

		self::assertSame(array(), $this->handlerAttributes($preTitle), $preTitle);
		self::assertSame(array('x onmouseover=faqs_searchCategoryTitleTest() y'), $this->attributesOf($preTitle, '//b/@title'), $preTitle);
	}

	public function testAResultPrintsAPlainTitleAsBefore()
	{
		self::assertSame('General | ', $this->preTitleFor('General'));
	}

	public function testAResultPrintsAShortcodeInATitleAsTyped()
	{
		self::assertSame('General {SITENAME} LAN_SEARCH | ', $this->preTitleFor('General {SITENAME} LAN_SEARCH'));
		self::assertSame('LAN_SEARCH | ', $this->preTitleFor('LAN_SEARCH'));
	}

	/**
	 * @param string $title the category title as stored
	 * @return string the text the results page prints ahead of the question
	 */
	private function preTitleFor($title)
	{
		require_once(e_HANDLER.'search_class.php');
		e107::plugLan('faqs', 'global', true);
		require_once(e_PLUGIN.'faqs/e_search.php');

		$addon = new faqs_search();
		$addon->setParams(array());

		$res = $addon->compile(array(
			'faq_id'         => 1,
			'faq_info_id'    => 1,
			'faq_info_title' => $title,
			'faq_info_sef'   => 'a-category',
			'faq_info_class' => 0,
			'faq_question'   => 'A question',
			'faq_answer'     => 'An answer',
			'faq_tags'       => '',
			'faq_datestamp'  => 1674995700,
		));

		return $res['pre_title'];
	}
}
