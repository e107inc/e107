<?php

/**
 * What the admin area's edit-in-place control makes of a text in brackets and of a list of choices written by hand.
 *
 * Master only: release/v2.3.x has no webdriver suite.
 */
class AdminInlineEditorTextCest
{
	const LINK = 'a.e-editable[data-name=category_name]';

	const BOX = '.editable-input input';

	/**
	 * @example ["[1, 2]"]
	 * @example ["{a: 1}"]
	 * @example ["{\"a\":1}"]
	 * @example ["[Solved]"]
	 */
	public function aTextInBracketsKeepsThemWhenItIsChanged(\WebDriverTester $I, \Codeception\Example $example)
	{
		$I->updateInDatabase('e107_news_category', array('category_name' => $example[0]), array('category_id' => 1));
		$this->openTheCategories($I);

		$I->executeJS('jQuery.ajax = function (options) { window.__sent = options.data.value; return jQuery.Deferred().resolve("").promise(); };');

		$I->click(self::LINK);
		$I->waitForElementVisible(self::BOX, 10);
		$I->seeInField(self::BOX, $example[0]);

		$I->fillField(self::BOX, $example[0].' two');
		$I->click('.editable-submit');
		$I->waitForJS('return document.querySelector("'.self::LINK.'").textContent.indexOf(" two") !== -1;', 10);
		$I->assertSame($example[0].' two', $I->executeJS('return window.__sent;'));
		$I->assertSame($example[0].' two', $I->executeJS('return document.querySelector("'.self::LINK.'").textContent;'));
	}

	public function aTextReadsInTheBoxAsItReadsInTheList(\WebDriverTester $I)
	{
		$I->updateInDatabase('e107_news_category', array('category_name' => '5&quot; x 7&quot; &amp; more'), array('category_id' => 1));
		$this->openTheCategories($I);

		$I->click(self::LINK);
		$I->waitForElementVisible(self::BOX, 10);
		$I->assertSame('5" x 7" & more', $I->executeJS('return document.querySelector("'.self::LINK.'").textContent;'));
		$I->seeInField(self::BOX, '5" x 7" & more');
	}

	/**
	 * @example ["{'0':'Never','7':'It\\'s a week'}", "Never|It's a week"]
	 * @example ["[{value: 0, text: 'Never'}, {value: 7, text: 'A week'}]", "Never|A week"]
	 * @example ["[{\"value\":0,\"text\":\"Never\"}]", "Never"]
	 */
	public function aListOfChoicesWrittenByHandIsOffered(\WebDriverTester $I, \Codeception\Example $example)
	{
		$this->openTheCategories($I);
		$I->executeJS('jQuery("<a href=\'#\' id=\'byhand\' class=\'e-editable\' data-name=\'x\' data-type=\'select\' data-pk=\'1\' data-url=\'#\'>Never</a>")'
			.'.attr("data-source", arguments[0]).prependTo("div.e-container");', array($example[0]));

		$I->click('#byhand');
		$I->waitForElementVisible('.editable-input select', 10);
		$I->assertSame($example[1], $I->executeJS('return Array.prototype.map.call(document.querySelectorAll(".editable-input option"), function (option) { return option.textContent; }).join("|");'));
	}

	/**
	 * @example ["text", "[1, 2]"]
	 * @example ["textarea", "{a: 1}"]
	 * @example ["textarea", "{a: 1}", "{a: 1}\n"]
	 * @example ["text", "007"]
	 */
	public function aLinkWrittenByHandOpensWithItsText(\WebDriverTester $I, \Codeception\Example $example)
	{
		$this->openTheCategories($I);
		$I->executeJS('jQuery("<a href=\'#\' id=\'byhand\' class=\'e-editable\' data-name=\'x\' data-pk=\'1\' data-url=\'#\'>Text</a>")'
			.'.attr({"data-type": arguments[0], "data-value": arguments[1]}).prependTo("div.e-container");', array($example[0], isset($example[2]) ? $example[2] : $example[1]));

		$I->click('#byhand');
		$I->waitForElementVisible('.editable-input .form-control', 10);
		$I->assertSame($example[1], $I->executeJS('return document.querySelector(".editable-input .form-control").value;'));
	}

	public function aChoiceAndARowWithAKeyInBracketsKeepThem(\WebDriverTester $I)
	{
		$this->openTheCategories($I);
		$I->executeJS('jQuery.ajax = function (options) { window.__sent = options.data; return jQuery.Deferred().resolve("").promise(); };'
			.'jQuery("<a href=\'#\' id=\'byhand\' class=\'e-editable\' data-name=\'x\' data-type=\'select\' data-url=\'#\'>Ex</a>")'
			.'.attr({"data-source": arguments[0], "data-value": arguments[1], "data-pk": arguments[2]}).prependTo("div.e-container");', array('{"[x]":"Ex","y":"Why"}', "[x]\n", "[row]\n"));

		$I->click('#byhand');
		$I->waitForElementVisible('.editable-input select', 10);
		$I->assertSame('[x]', $I->executeJS('return document.querySelector(".editable-input select").value;'));

		$I->selectOption('.editable-input select', 'y');
		$I->click('.editable-submit');
		$I->waitForJS('return window.__sent !== undefined;', 10);
		$I->assertSame('y [row]', $I->executeJS('return window.__sent.value + " " + window.__sent.pk;'));
	}

	private function openTheCategories(\WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/newspost.php?mode=cat&action=list');
		$I->waitForElementVisible(self::LINK, 10);
	}
}
