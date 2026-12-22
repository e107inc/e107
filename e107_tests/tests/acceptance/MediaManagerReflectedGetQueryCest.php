<?php

/**
 * The media picker prints its for, tagid, path, bbcode and search request values into its markup as text.
 *
 * @see e107_admin/image.php
 * @see e107_handlers/media_class.php mediaSelectNav(), mediaSelect(), browserCarouselItem(), browserCarouselItemSelector()
 */
class MediaManagerReflectedGetQueryCest
{
	const DIALOG = '/e107_admin/image.php?mode=main&action=dialog&iframe=1&image=1';

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
	}

	public function theTagidStaysInsideTheButtonAttributes(AcceptanceTester $I)
	{
		$I->amOnPage(self::DIALOG.'&for=news&tagid='.self::twice("R3TAG'x"));

		$I->dontSeeInSource("R3TAG'x");
		$I->seeInSource("data-target='R3TAG&#039;x'");
	}

	public function theForValueStaysInsideTheBrowserAndUploaderUrls(AcceptanceTester $I)
	{
		$I->amOnPage(self::DIALOG.'&for='.self::twice("R3FOR'x"));

		$I->dontSeeInSource("R3FOR'x");
	}

	public function thePathStaysInsideTheUploaderUrl(AcceptanceTester $I)
	{
		$I->amOnPage(self::DIALOG.'&for=news&path='.self::twice('R3PATH"x'));

		$I->dontSeeInSource('R3PATH"x');
	}

	public function theBbcodeAndTagidStayInsideTheSaveButton(AcceptanceTester $I)
	{
		$I->amOnPage(self::DIALOG.'&for=news&bbcode='.self::twice("R3BB'x").'&tagid='.self::twice("R3SAVE'x"));

		$I->dontSeeInSource("R3BB'x");
		$I->dontSeeInSource("R3SAVE'x");
		$I->seeInSource("data-bbcode='R3BB&#039;x' data-target='R3SAVE&#039;x'");
	}

	public function theForValueIsTextInTheDebugMessages(AcceptanceTester $I)
	{
		$I->setCookie('e107_debug_level', 'level=255');
		$I->amOnPage('/e107_admin/image.php?mode=main&action=dialog&iframe=1&image=1&for='.self::twice('R3DBG<b>'));

		$I->dontSeeInSource('R3DBG<b>');
		$I->seeInSource('For:R3DBG&lt;b&gt;');
	}

	public function theTagidStaysInsideTheNavigatorsClickHandler(AcceptanceTester $I)
	{
		$this->seeTagidInClickHandler($I, '_common_image', "R3NAV'x", 'R3NAV\\u0027x');
	}

	public function theTagidStaysInsideTheIconNavigatorsClickHandler(AcceptanceTester $I)
	{
		$this->seeTagidInClickHandler($I, '_icon', "R3ICON'x", 'R3ICON\\u0027x');
	}

	private function seeTagidInClickHandler(AcceptanceTester $I, $for, $tagid, $escaped)
	{
		$I->amOnPage('/e107_admin/image.php?mode=main&action=nav&for='.$for.'&tagid='.self::twice($tagid));

		$I->dontSeeInSource($tagid);
		$I->seeInSource('getElementById(&quot;'.$escaped.'&quot;)');
	}

	public function theYoutubeSearchStaysInsideTheItemsAttributes(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/image.php?mode=main&action=dialog&iframe=1&youtube=1&for=news&search='.self::twice('video:R3YT"\'x'));

		$I->dontSeeInSource('R3YT"');
		$I->seeInSource('src="https://i.ytimg.com/vi/R3YT&quot;&#039;x/mqdefault.jpg"');
		$I->seeInSource("data-src='https://i.ytimg.com/vi/R3YT&quot;&#039;x/mqdefault.jpg'");
		$I->seeInSource("data-preview='https://i.ytimg.com/vi/R3YT&quot;&#039;x/mqdefault.jpg'");
		$I->seeInSource("data-path='R3YT&quot;&#039;x.youtube'");
	}

	/** Encodes the value twice: the form that reaches getQuery() as a raw quote on master and on release/v2.3.x. */
	private static function twice($value)
	{
		return rawurlencode(rawurlencode($value));
	}
}
