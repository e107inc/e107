<?php

/**
 * What a form's file picker shows on its button once a file has been picked in the Media Manager dialog.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class FilePickerTitleCest
{
	const TITLE = 'Minutes & notes <details open ontoggle=window.__fp=1>m</details>';

	const PATH = '{e_MEDIA_FILE}2026-12/minutes.pdf';

	const BUTTON = '#mail-attach_prev';

	public function aPickedFilesTitleIsShownAsText(\WebDriverTester $I)
	{
		$item = $I->haveMediaItem(array(
			'media_type'     => 'application/pdf',
			'media_name'     => htmlspecialchars(self::TITLE, ENT_QUOTES),
			'media_category' => '_common_file',
			'media_url'      => self::PATH,
		));

		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=create');
		$I->click('a[href="#tab-1"]');
		$I->waitForElementVisible(self::BUTTON, 10);
		$I->scrollTo(self::BUTTON, 0, -200);
		$I->click(self::BUTTON);
		$I->waitForElementVisible('#e-modal-iframe', 10);
		$I->switchToIFrame('#e-modal-iframe');
		$I->waitForElementVisible('.e-media-select[data-id="'.$item.'"]', 20);
		$I->waitForJS('return document.readyState === "complete";', 20);
		$I->click('.e-media-select[data-id="'.$item.'"]');
		$I->switchToIFrame();

		$I->waitForJS('return document.querySelector("'.self::BUTTON.'").textContent.indexOf("Minutes") !== -1;', 10);
		$I->assertSame(self::TITLE, $I->executeJS('return document.querySelector("'.self::BUTTON.'").textContent;'));
		$I->assertSame(0, $I->executeJS('return document.querySelector("'.self::BUTTON.'").children.length;'),
			'The button holds markup built from the title.');
		$I->assertNull($I->executeJS('return window.__fp === undefined ? null : window.__fp;'));
		$I->assertSame(self::PATH, $I->executeJS('return document.querySelector("#mail-attach").value;'));
	}
}
