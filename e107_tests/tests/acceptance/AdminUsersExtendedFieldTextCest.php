<?php

/**
 * A member's extended field text stays text in the box Users > Manage builds for it, and a field's column in the list shows what the field holds.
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
		$I->amOnPage('/e107_admin/users.php?mode=main&action=edit&id='.$member);
		$I->seeInSource("value='".self::LINE."'");
		$I->dontSeeElement('input[name="ue['.self::COLUMN.']"][onfocus]');
	}

	public function aMembersRichTextFieldStaysTextInTheirEditForm(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('wysiwyg', '0');
		$member = $this->haveMemberWithField($I, 14, self::STORED);

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=edit&id='.$member);
		$I->seeInSource('>'.self::BOX.'</textarea>');
		$I->dontSeeElement('#r7xbox');
	}

	public function aMembersTextareaFieldKeepsItsEscapesAsTyped(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithField($I, 5, self::ESCAPED);

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=edit&id='.$member);
		$I->seeInSource('>'.self::ESCAPED.'</textarea>');
		$I->dontSeeElement('#r7xpct');
	}

	public function aTextareaFieldShowsItsStoredTextAsText(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithField($I, 5, self::STORED);

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=edit&id='.$member);
		$I->seeInSource('>'.self::BOX.'</textarea>');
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
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD '.self::COLUMN.' TEXT');

		$I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'       => substr(self::COLUMN, 5),
			'user_extended_struct_text'       => 'Field r7xbox',
			'user_extended_struct_type'       => $type,
			'user_extended_struct_values'     => $values,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_applicable' => 253,
		)));

		$member = $I->haveMember('r7xboxmember', 'R7xboxMemberPass');
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => $stored));

		return $member;
	}
}
