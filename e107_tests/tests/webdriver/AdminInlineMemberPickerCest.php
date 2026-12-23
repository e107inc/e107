<?php

/**
 * What an administrator's list shows for a member picked in place.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class AdminInlineMemberPickerCest
{
	const LINK = 'a.e-editable[data-name=page_author]';

	/**
	 * @example ["pickjo & <details open ontoggle=window.__pick=1>d</details>", "pickjo & <details open ontoggle=window.__pick=1>d</details>"]
	 * @example ["pickjo O&#039;Brien &amp; Zoë", "pickjo O'Brien & Zoë"]
	 * @example ["pickjo O'Brien & Zoë", "pickjo O'Brien & Zoë"]
	 */
	public function aPickedMembersNameIsDrawnAsText(\WebDriverTester $I, \Codeception\Example $example)
	{
		$member = $I->haveInDatabase('e107_user', \Test\Rows::user(array('user_name' => $example[0], 'user_loginname' => 'pickjo', 'user_email' => 'pickjo@example.com')));
		$I->haveInDatabase('e107_page', array(
			'page_title' => 'pickjo', 'page_sef' => 'pickjo', 'page_author' => 1, 'page_datestamp' => time(), 'page_class' => '0',
			'page_text' => '', 'page_metakeys' => '', 'page_metadscr' => '', 'page_fields' => '', 'menu_text' => '',
		));

		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/cpage.php?mode=page&action=list&field=page_id&asc=desc');
		$this->acceptEverySave($I);
		$I->click(self::LINK);
		$I->waitForElementVisible('.editable-input .selectize-input input', 10);
		$I->executeJS('document.querySelector(".editable-input .selectized").selectize.clear();');
		$I->fillField('.editable-input .selectize-input input', 'pickjo');
		$I->waitForElementVisible('.selectize-dropdown-content .option[data-value="'.$member.'"]', 10);
		$I->click('.selectize-dropdown-content .option[data-value="'.$member.'"]');
		$I->click('.editable-submit');

		$I->waitForJS('return document.querySelector("'.self::LINK.'").textContent.indexOf("pickjo") !== -1;', 10);
		$I->assertSame($example[1], $I->executeJS('return document.querySelector("'.self::LINK.'").textContent;'));
		$I->assertSame(0, $I->executeJS('return document.querySelector("'.self::LINK.'").children.length;'));
		$I->assertNull($I->executeJS('return window.__pick === undefined ? null : window.__pick;'), 'A name ran as markup.');
	}

	/**
	 * Has the answer an accepted save gets stand in for the server's; the search for members still asks the site.
	 */
	private function acceptEverySave(\WebDriverTester $I)
	{
		$I->executeJS('var ajax = jQuery.ajax; jQuery.ajax = function (request) {'
			.' return String(request.url).indexOf("action=inline") === -1 ? ajax.apply(this, arguments) : jQuery.Deferred().resolve("").promise(); };');
	}
}
