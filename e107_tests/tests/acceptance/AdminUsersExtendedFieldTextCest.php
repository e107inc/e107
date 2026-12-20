<?php

/**
 * A member's extended field text stays text in the box Users > Manage builds for it and is stored on the account the editor was opened on, and a field's column in the list shows what the field holds.
 */
class AdminUsersExtendedFieldTextCest
{
	/** As a member's save stores the text, typed in a rich text field, that closes the box and adds an element once decoded. */
	const STORED = 'Look &lt;/textarea&gt;&lt;img id=r7xbox src=x onerror=alert(1)&gt; here';

	/** As the form's box holds STORED for somebody whose text is saved as HTML. */
	const BOX = 'Look &amp;lt;/textarea&gt;&amp;lt;img id=r7xbox src=x onerror=alert(1)&gt; here';

	/** As a member's save stores the text, typed in a text field, that closes the value and adds an attribute once decoded. */
	const LINE = 'r7x&#039; onfocus=alert(1) x=&#039;';

	/** As a member's save stores the text, typed in a textarea field, that closes the box and adds an element once its escapes are turned into entities and decoded. */
	const ESCAPED = 'Look %3C/textarea%3E%3Cimg id=r7xpct src=x onerror=alert(1)%3E here';

	const COLUMN = 'user_r7xbox';

	const EDIT = '/e107_admin/users.php?mode=main&action=edit&id=';

	/** The news title a DB Table Field in the list points at by id. */
	const TITLE = 'R7xbox Looked Up Title';

	const LIST_PAGE = '/e107_admin/users.php?mode=main&action=list';

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$dbh = $I->getDbModule()->_getDbh();

		if($dbh->query("SHOW COLUMNS FROM e107_user_extended LIKE '".self::COLUMN."'")->fetch())
		{
			$dbh->exec('ALTER TABLE e107_user_extended DROP COLUMN '.self::COLUMN);
		}
	}

	public function theUserListShowsTagsInATextFieldAsText(AcceptanceTester $I)
	{
		$raw = 'Look <img id=r7xlist src=x> here';
		$this->haveMemberWithField($I, 1, $raw);

		$this->openUserListWithField($I);
		$I->see($raw);
		$I->dontSeeElement('#r7xlist');
	}

	public function theUserListShowsTheFormattingOfARichTextField(AcceptanceTester $I)
	{
		$this->haveMemberWithField($I, 14, 'Look <em id=r7xlist>here</em>');

		$this->openUserListWithField($I);
		$I->see('here', '#r7xlist');
	}

	private function openUserListWithField(AcceptanceTester $I)
	{
		$list = '/e107_admin/users.php?mode=main&action=list';

		$I->loginAsAdmin();
		$I->sendPostRequest($list, array('etrigger_ecolumns' => 1, 'e-columns' => array('user_name', self::COLUMN), 'e-token' => $I->grabFreshAdminToken($list)));
		$I->amOnPage($list.'&searchquery=r7xboxmember');
	}

	public function aMembersTextFieldKeepsTheirTextInsideItsValue(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithField($I, 1, self::LINE);

		$I->loginAsAdmin();
		$I->amOnPage(self::EDIT.$member);
		$I->seeInSource("value='".self::LINE."'");
		$I->dontSeeElement('input[name="ue['.self::COLUMN.']"][onfocus]');
	}

	public function aMembersRichTextFieldStaysTextInTheirEditForm(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('wysiwyg', '0');
		$member = $this->haveMemberWithField($I, 14, self::STORED);

		$I->loginAsAdmin();
		$I->amOnPage(self::EDIT.$member);
		$I->seeInSource('>'.self::BOX.'</textarea>');
		$I->dontSeeElement('#r7xbox');
	}

	public function aMembersTextareaFieldKeepsItsEscapesAsTyped(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithField($I, 5, self::ESCAPED);

		$I->loginAsAdmin();
		$I->amOnPage(self::EDIT.$member);
		$I->seeInSource('>'.self::ESCAPED.'</textarea>');
		$I->dontSeeElement('#r7xpct');
	}

	public function aTextareaFieldShowsItsStoredTextAsText(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithField($I, 5, self::STORED);

		$I->loginAsAdmin();
		$I->amOnPage(self::EDIT.$member);
		$I->seeInSource('>'.self::BOX.'</textarea>');
	}

	public function aDelegatedAdministratorEditingAMemberWritesNoAdministratorsExtendedField(AcceptanceTester $I)
	{
		$this->haveField($I, 1);
		$admin = $this->haveAccountWithField($I, 'r7xboxadmin', 'r7xadminvalue', array('user_admin' => 1, 'user_perms' => 'H', 'user_class' => ''));
		$member = $this->haveAccountWithField($I, 'r7xboxmember', 'r7xmembervalue');

		$I->loginAsDelegatedAdmin('r7xbox4admin', '4');
		$I->amOnPage(self::EDIT.$member);

		$I->sendPostRequest(self::EDIT.$member, array(
			'etrigger_submit'       => 'update',
			'submit_value'          => $admin,
			'__after_submit_action' => 'list',
			'user_name'             => 'r7xboxmember',
			'user_loginname'        => 'r7xboxmember',
			'user_email'            => 'r7xboxmember@example.com',
			'user_login'            => '',
			'user_customtitle'      => '',
			'user_signature'        => '',
			'user_image'            => '',
			'user_hideemail'        => 1,
			'user_ban'              => 0,
			'ue'                    => array(self::COLUMN => 'r7xwritten'),
			'e-token'               => $I->grabToken(),
		));

		$I->assertSame('r7xadminvalue', (string) $I->grabFromDatabase('e107_user_extended', self::COLUMN, array('user_extended_id' => $admin)),
			'A delegated administrator who may not edit an administrator wrote that administrator\'s extended field through a member\'s edit form.');
		$I->assertSame('r7xwritten', (string) $I->grabFromDatabase('e107_user_extended', self::COLUMN, array('user_extended_id' => $member)),
			'The member\'s own edit form stores the member\'s field.');
	}

	public function anInlineEditLeavesTheMembersExtendedFieldsAsStored(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithField($I, 1, 'r7xinlinekept');
		$I->getDbModule()->_getDbh()->exec('DELETE FROM e107_user_extended WHERE user_extended_id = 0');

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');

		$I->sendPostRequest('/e107_admin/users.php?mode=main&action=inline&ajax_used=1&id='.$member, array(
			'name'    => 'user_customtitle',
			'value'   => 'r7xinlinetitle',
			'pk'      => $member,
			'token'   => $I->grabInlineToken(),
			'e-token' => $I->grabToken(),
		));

		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_customtitle' => 'r7xinlinetitle'));
		$I->seeInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => 'r7xinlinekept'));
		$I->dontSeeInDatabase('e107_user_extended', array('user_extended_id' => 0));
	}

	public function aDbTableFieldColumnShowsTheRowItLooksUp(AcceptanceTester $I)
	{
		$news = $I->haveInDatabase('e107_news', \Test\Rows::news(array('news_title' => self::TITLE)));
		$this->haveMemberWithField($I, 4, (string) $news, 'news,news_id,news_title');

		$I->loginAsAdmin();
		$I->amOnPage(self::LIST_PAGE);
		$I->sendPostRequest(self::LIST_PAGE, array(
			'etrigger_ecolumns' => 1,
			'e-columns'         => array('user_name', self::COLUMN),
			'e-token'           => $I->grabToken(),
		));

		$I->amOnPage(self::LIST_PAGE);
		$I->see('r7xboxmember');
		$I->see(self::TITLE);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $type the field's EUF_* type
	 * @param string $stored the field's value as stored
	 * @param string $values the field's configured values
	 * @return int user_id of a member whose field of $type holds $stored
	 */
	private function haveMemberWithField(AcceptanceTester $I, $type, $stored, $values = '')
	{
		$this->haveField($I, $type, $values);

		return $this->haveAccountWithField($I, 'r7xboxmember', $stored);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $type the EUF_* type of the field self::COLUMN
	 * @param string $values the field's configured values
	 */
	private function haveField(AcceptanceTester $I, $type, $values = '')
	{
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD '.self::COLUMN.' TEXT');

		$I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'       => substr(self::COLUMN, 5),
			'user_extended_struct_text'       => 'Field r7xbox',
			'user_extended_struct_type'       => $type,
			'user_extended_struct_values'     => $values,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_applicable' => 253,
		)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name login name of the account to seed
	 * @param string $stored the account's self::COLUMN value as stored
	 * @param array $row user columns to set differently
	 * @return int user_id
	 */
	private function haveAccountWithField(AcceptanceTester $I, $name, $stored, array $row = array())
	{
		$id = $I->haveMember($name, $name.'Pass', $row);
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $id, self::COLUMN => $stored));

		return $id;
	}
}
