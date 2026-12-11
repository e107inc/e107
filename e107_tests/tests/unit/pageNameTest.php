<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A page that sets no breadcrumb of its own is named by its own caption, whatever a search box or an email icon elsewhere on it loaded.
 *
 * @see https://github.com/e107inc/e107/issues/7284
 */
class pageNameTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Helper\SearchPage;

	const CRUMB = 'E107-BREADCRUMB:';

	public function testTheBookListingIsNamedByItsCaptionBesideASearchBox()
	{
		self::assertSame(array('Articles'), $this->bookListingCrumbs($this->searchBox()));
	}

	public function testTheBookListingIsNamedByItsCaptionBesideAnEmailIcon()
	{
		self::assertSame(array('Articles'), $this->bookListingCrumbs("require_once(e_HANDLER.'emailprint_class.php'); "));
	}

	public function testThePrintPageIsStillTitledPrinterFriendly()
	{
		$output = $this->renderWithBreadcrumb('print.php', $this->printablePlugin(), array('e_QUERY' => 'plugin:_blank'));

		self::assertSame('Printer Friendly | '.SITENAME, $this->searchPageXPath($output)->query('//title')->item(0)->textContent);
	}

	public function testThePrintPageKeepsTheNameALanguagePackGaveIt()
	{
		$output = $this->renderWithBreadcrumb('print.php', $this->printablePlugin(), array('e_QUERY' => 'plugin:_blank', 'PAGE_NAME' => 'Druckerfreundlich'));

		self::assertSame('Druckerfreundlich | '.SITENAME, $this->searchPageXPath($output)->query('//title')->item(0)->textContent);
	}

	public function testTheEmailPageIsStillNamedEmail()
	{
		$output = $this->renderWithBreadcrumb('email.php', "e107::coreLan('email'); ", array('e_QUERY' => 'news.1'));

		self::assertSame(array('Email'), $this->crumbs($output));
		self::assertSame('Email | '.SITENAME, $this->searchPageXPath($output)->query('//title')->item(0)->textContent);
	}

	public function testTheSearchPageIsStillNamedSearch()
	{
		$output = $this->renderWithBreadcrumb('search.php', $this->searchBox(), array());

		self::assertSame(array('Search'), $this->crumbs($output));
		self::assertSame('Search | '.SITENAME, $this->searchPageXPath($output)->query('//title')->item(0)->textContent);
		self::assertSame('Search '.SITENAME, trim($this->searchPageXPath($output)->query('//h2[contains(@class, "caption")]')->item(0)->textContent));
	}

	public function testTheSearchPageKeepsTheNameALanguagePackGaveIt()
	{
		$output = $this->renderWithBreadcrumb('search.php', '', array('PAGE_NAME' => 'Suche'));

		self::assertSame(array('Suche'), $this->crumbs($output));
		self::assertSame('Suche | '.SITENAME, $this->searchPageXPath($output)->query('//title')->item(0)->textContent);
	}

	public function testTheSearchAdminPageIsStillTitledSearch()
	{
		$page = $this->openAdminPage('e107_admin/search.php', '', 'X');

		self::assertStringStartsWith('Search - ', $this->searchPageXPath($page)->query('//title')->item(0)->textContent, $page);
	}

	private function printablePlugin()
	{
		return "e107::getConfig()->setPref('e_print_list/_blank', '_blank'); ";
	}

	private function searchBox()
	{
		return "e107::getParser()->parseTemplate('{SEARCH}', true); ";
	}

	/**
	 * @param string $seed PHP that loads what a box elsewhere on the page would, before page.php lists the books
	 * @return string[]
	 */
	private function bookListingCrumbs($seed)
	{
		return $this->crumbs($this->renderWithBreadcrumb('page.php', $seed."e107::getConfig()->set('listBooks', 1)->set('listPages', 1); ", array('e_QUERY' => '')));
	}

	/**
	 * @param string $script
	 * @param string $seed
	 * @param array $constants
	 * @return string the page, then {@see pageNameTest::CRUMB} and what {---BREADCRUMB---} printed for it
	 */
	private function renderWithBreadcrumb($script, $seed, array $constants)
	{
		$php = "chdir(".var_export(APP_PATH, true)."); ".$seed."require_once(".var_export(APP_PATH.'/'.$script, true)."); ";
		$php .= "\$magic = e107::getRender()->getMagicShortcodes(); echo ".var_export(self::CRUMB, true).".\$magic['{---BREADCRUMB---}']; ";

		return $this->outputOfBootedCli($php, self::buffered(), $constants);
	}

	/**
	 * @param string $output
	 * @return string[] the text of each crumb after the home link
	 */
	private function crumbs($output)
	{
		$parts = explode(self::CRUMB, $output);
		self::assertGreaterThan(1, count($parts), $output);

		$crumbs = array();

		foreach($this->searchPageXPath(end($parts))->query('//ul[contains(@class, "breadcrumb")]/li[contains(@class, "breadcrumb-item")][position() > 1]') as $item)
		{
			$crumbs[] = trim($item->textContent);
		}

		return $crumbs;
	}
}
