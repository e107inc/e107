<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Covers print.php's own markup and styles around a news item.
 */
class printPageTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\NewsRows;

	const TITLE = 'Headline of the printed item';
	const SUMMARY = 'Summary of the printed item';
	const BODY = 'Body of the printed item';
	const EXTENDED = 'Extended text of the printed item';

	protected function _after()
	{
		$this->removeNewsItems();
	}

	/**
	 * @param array $columns news columns that differ from a published item everybody can read, with a summary and a body
	 * @return string everything print.php gives a visitor for the item
	 */
	private function printNews(array $columns = array())
	{
		$id = $this->haveNewsItem(self::TITLE, $columns + array('news_summary' => self::SUMMARY, 'news_body' => self::BODY));

		return $this->renderInBootedCli('print.php', '', self::buffered(), array('e_QUERY' => 'news.'.$id) + self::visitor());
	}

	/**
	 * @param string $page
	 * @return string what follows the head element, whose title names the item too
	 */
	private static function bodyOf($page)
	{
		$body = strstr($page, '</head>');
		self::assertNotFalse($body, "print.php printed no page.\n".$page);

		return $body;
	}

	public function testTheExtendedTextIsPrintedAfterTheBody()
	{
		$body = self::bodyOf($this->printNews(array('news_extended' => self::EXTENDED)));

		self::assertSame(1, substr_count($body, self::EXTENDED), "The extended text belongs on the printed page, once.\n".$body);
		self::assertLessThan(strpos($body, self::EXTENDED), strpos($body, self::BODY), $body);
	}

	public function testAnItemListedByTitleOnlyIsPrintedWithItsText()
	{
		$body = self::bodyOf($this->printNews(array('news_render_type' => '1')));

		self::assertStringContainsString(self::BODY, $body);
		self::assertSame(1, substr_count($body, self::TITLE), "The title belongs on the printed page once.\n".$body);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/4892
	 */
	public function testAPrintedNewsItemCarriesItsTitle()
	{
		$body = self::bodyOf($this->printNews());

		self::assertSame(1, substr_count($body, self::TITLE), "The title belongs on the printed page, once.\n".$body);
		self::assertStringContainsString('<h2>'.self::TITLE.'</h2>', $body);
		self::assertLessThan(strpos($body, self::BODY), strpos($body, self::TITLE), "The title belongs above the text.\n".$body);
	}

	public function testANewsTemplateWithoutACaptionGetsNoHeading()
	{
		$page = $this->printNews(array('news_template' => 'videos'));

		self::assertStringContainsString('view-item', self::bodyOf($page), $page);
		self::assertStringNotContainsString('<h2>', $page);
		self::assertReadNoMissingKey('caption', $page, "The template has no caption to read.\n".$page);
	}

	public function testAnItemTheVisitorMayNotReadGetsNoHeading()
	{
		$page = $this->printNews(array('news_class' => (string) e_UC_NOBODY));

		self::assertStringNotContainsString(self::BODY, $page);
		self::assertStringNotContainsString('<h2>', self::bodyOf($page));
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/4892
	 */
	public function testThePrintButtonIsHiddenOnPaperOnly()
	{
		$page = $this->printNews();

		self::assertSame(1, preg_match('/<div class="hidden-print"[^>]*>\s*<button [^>]*window\.print\(\)/', $page),
			"The button has to be marked as one that stays off the paper.\n".$page);

		$printRules = '/@media print\s*(\{(?:[^{}]++|(?1))*\})/';
		$hidden = '/\.hidden-print\s*\{\s*display:\s*none/';
		self::assertGreaterThan(0, preg_match_all($printRules, $page, $blocks), $page);

		self::assertSame(1, preg_match($hidden, implode("\n", $blocks[1])),
			"Printing has to hide what is marked hidden-print.\n".$page);
		self::assertSame(0, preg_match($hidden, preg_replace($printRules, '', $page)),
			"The screen has to show what is marked hidden-print.\n".$page);
	}
}
