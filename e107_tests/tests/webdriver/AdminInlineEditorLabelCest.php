<?php

/**
 * What the admin area's edit-in-place control shows of the labels it offers, once a choice has been saved and drawn again.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class AdminInlineEditorLabelCest
{
	const LABEL = 'Staff & <details open ontoggle=window.__il=1>d</details>';

	const CLASS_ID = 60;

	const LINK = 'a.e-editable[data-name=user_class]';

	public function _before(\WebDriverTester $I)
	{
		$I->haveUserClass(self::CLASS_ID, htmlspecialchars(self::LABEL, ENT_QUOTES));

		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');
	}

	public function aSavedChoiceIsDrawnAsText(\WebDriverTester $I)
	{
		$this->tickTheClassAndSave($I);

		$I->waitForJS('return document.querySelector("'.self::LINK.'").textContent.indexOf("Staff") !== -1;', 10);
		$I->assertStringContainsString(self::LABEL, $I->executeJS('return document.querySelector("'.self::LINK.'").textContent;'));

		$I->assertNull($I->executeJS('return window.__il === undefined ? null : window.__il;'), 'A label ran as markup.');
	}

	public function anUnencodedLabelIsReadWithoutRunningIt(\WebDriverTester $I)
	{
		$I->click(self::LINK);
		$I->waitForElementVisible('.editable-checklist', 10);
		$I->executeJS('jQuery(arguments[0]).editable("option", "source", [{value: "253", text: arguments[1]}]).editable("setValue", ["253"]);',
			array(self::LINK, self::LABEL));

		$I->assertSame('Staff & d', $I->executeJS('return document.querySelector("'.self::LINK.'").textContent;'));
		$I->assertNull($I->executeJS('return window.__il === undefined ? null : window.__il;'), 'A label ran as markup.');
	}

	public function aLabelIsOfferedAsItReads(\WebDriverTester $I)
	{
		$this->tickTheClassAndSave($I);
		$I->waitForElementNotVisible('.popover', 10);

		$I->click(self::LINK);
		$I->waitForElementVisible('.editable-checklist', 10);

		$I->assertContains(self::LABEL, $I->executeJS('return Array.prototype.map.call(document.querySelectorAll(".editable-checklist label"),'
			.' function (label) { return label.textContent.trim(); });'));
	}

	/**
	 * Saves the class on the first user listed, the answer an accepted save gets standing in for the server's.
	 */
	private function tickTheClassAndSave(\WebDriverTester $I)
	{
		$I->executeJS('jQuery.ajax = function () { return jQuery.Deferred().resolve("").promise(); };');
		$I->click(self::LINK);
		$I->waitForElementVisible('.editable-checklist', 10);
		$I->checkOption('.editable-checklist input[value="'.self::CLASS_ID.'"]');
		$I->click('.editable-submit');
	}
}
