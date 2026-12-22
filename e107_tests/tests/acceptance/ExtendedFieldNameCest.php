<?php

/**
 * An extended user field cannot stand for a column of the user table, such as the password.
 */
class ExtendedFieldNameCest
{
	const PAGE = '/e107_admin/users_extended.php';

	const FORM = '#plugin-user-extended-form';

	const STRUCT = 'e107_user_extended_struct';

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('ue_name_admin', '4.');
	}

	public function aFieldKeepsItsNameWhenGivenAReservedOne(AcceptanceTester $I)
	{
		$id = $this->createField($I, 'name_reserved');
		$this->rename($I, $id, 'password');

		$I->see('Field name is reserved');
		$I->seeInDatabase(self::STRUCT, array('user_extended_struct_id' => $id, 'user_extended_struct_name' => 'name_reserved'));
	}

	public function aFieldKeepsItsNameWhenGivenTheNameOfASystemField(AcceptanceTester $I)
	{
		$this->haveStoredField($I, 'plugin_probe_seen', array('user_extended_struct_text' => '_system_'));
		$id = $this->createField($I, 'name_system');
		$this->rename($I, $id, 'plugin_probe_seen');

		$I->see('Field name already exists');
		$I->seeInDatabase(self::STRUCT, array('user_extended_struct_id' => $id, 'user_extended_struct_name' => 'name_system'));
	}

	public function aFieldIsSavedUnderItsOwnName(AcceptanceTester $I)
	{
		$id = $this->createField($I, 'name_kept');
		$I->amOnPage(self::PAGE.'?mode=main&action=edit&id='.$id);
		$I->submitForm(self::FORM, array('user_extended_struct_text' => 'Relabelled'), 'etrigger_submit');

		$I->seeInDatabase(self::STRUCT, array(
			'user_extended_struct_id'   => $id,
			'user_extended_struct_name' => 'name_kept',
			'user_extended_struct_text' => 'Relabelled',
		));
	}

	public function theCategoryFormStoresACategoryWhateverTypeIsPosted(AcceptanceTester $I)
	{
		$row = array('user_extended_struct_name' => 'name_category');
		$I->amOnPage(self::PAGE.'?mode=cat&action=create');
		$I->submitForm(self::FORM, $row + array('user_extended_struct_type' => '1', 'user_extended_struct_text' => 'Probe'), 'etrigger_submit');
		$I->seeInDatabase(self::STRUCT, $row + array('user_extended_struct_type' => 0));

		$id = (int) $I->grabFromDatabase(self::STRUCT, 'user_extended_struct_id', $row);
		$I->amOnPage(self::PAGE.'?mode=cat&action=edit&id='.$id);
		$I->submitForm(self::FORM, array('user_extended_struct_type' => '1', 'user_extended_struct_text' => 'Relabelled'), 'etrigger_submit');
		$I->seeInDatabase(self::STRUCT, $row + array('user_extended_struct_type' => 0, 'user_extended_struct_text' => 'Relabelled'));
	}

	public function aStoredFieldNamedAfterThePasswordShowsNobodysPassword(AcceptanceTester $I)
	{
		$member = $I->haveMember('ue_name_owner', 'Owner1Pass!');
		$this->haveStoredField($I, 'password', array('user_extended_struct_text' => 'Probe label'));
		$this->haveStoredField($I, 'name_shown', array('user_extended_struct_text' => 'Shown label'));

		$I->amOnPage('/user.php?id.'.$member);
		$I->see('ue_name_owner');
		$I->see('Shown label');
		$I->dontSee('Probe label');
		$hash = $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $member));
		$I->dontSeeInSource($hash);

		$I->amOnPage('/e107_admin/users.php?mode=main&action=edit&id='.$member);
		$I->seeInSource('ue_name_owner');
		$I->seeInSource('Shown label');
		$I->dontSeeInSource($hash);
	}

	public function aCategoryNamedAfterThePasswordShowsNobodysPassword(AcceptanceTester $I)
	{
		$member = $I->haveMember('ue_name_owner', 'Owner1Pass!');
		$this->haveStoredField($I, 'password', array('user_extended_struct_type' => 0, 'user_extended_struct_text' => 'Probe label'));
		$this->haveStoredField($I, 'name_label', array('user_extended_struct_text' => 'Shown label {USER_EXTENDED=password.value.'.$member.'}'));

		$I->amOnPage('/user.php?id.'.$member);
		$I->see('Shown label');
		$I->dontSeeInSource($I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $member)));
	}

	public function aStoredNameIsListedAsText(AcceptanceTester $I)
	{
		$this->haveStoredField($I, '<i class=name_markup>x</i>', array('user_extended_struct_text' => 'Probe label'));

		$I->amOnPage(self::PAGE.'?mode=main&action=list');
		$I->see('Probe label');
		$I->dontSeeElement('i.name_markup');
	}

	public function thePredefinedFieldsPageRemovesNoFieldOfAPlugin(AcceptanceTester $I)
	{
		$this->haveStoredField($I, 'plugin_probe_kept', array('user_extended_struct_text' => '_system_'));

		$I->amOnPage(self::PAGE.'?mode=main&action=add');
		$I->sendPostRequest(self::PAGE.'?mode=main&action=add', array(
			'deactivate' => array('plugin_probe_kept' => 'Deactivate'),
			'e-token'    => $I->grabToken(),
		));

		$I->seeInDatabase(self::STRUCT, array('user_extended_struct_name' => 'plugin_probe_kept'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @return int the new field's id
	 */
	private function createField(AcceptanceTester $I, $name)
	{
		$I->amOnPage(self::PAGE.'?mode=main&action=create');
		$I->submitForm(self::FORM, array(
			'user_extended_struct_name' => $name,
			'user_extended_struct_text' => 'Probe '.$name,
			'user_extended_struct_type' => '1',
		), 'etrigger_submit');

		return (int) $I->grabFromDatabase(self::STRUCT, 'user_extended_struct_id', array('user_extended_struct_name' => $name));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $id
	 * @param string $name
	 * @return void
	 */
	private function rename(AcceptanceTester $I, $id, $name)
	{
		$I->amOnPage(self::PAGE.'?mode=main&action=edit&id='.$id);
		$I->submitForm(self::FORM, array('user_extended_struct_name' => $name), 'etrigger_submit');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $row columns to set differently
	 * @return void
	 */
	private function haveStoredField(AcceptanceTester $I, $name, array $row)
	{
		$I->haveInDatabase(self::STRUCT, $row + array(
			'user_extended_struct_name'       => $name,
			'user_extended_struct_type'       => 1,
			'user_extended_struct_parms'      => '',
			'user_extended_struct_values'     => '',
			'user_extended_struct_default'    => '',
			'user_extended_struct_read'       => 0,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_required'   => 0,
			'user_extended_struct_signup'     => 0,
			'user_extended_struct_applicable' => 0,
			'user_extended_struct_order'      => 1,
			'user_extended_struct_parent'     => 0,
		));
	}
}
