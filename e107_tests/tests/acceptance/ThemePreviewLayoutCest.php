<?php

/**
 * A theme preview shows a layout the previewed theme declares, and any other name in its address gives the theme's default layout.
 *
 * @see e_theme::initTheme()
 */
class ThemePreviewLayoutCest
{
	const MARKUP = '<previewprobe>x</previewprobe>';

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
	}

	public function aDeclaredLayoutIsShown(AcceptanceTester $I)
	{
		$this->preview($I, 'voux', 'jumbotron_full');

		$I->seeInSource('Theme Preview Mode: <b>voux</b>');
		$I->seeElement('body#layout-jumbotron-full');
	}

	public function anUndeclaredLayoutGivesTheDefaultAndIsNotPrinted(AcceptanceTester $I)
	{
		foreach(array('voux', '_blank') as $theme)
		{
			$this->preview($I, $theme, self::MARKUP);

			$I->dontSeeElement('previewprobe');
			$I->dontSeeInSource('There is no layout in theme.php');
			$I->seeInSource('Theme Preview Mode: <b>'.$theme.'</b>');
		}
	}

	private function preview(AcceptanceTester $I, $theme, $layout)
	{
		$I->amOnPage('/index.php?themepreview='.$theme.'&layout='.rawurlencode($layout));

		$I->seeResponseCodeIs(200);
	}
}
