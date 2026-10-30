<?php

/** A radio field's choice on the settings form of a theme with no theme.xml, which writes the input itself rather than through e_form. */
class ExtendedRadioLegacyThemeCest
{
	const MEMBER = 'e107tests_radiomember';

	/** One choice as the field definition stores it for an administrator without HTML permission. */
	const CHOICE = 'x&#039; autofocus onfocus=&#039;alert(1)|&lt;b&gt;Pick&lt;/b&gt;';

	const FIELD = "input[name='ue[user_e107testsradio]']";

	public function _after(AcceptanceTester $I)
	{
		$I->logoutFromForum();
	}

	public function theChoiceIsPrintedAsStored(AcceptanceTester $I)
	{
		$category = $I->haveInDatabase('e107_user_extended_struct', $this->structRow('e107testsradiocat', 0, 0, ''));
		$I->haveInDatabase('e107_user_extended_struct', $this->structRow('e107testsradio', 2, (int) $category, self::CHOICE));

		$I->haveForumMember(self::MEMBER);
		$I->loginToForum(self::MEMBER);
		$I->haveThemeFixture('tpstate1_legacy');
		$I->haveSiteTheme('tpstate1_legacy');
		$I->amOnPage('/usersettings.php');

		$I->seeElement(self::FIELD);
		$I->dontSeeElement(self::FIELD.'[onfocus]');
		$I->assertSame("x' autofocus onfocus='alert(1)", $I->grabAttributeFrom(self::FIELD, 'value'));
		$I->seeInSource('&lt;b&gt;Pick&lt;/b&gt;');
		$I->dontSeeInSource('<b>Pick</b>');
	}

	/** A structure row whose three userclasses are e_UC_PUBLIC, which the test process does not define. */
	private function structRow($name, $type, $parent, $values)
	{
		return array(
			'user_extended_struct_name'       => $name,
			'user_extended_struct_text'       => $name,
			'user_extended_struct_type'       => $type,
			'user_extended_struct_parms'      => '',
			'user_extended_struct_values'     => $values,
			'user_extended_struct_default'    => '',
			'user_extended_struct_read'       => 0,
			'user_extended_struct_write'      => 0,
			'user_extended_struct_required'   => 0,
			'user_extended_struct_signup'     => 0,
			'user_extended_struct_applicable' => 0,
			'user_extended_struct_order'      => 1,
			'user_extended_struct_parent'     => $parent,
		);
	}
}
