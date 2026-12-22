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
		self::assertLessThanOrEqual(1, substr_count($body, self::TITLE), "The title belongs on the printed page once.\n".$body);
	}
}
