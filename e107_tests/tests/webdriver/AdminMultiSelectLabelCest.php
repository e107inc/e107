<?php

/**
 * What the admin area's drop-down for a multiple select shows of an option's label, and what it sends back.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class AdminMultiSelectLabelCest
{
	const LABEL = 'Holidays <details open ontoggle=window.__ms=1>m</details>';

	const LIST_ITEM = '#media-category + .btn-group li';

	/** @var int */
	private $item;

	public function _before(\WebDriverTester $I)
	{
		$I->haveMediaCategory(array('media_cat_category' => 'ms_holidays', 'media_cat_title' => htmlspecialchars(self::LABEL, ENT_QUOTES)));
		$I->haveMediaCategory(array('media_cat_category' => 'ms_plain', 'media_cat_title' => 'Fish &amp; chips'));
		$this->item = $I->haveMediaItem(array('media_category' => 'ms_holidays', 'media_url' => '{e_IMAGE}logo.png'));

		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/image.php?mode=main&action=edit&id='.$this->item);
		$I->waitForJS('return document.querySelector("'.self::LIST_ITEM.'") !== null;', 10);
	}

	public function aLabelIsShownAsText(\WebDriverTester $I)
	{
		$I->assertSame(0, $I->executeJS('return document.querySelectorAll("#media-category + .btn-group details").length;'),
			'The drop-down holds markup built from a label.');
		$I->assertNull($I->executeJS('return window.__ms === undefined ? null : window.__ms;'));

		$I->assertContains(self::LABEL, $this->shownLabels($I));
		$I->assertSame(self::LABEL, $this->shownChoice($I));
	}

	public function aChoiceIsStillShownAndKept(\WebDriverTester $I)
	{
		$I->assertContains('Fish & chips', $this->shownLabels($I));

		$I->executeJS('jQuery("'.self::LIST_ITEM.' input").each(function () {'
			.' if (this.checked !== (this.value === "ms_plain")) { this.click(); } });');

		$I->assertSame('Fish & chips', $this->shownChoice($I));
		$I->assertSame(array('ms_plain'), $I->executeJS('return jQuery("#media-category").val();'));
	}

	public function anEmptyChoiceIsStillSent(\WebDriverTester $I)
	{
		$I->executeJS('jQuery("'.self::LIST_ITEM.' input:checked").each(function () { this.click(); });');

		$I->assertSame('media_category[]', $I->executeJS(
			'return document.querySelector("#media-category + .btn-group > button input[type=hidden]").name;'));
	}

	public function itsButtonOpensTheListForBootstrap3AndBootstrap5(\WebDriverTester $I)
	{
		$I->assertSame(array('dropdown', 'dropdown'), $I->executeJS(
			'var button = document.querySelector("#media-category + .btn-group > button");'
			.' return [button.getAttribute("data-toggle"), button.getAttribute("data-bs-toggle")];'));
	}

	public function aListBuiltWithTheLibrarysDefaultsReadsNothingAsMarkup(\WebDriverTester $I)
	{
		$I->executeJS('var select = jQuery("<select multiple id=\'ms-own\'></select>").appendTo("body");'
			.' jQuery("<option selected></option>").val(arguments[0]).text(arguments[0]).attr("data-title", arguments[0]).appendTo(select);'
			.' select.multiselect();', array('"'.self::LABEL));

		$I->assertSame(0, $I->executeJS('return document.querySelectorAll("#ms-own + .btn-group details").length;'));
		$I->assertSame(array('"'.self::LABEL, '"'.self::LABEL, '"'.self::LABEL), $I->executeJS(
			'var group = document.querySelector("#ms-own + .btn-group");'
			.' return [group.querySelector("button").textContent.trim(), group.querySelector("li input").value,'
			.' group.querySelector("li label").getAttribute("title")];'));

		$I->executeJS('document.querySelector("#ms-own + .btn-group li input").click();');
		$I->assertEmpty($I->executeJS('return jQuery("#ms-own").val();'));

		$I->executeJS('document.querySelector("#ms-own + .btn-group li input").click();');
		$I->assertSame(array('"'.self::LABEL), $I->executeJS('return jQuery("#ms-own").val();'));
	}

	/**
	 * @return string[]
	 */
	private function shownLabels(\WebDriverTester $I)
	{
		return $I->executeJS('return Array.prototype.map.call(document.querySelectorAll("'.self::LIST_ITEM.'"),'
			.' function (item) { return item.textContent.trim(); });');
	}

	/**
	 * @return string
	 */
	private function shownChoice(\WebDriverTester $I)
	{
		return $I->executeJS('return document.querySelector("#media-category + .btn-group > button").textContent.trim();');
	}
}
