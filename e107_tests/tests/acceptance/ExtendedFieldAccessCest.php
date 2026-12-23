<?php

/**
 * Saving a profile field or a category of fields leaves an access that the form doesn't offer as it was stored.
 */
class ExtendedFieldAccessCest
{
	/** e_UC_READONLY: only the member and administrators see the field. No form has offered it since 2.1.1. */
	const READ_ONLY = 251;

	/** No class has this id. */
	const GONE = 199;

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('ue_access_admin', '4.');
	}

	/**
	 * @example { "mode": "main", "type": 1 }
	 * @example { "mode": "cat", "type": 0 }
	 */
	public function anAccessTheFormDoesNotOfferIsShownAndKept(AcceptanceTester $I, \Codeception\Example $example)
	{
		$access = array(
			'user_extended_struct_read'       => self::READ_ONLY,
			'user_extended_struct_write'      => self::GONE,
			'user_extended_struct_applicable' => self::READ_ONLY,
		);
		$id = $I->haveInDatabase('e107_user_extended_struct', $access + array(
			'user_extended_struct_name'   => 'access_'.$example['mode'],
			'user_extended_struct_text'   => 'Phone',
			'user_extended_struct_type'   => $example['type'],
			'user_extended_struct_values' => '',
			'user_extended_struct_parms'  => '^,^^,^^,^^,^^,^',
		));

		$I->amOnPage('/e107_admin/users_extended.php?mode='.$example['mode'].'&action=edit&id='.$id);
		$I->seeOptionIsSelected('user_extended_struct_read', 'Read Only');
		$I->submitForm('#plugin-user-extended-form', array('user_extended_struct_text' => 'Telephone'), 'etrigger_submit');

		$I->seeInDatabase('e107_user_extended_struct', $access + array('user_extended_struct_id' => $id, 'user_extended_struct_text' => 'Telephone'));
	}

	public function anotherAccessCanBeChosenInstead(AcceptanceTester $I)
	{
		$id = $I->haveInDatabase('e107_user_extended_struct', array(
			'user_extended_struct_name'   => 'access_chosen',
			'user_extended_struct_text'   => 'Phone',
			'user_extended_struct_type'   => 1,
			'user_extended_struct_values' => '',
			'user_extended_struct_parms'  => '^,^^,^^,^^,^^,^',
			'user_extended_struct_read'   => self::READ_ONLY,
		));

		$I->amOnPage('/e107_admin/users_extended.php?mode=main&action=edit&id='.$id);
		$I->submitForm('#plugin-user-extended-form', array('user_extended_struct_read' => '253'), 'etrigger_submit');

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_id' => $id, 'user_extended_struct_read' => 253));
	}
}
