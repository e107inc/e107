<?php

/**
 * A visitor's text naming one of the page's placeholders adds nothing to the element it is printed in, and the theme's own placeholders are filled.
 */
class PagePlaceholdersCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap5');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropThemeFixtures();
	}

	public function aTagInTheAddressAddsNoAttribute(AcceptanceTester $I)
	{
		$I->amOnPage('/news.php?tag='.rawurlencode('{---CAPTION---} data-added=1 x'));

		$I->seeElement('//meta[contains(@content, "Tag:")]');
		$I->dontSeeElement('//*[@data-added]');
	}

	public function theThemesPlaceholdersAreFilled(AcceptanceTester $I)
	{
		$I->amOnPage('/news.php?tag=foo');

		$I->see('Tag: "foo"', 'h1');
		$I->seeElement('ul.breadcrumb');
		$I->dontSeeInSource('{---');
	}
}
