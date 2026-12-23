<?php

/**
 * The bbcode that the Media Manager dialog writes for the item picked in it.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class MediaCodeCest
{
	const PICK = '
		var item = Array.from(document.querySelectorAll(".e-media-select")).find(function (element) {
			return element.getAttribute(this[0]) === this[1];
		}, arguments);
		item.click();';

	const CODE = 'return document.querySelector("#bbcode_holder").value;';

	public function aFilesTitleIsTextInItsCode(\WebDriverTester $I)
	{
		$titles = array(
			'[b]Minutes[/b] & "notes", März [2026] {draft}' => '[b]Minutes[/b] & "notes", März [2026] {draft}',
			'Minutes <new> [nobr]< [/nobr]b>'               => 'Minutes &lt;new> [nobr]&lt; [/nobr]b>',
			'Minutes [/file 2] and [FILE=1] [files]'        => 'Minutes [ /file 2] and [ FILE=1] [files]',
			'Minutes, 5 < 6, I <3 it'                       => 'Minutes, 5 &lt; 6, I &lt;3 it',
		);

		$ids = array();

		foreach(array_keys($titles) as $number => $title)
		{
			$ids[] = $I->haveMediaItem(array(
				'media_type'     => 'application/pdf',
				'media_category' => '_common_file',
				'media_name'     => htmlspecialchars($title, ENT_QUOTES),
				'media_url'      => '{e_MEDIA_FILE}2026-12/minutes'.$number.'.pdf',
			));
		}

		$this->openDialog($I, 'file', '_common_file');

		foreach(array_values($titles) as $number => $inCode)
		{
			$I->executeJS(self::PICK, array('data-id', (string) $ids[$number]));
			$I->assertSame('[file='.$ids[$number].']'.$inCode.'[/file]', $I->executeJS(self::CODE));
		}
	}

	public function anImagesAddressIsTextInItsCode(\WebDriverTester $I)
	{
		$this->seeAddressesInCodes($I, 'img', 'page', 'page_image', '[img style=width:300px;]%s[/img]');
	}

	public function anIconsAddressIsTextInItsCode(\WebDriverTester $I)
	{
		$this->seeAddressesInCodes($I, 'icon', '_icon', '_icon_16', '[icon]%s[/icon]');
	}

	public function anAlternativeTextStaysWhole(\WebDriverTester $I)
	{
		$I->haveMediaItem(array('media_name' => 'Sea', 'media_category' => 'page_image', 'media_url' => '/sea.png'));
		$this->openDialog($I, 'img', 'page');

		$I->executeJS(self::PICK, array('data-path', '/sea.png'));
		$I->executeJS('jQuery("#alt").val("Sea [north], 5 < 6").trigger("keyup").trigger("change");');
		$I->assertSame('[img style=width:300px;&alt=Sea+[north%5D,+5+%3C+6]/sea.png[/img]', $I->executeJS(self::CODE));
	}

	private function seeAddressesInCodes(\WebDriverTester $I, $tag, $for, $category, $code)
	{
		$addresses = array(
			'{e_MEDIA_IMAGE}2026-12/sea [1] (2).png' => '{e_MEDIA_IMAGE}2026-12/sea [1] (2).png',
			"/sea.php?a=1&b=2&c[]=O'Brien"           => "/sea.php?a=1&b=2&c[]=O'Brien",
			'/sea.png?q=<b>'                         => '/sea.png?q=%3Cb>',
			'/sea.png?q=[/'.$tag.' 2]['.$tag.'][b]'  => '/sea.png?q=%5B/'.$tag.' 2]%5B'.$tag.'][b]',
		);

		foreach(array_keys($addresses) as $address)
		{
			$I->haveMediaItem(array('media_name' => 'Sea', 'media_category' => $category, 'media_url' => htmlspecialchars($address, ENT_QUOTES)));
		}

		$this->openDialog($I, $tag, $for);

		foreach($addresses as $address => $inCode)
		{
			$I->executeJS(self::PICK, array('data-path', $address));
			$I->assertSame(sprintf($code, $inCode), $I->executeJS(self::CODE));
		}
	}

	private function openDialog(\WebDriverTester $I, $tag, $for)
	{
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/image.php?mode=main&action=dialog&for='.$for.'&tagid=page-text&iframe=1&bbcode='.$tag);
		$I->waitForJS('return document.readyState === "complete" && document.querySelectorAll(".e-media-select").length > 0;', 20);
	}
}
