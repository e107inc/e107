<?php

/**
 * Which tables an administrator may choose for a DB Table Field, and what becomes of the answers while a field shows none.
 */
class AdminUsersExtendedTableFieldCest
{
	const COLUMN = 'user_tablefield';

	const HOLDER = 'tablefieldholder';

	const MEMBER = 'tablefieldmember';

	const TITLE = 'Tablefield page title';

	const TEXT = 'Tablefield page text';

	const ROUTE_FIELDS = '/e107_admin/users_extended.php?mode=main&action=';

	const ROUTE_USER = '/e107_admin/users.php?mode=main&action=edit&id=';

	const NOT_PUBLIC = 'not everybody may see what is in it';

	const MAIN_ADMIN_ONLY = 'Only a main administrator may choose this table';

	public function _after(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->restoreSitePrefs();

		$dbh = $I->getDbModule()->_getDbh();
		$dbh->exec("DELETE FROM e107_user_extended_struct WHERE user_extended_struct_name = '".substr(self::COLUMN, 5)."'");

		if($dbh->query("SHOW COLUMNS FROM e107_user_extended LIKE '".self::COLUMN."'")->fetch())
		{
			$dbh->exec('ALTER TABLE e107_user_extended DROP COLUMN '.self::COLUMN);
		}
	}

	/**
	 * @example { "perms": "4.", "table": "user", "columns": ["user_id", "user_name", "user_name"], "refusal": "" }
	 * @example { "perms": "4.", "table": "page", "columns": ["page_id", "page_title", "page_title"], "refusal": "Only a main administrator may choose this table" }
	 * @example { "perms": "4.", "table": "page", "columns": ["page_id", "page_text", ""], "refusal": "not everybody may see what is in it" }
	 * @example { "perms": "", "table": "page", "columns": ["page_id", "page_title", "page_title"], "refusal": "" }
	 * @example { "perms": "", "table": "page", "columns": ["page_id", "page_text", ""], "refusal": "not everybody may see what is in it" }
	 */
	public function aNewFieldReadsTheTableItsMakerMayChoose(AcceptanceTester $I, \Codeception\Example $example)
	{
		$example['perms'] ? $I->loginAsDelegatedAdmin(self::HOLDER, $example['perms']) : $I->loginAsAdmin();
		$this->saveField($I, 'create', $example['table'], $example['columns']);

		$stored = array('user_extended_struct_name' => substr(self::COLUMN, 5));

		if($example['refusal'])
		{
			$I->see($example['refusal']);
			$I->dontSeeInDatabase('e107_user_extended_struct', $stored);
			return;
		}

		$I->seeInDatabase('e107_user_extended_struct', $stored + array('user_extended_struct_values' => implode(',', array_merge(array($example['table']), $example['columns']))));
	}

	/**
	 * @example { "values": "page,page_id,page_title,page_title", "sort": "page_title", "saved": "page,page_id,page_title,page_title" }
	 * @example { "values": "page,page_id,page_title,", "sort": "", "saved": "page,page_id,page_title" }
	 */
	public function aFieldKeepsItsTableWhenOnlyItsLabelIsChanged(AcceptanceTester $I, \Codeception\Example $example)
	{
		$id = $this->haveField($I, $example['values']);
		$I->loginAsDelegatedAdmin(self::HOLDER, '4.');
		$kept = array('user_extended_struct_id' => $id, 'user_extended_struct_text' => 'Another label', 'user_extended_struct_values' => $example['saved']);

		$this->saveField($I, 'edit&id='.$id, 'page', array('page_id', 'page_title', $example['sort']), 'Another label');
		$I->seeInDatabase('e107_user_extended_struct', $kept);

		$this->saveField($I, 'edit&id='.$id, 'page', array('page_id', 'page_sef', $example['sort']), 'Third label');
		$I->see(self::MAIN_ADMIN_ONLY);
		$I->seeInDatabase('e107_user_extended_struct', $kept);
	}

	/**
	 * @example { "type": "4" }
	 * @example { "type": "0e4" }
	 * @example { "type": "x4" }
	 * @example { "type": ".4" }
	 */
	public function aTypeCountsInTheFormInWhichItIsStored(AcceptanceTester $I, \Codeception\Example $example)
	{
		$id = $this->haveField($I, 'one,two', 1);
		$I->loginAsDelegatedAdmin(self::HOLDER, '4.');
		$I->amOnPage(self::ROUTE_FIELDS.'edit&id='.$id);

		$I->sendPostRequest(self::ROUTE_FIELDS.'edit&id='.$id, array(
			'user_extended_struct_type' => $example['type'],
			'table_db'                  => 'page',
			'field_id'                  => 'page_id',
			'field_value'               => 'page_title',
			'field_order'               => '',
			'user_extended_struct_values' => array('page', 'page_id', 'page_title'),
			'etrigger_submit'           => 'update',
			'e-token'                   => $I->grabToken(),
		));

		$I->see(self::MAIN_ADMIN_ONLY);
		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_id' => $id, 'user_extended_struct_type' => 1, 'user_extended_struct_values' => 'one,two'));
	}

	public function theListOfFieldsChangesNoTypeInABatch(AcceptanceTester $I)
	{
		$id = $this->haveField($I, 'page,page_id,page_title,page_title', 1);
		$I->loginAsDelegatedAdmin(self::HOLDER, '4.');
		$I->amOnPage(self::ROUTE_FIELDS.'list');

		$I->sendPostRequest(self::ROUTE_FIELDS.'list', array(
			'etrigger_batch' => 'user_extended_struct_type__4',
			'e-multiselect'  => array($id),
			'e-token'        => $I->grabToken(),
		));

		$I->seeInDatabase('e107_user_extended_struct', array('user_extended_struct_id' => $id, 'user_extended_struct_type' => 1));
	}

	/** Whoever saves the account or the settings while the field shows nothing, the answer is there again once it shows the page's title. */
	public function anAnswerOutlastsTheTimeItsFieldShowsNothing(AcceptanceTester $I)
	{
		$page = $I->haveInDatabase('e107_page', \Test\Rows::page(array('page_title' => self::TITLE, 'page_text' => self::TEXT)));
		$field = $this->haveField($I, 'page,page_id,page_text,page_title');
		$member = $I->haveMember(self::MEMBER, self::MEMBER);
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => $page));
		$answer = array('user_extended_id' => $member, self::COLUMN => $page);

		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_USER.$member);
		$I->see(self::NOT_PUBLIC);
		$I->dontSeeInSource(self::TEXT);
		$I->submitForm(array('xpath' => "//form[.//input[@name='user_loginname']]"), array('user_signature' => 'By the administrator'), 'etrigger_submit');
		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_signature' => 'By the administrator'));
		$I->seeInDatabase('e107_user_extended', $answer);

		$I->resetAllCookies();
		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->amOnPage('/usersettings.php');
		$I->dontSeeInSource(self::TEXT);
		$I->submitForm('#dataform', array('signature' => 'By the member'), 'updatesettings');
		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_signature' => 'By the member'));
		$I->seeInDatabase('e107_user_extended', $answer);

		$I->amOnPage('/user.php?id.'.$member);
		$I->assertSame('', trim($I->grabTextFrom('.user-tablefield .ue-value')));

		$I->updateInDatabase('e107_user_extended_struct', array('user_extended_struct_values' => 'page,page_id,page_title,page_title'), array('user_extended_struct_id' => $field));
		$I->amOnPage('/user.php?id.'.$member);
		$I->see(self::TITLE, '.user-tablefield .ue-value');
	}

	/**
	 * @example { "values": "page,page_id,page_text,page_title", "lands": "/news.php" }
	 * @example { "values": "page,page_id,page_title,page_title", "lands": "/usersettings.php" }
	 */
	public function aRequiredFieldSendsAMemberToTheSettingsOnlyWhenItCanBeFilledIn(AcceptanceTester $I, \Codeception\Example $example)
	{
		$this->haveField($I, $example['values'], 4, 1);
		$I->haveSitePrefUntilAfter('force_userupdate', 1);
		$I->haveMember(self::MEMBER, self::MEMBER);
		$I->loginAsMember(self::MEMBER, self::MEMBER);

		$I->amOnPage('/news.php');
		$I->seeInCurrentUrl($example['lands']);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $action the form's action, with the field's id when it exists
	 * @param string $table
	 * @param string[] $columns for the answer, for the text shown, and to sort by
	 * @param string $label
	 */
	private function saveField(AcceptanceTester $I, $action, $table, array $columns, $label = 'Favourite page')
	{
		$I->amOnPage(self::ROUTE_FIELDS.$action);
		$I->submitForm(array('xpath' => "//form[.//input[@name='user_extended_struct_text']]"), array(
			'user_extended_struct_name' => substr(self::COLUMN, 5),
			'user_extended_struct_text' => $label,
			'user_extended_struct_type' => 4,
			'table_db'                  => $table,
			'field_id'                  => $columns[0],
			'field_value'               => $columns[1],
			'field_order'               => $columns[2],
		), 'etrigger_submit');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $values the field's table and columns
	 * @param int $type
	 * @param int $required
	 * @return int the field's id
	 */
	private function haveField(AcceptanceTester $I, $values, $type = 4, $required = 0)
	{
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD '.self::COLUMN.' VARCHAR(255)');

		return $I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'       => substr(self::COLUMN, 5),
			'user_extended_struct_text'       => 'Favourite page',
			'user_extended_struct_type'       => $type,
			'user_extended_struct_values'     => $values,
			'user_extended_struct_required'   => $required,
			'user_extended_struct_read'       => 0,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_applicable' => 253,
		)));
	}
}
