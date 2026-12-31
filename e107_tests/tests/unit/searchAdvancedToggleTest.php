<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * What the search page's Toggle Advanced Mode opens and closes, and what is open before anyone presses it.
 *
 * @see https://github.com/e107inc/e107/issues/4902
 */
class searchAdvancedToggleTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Helper\SearchPage;

	/**
	 * @return array what the address asks to search in
	 */
	public function searchedAreas()
	{
		return array(
			'a fresh form' => array(''),
			'a chosen area' => array('news'),
		);
	}

	/**
	 * A chosen area's filters start open, so a toggle that named them too would close them as it opened the word fields.
	 *
	 * @dataProvider searchedAreas
	 * @param string $area
	 */
	public function testTheToggleNamesTheWordFieldsAndNothingElse($area)
	{
		$xpath = $this->searchPageXPath($this->renderSearchPage($area));

		$toggle = $xpath->query("//a[contains(concat(' ', @class, ' '), ' e-expandit ')]")->item(0);

		$this->assertNotNull($toggle, 'The toggle is not on the page.');
		$this->assertSame('search-enhanced', $toggle->getAttribute('data-target'));
		$this->assertSame(1, $xpath->query("//*[@id='search-enhanced']")->length);
	}

	/**
	 * The filters of an area chosen from the Search In dropdown arrive by Ajax in this block, which nothing on core's form opens.
	 *
	 * @dataProvider searchedAreas
	 * @param string $area
	 */
	public function testTheChosenAreasFiltersAreNeverHidden($area)
	{
		$block = $this->searchPageXPath($this->renderSearchPage($area))->query("//*[@id='search-advanced']")->item(0);

		$this->assertNotNull($block, 'The advanced block is not on the page.');
		$this->assertStringNotContainsString('e-hideme', $block->getAttribute('class'));
		$this->assertStringNotContainsString('display', $block->getAttribute('style'));
	}
}
