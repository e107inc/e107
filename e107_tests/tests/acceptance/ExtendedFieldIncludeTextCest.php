<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An administrator outside the class that may post script saves an extended field's include text as a plain list of the parameters that {@see e107_user_extended::INCLUDE_PARAMETERS} names, and nothing that its column would drop.
 */
class ExtendedFieldIncludeTextCest
{
	const CREATE = '/e107_admin/users_extended.php?mode=main&action=create';

	const EDIT = '/e107_admin/users_extended.php?mode=main&action=edit&id=';

	const REFUSED = 'Only members of the class that can post';

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('ue_include_admin', '4.');
	}

	public function tagParametersAreSaved(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_sized', "class='tbox' size='40' maxlength='80'");

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_sized'));
	}

	public function aColonInsideAValueIsSaved(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_titled', "title='Birth date: dd/mm'");

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_titled'));
	}

	public function anEqualsSignInsideAValueIsSaved(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_example', "placeholder='e.g. one=1'");

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_example'));
	}

	public function anApostropheInAnUnquotedValueIsSaved(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_apostrophe', "title=Don't");

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_apostrophe'));
	}

	public function anEventHandlerIsRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_handler', 'autofocus onfocus=alert(document.domain)');

		$I->see(self::REFUSED);
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_handler'));
	}

	public function aHandlerRightAfterAQuotedValueIsRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_quoted', "class='tbox'onfocus=alert(1)");

		$I->see(self::REFUSED);
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_quoted'));
	}

	public function aScriptAddressIsRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_address', "type='submit' formaction='java\tscript:alert(1)'");

		$I->see(self::REFUSED);
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_address'));
	}

	public function aScriptAddressBehindACharacterReferenceIsRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_reference', "type='submit' formaction='java&#13;script:alert(1)'");

		$I->see(self::REFUSED);
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_reference'));
	}

	public function anUnclosedQuoteIsRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_unclosed', 'data-x="', array('field_placeholder' => 'x onfocus=alert(1) x'));

		$I->see(self::REFUSED);
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_unclosed'));
	}

	public function aDataParameterIsRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_data', 'class=e-ajax data-event=mouseover data-loading="&lt;img src=x ONERROR=alert(1)&gt;"');

		$I->see(self::REFUSED);
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_data'));
	}

	/**
	 * @example { "name": "include_link", "include": "class='tbox' href=/news.php" }
	 * @example { "name": "include_form", "include": "class='tbox' form='other'" }
	 * @example { "name": "include_formaction", "include": "size='40' formaction=/news.php" }
	 * @example { "name": "include_dirname", "include": "class=tbox dirname=other" }
	 * @example { "name": "include_class", "include": "class='tbox e-ajax'" }
	 * @example { "name": "include_title", "include": "title='&lt;b>Town&lt;/b>'" }
	 */
	public function aParameterOutsideTheListIsRefused(AcceptanceTester $I, \Codeception\Example $example)
	{
		$this->createTextField($I, $example['name'], $example['include']);

		$I->see(self::REFUSED);
		$I->see('maxlength, min, minlength');
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => $example['name']));
	}

	public function settingsLongerThanTheirColumnAreRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_long', 'class=tbox title='.str_repeat('a', 223));

		$I->see('may take 255 characters together');
		$I->see('These take 256');
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_long'));
	}

	public function settingsWithAnEmojiAreRefused(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_emoji', "class='tbox' title='\xF0\x9F\x98\x80 Town'");

		$I->see("can't hold an emoji");
		$I->dontSeeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_emoji'));
	}

	public function settingsThatFillTheirColumnAreSavedWhole(AcceptanceTester $I)
	{
		$this->createTextField($I, 'include_full', 'class=tbox title='.str_repeat('a', 222));

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_name' => 'include_full', 'user_extended_struct_parms' => 'class=tbox title='.str_repeat('a', 222).'^,^^,^^,^0^,^^,^'));
	}

	public function aHandlerAddedOnEditIsRefused(AcceptanceTester $I)
	{
		$id = $this->createTextField($I, 'include_edited', "class='tbox'");

		$I->amOnPage(self::EDIT.$id);
		$I->submitForm('#plugin-user-extended-form', array('field_include' => 'autofocus onfocus=alert(1)'), 'etrigger_submit');

		$I->see(self::REFUSED);
		$I->assertSame(false, strpos((string) $I->grabFromDatabase('e107_user_extended_struct', 'user_extended_struct_parms', array('user_extended_struct_id' => $id)), 'onfocus'));
	}

	public function storedIncludeTextSavesAgainUnchanged(AcceptanceTester $I)
	{
		$id = $this->createTextField($I, 'include_kept', "class='tbox'");
		$I->updateInDatabase('e107_user_extended_struct', array('user_extended_struct_parms' => 'autofocus onfocus=alert(1)^,^^,^^,^^,^^,^'), array('user_extended_struct_id' => $id));

		$I->amOnPage(self::EDIT.$id);
		$I->submitForm('#plugin-user-extended-form', array('user_extended_struct_text' => 'Relabelled'), 'etrigger_submit');

		$I->dontSee(self::REFUSED);
		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_id' => $id, 'user_extended_struct_text' => 'Relabelled'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param string $include
	 * @param array $other the field's other settings
	 * @return int|null the new field's id, null when it was not saved
	 */
	private function createTextField(AcceptanceTester $I, $name, $include, $other = array())
	{
		$I->amOnPage(self::CREATE);
		$I->submitForm('#plugin-user-extended-form', array(
			'user_extended_struct_name' => $name,
			'user_extended_struct_text' => 'Probe '.$name,
			'user_extended_struct_type' => '1',
			'field_include'             => $include,
		) + $other, 'etrigger_submit');

		$id = $I->grabFromDatabase('e107_user_extended_struct', 'user_extended_struct_id', array('user_extended_struct_name' => $name));

		return $id ? (int) $id : null;
	}
}
