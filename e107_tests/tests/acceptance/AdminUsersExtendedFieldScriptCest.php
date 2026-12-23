<?php

/**
 * What an administrator without script access types for an extended field reaches no page as script, whatever the field's type.
 */
class AdminUsersExtendedFieldScriptCest
{
	const COLUMN = 'user_r7xraw';

	const HOLDER = 'r7xrawholder';

	const MEMBER = 'r7xrawmember';

	/** e_UC_MAINADMIN, a class the delegated administrator here is not in */
	const MAIN_ADMINS = '250';

	const ROUTE_EDIT = '/e107_admin/users.php?mode=main&action=edit&id=';

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$dbh = $I->getDbModule()->_getDbh();

		if($dbh->query("SHOW COLUMNS FROM e107_user_extended LIKE '".self::COLUMN."'")->fetch())
		{
			$dbh->exec('ALTER TABLE e107_user_extended DROP COLUMN '.self::COLUMN);
		}
	}

	/**
	 * @example { "type": 1, "typed": "<b>Bold</b><img src=\"x\" alt=\"a onerror=void(0) id=r7xraw b\">" }
	 * @example { "type": 5, "typed": "<b>Bold</b><img src=\"x\" alt=\"a onerror=void(0) id=r7xraw b\">" }
	 * @example { "type": 11, "typed": "<b>Bold</b><img id=r7xraw src=x onerror=alert(1)>" }
	 * @example { "type": 12, "typed": "<b>Bold</b><img id=r7xraw src=x onerror=alert(1)>" }
	 */
	public function whatTheUserEditorStoresIsPrintedWithoutScript(AcceptanceTester $I, \Codeception\Example $example)
	{
		$member = $this->haveMemberWithField($I, $example['type']);
		$I->loginAsDelegatedAdmin(self::HOLDER, '4.');

		$I->amOnPage(self::ROUTE_EDIT.$member);
		$I->submitForm(array('xpath' => "//form[.//input[@name='user_loginname']]"), array('ue' => array(self::COLUMN => $example['typed'])), 'etrigger_submit');

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_EDIT.$member.'&readonly=1&iframe=1');
		$I->seeInSource('<b>Bold</b>');
		$I->dontSeeElement('#r7xraw[onerror]');
	}

	/**
	 * @example { "type": 1 }
	 * @example { "type": 5 }
	 * @example { "type": 14 }
	 * @example { "type": 12, "choices": "array ('type' => 'text')", "saved": "Use &lt;b>bold&lt;/b>, 5 &lt; 6" }
	 * @example { "type": 12, "choices": "array ('type' => 'textarea')", "saved": "Use &lt;b>bold&lt;/b>, 5 &lt; 6" }
	 * @example { "type": 12, "choices": "array ('type' => 'text', 'readonly' => true)" }
	 * @example { "type": 12, "choices": "array ('type' => 'hidden', 'data' => 'json')", "stored": "a:1:{s:1:\"t\";s:35:\"Use &lt;b&gt;, &quot;5&quot; &lt; 6\";}", "saved": "{\n    \"t\": \"Use &lt;b&gt;, &quot;5&quot; &lt; 6\"\n}" }
	 * @example { "type": 12, "choices": "array ('type' => 'text', 'data' => 'array', 'multilan' => true)", "stored": "{\"English\": \"Use &lt;b&gt;, &quot;5&quot; &lt; 6\"}", "saved": "array (\n  'English' => 'Use &lt;b>, \"5\" &lt; 6',\n)" }
	 * @example { "type": 12, "choices": "array ('type' => 'textarea')", "stored": "[code]&lt;b&gt;, 5 &lt; 6[/code]", "saved": "[code]&lt;b>, 5 &lt; 6[/code]" }
	 * @example { "type": 12, "choices": "array ('type' => 'text', 'readonly' => 1)", "stored": "[code]&lt;b&gt;, 5 &lt; 6[/code]" }
	 * @example { "type": 12, "choices": "array ('type' => 'text')", "saved": "Use &lt;b>bold&lt;/b>, 5 &lt; 6", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'text', 'data' => 'safestr')", "saved": "Use &lt;b>bold&lt;/b>, 5 &lt; 6", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'textarea', 'readonly' => 2)", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'text')", "stored": "Tom <tom@example.org>", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'text')", "stored": "Tom <tom@example.org> &gt; x", "saved": "Tom <tom@example.org> > x", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'text', 'readonly' => 1)", "stored": "Tom <tom@example.org> &amp; x", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'textarea')", "stored": " Tom <tom@example.org>", "saved": "Tom <tom@example.org>", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'textarea')", "stored": "<details><summary>a</summary>5 &gt; 4</details>", "saved": "<details><summary>a</summary>5 > 4</details>", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'textarea', 'readonly' => 2)", "stored": "<details>5 &gt; 4 &amp; x</details>", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'hidden', 'data' => 'json')", "stored": "{\"t\":\"Tom <tom@example.org>\"}", "saved": "{\n    \"t\": \"Tom <tom@example.org>\"\n}", "perms": "4." }
	 * @example { "type": 12, "choices": "array ('type' => 'text', 'data' => 'array', 'multilan' => true)", "stored": "array (\n  'English' => 'Tom <tom@example.org>',\n)", "perms": "4." }
	 */
	public function aTextStaysATextWhenTheUserEditorSavesItAsItStands(AcceptanceTester $I, \Codeception\Example $example)
	{
		$text = isset($example['stored']) ? $example['stored'] : 'Use &lt;b&gt;bold&lt;/b&gt;, 5 &lt; 6';
		$member = $this->haveMemberWithField($I, $example['type'], isset($example['choices']) ? $example['choices'] : '', $text);

		$I->haveSitePrefUntilAfter('post_html', self::MAIN_ADMINS);
		isset($example['perms']) ? $I->loginAsDelegatedAdmin(self::HOLDER, $example['perms']) : $I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_EDIT.$member);
		$I->submitForm(array('xpath' => "//form[.//input[@name='user_loginname']]"), array('user_signature' => 'saved'), 'etrigger_submit');

		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_signature' => 'saved'));
		$I->seeInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => isset($example['saved']) ? $example['saved'] : $text));
	}

	/**
	 * @example { "field": "'type' => 'textarea', 'readonly' => 1" }
	 * @example { "field": "'type' => 'textarea', 'readonly' => 2" }
	 * @example { "field": "'type' => 'textarea', 'readonly' => 3" }
	 * @example { "field": "'type' => 'bbarea', 'readonly' => 1" }
	 * @example { "field": "'type' => 'language', 'readonly' => 1" }
	 * @example { "field": "'type' => 'date', 'readonly' => 1" }
	 * @example { "field": "'type' => 'date', 'writeParms' => array('readonly' => 1)" }
	 * @example { "field": "'type' => 'date', 'writeParms' => 'readonly=1'" }
	 * @example { "field": "'type' => 'textarea', 'writeParms' => array('append' => 1)" }
	 * @example { "field": "'type' => 'string'" }
	 * @example { "field": "'type' => 'textarea', 'readonly' => 1, 'data' => 'json', 'multilan' => true" }
	 * @example { "field": "'type' => 'string', 'data' => 'json', 'multilan' => true" }
	 */
	public function anAnswerShownWithoutAnInputHasNoScript(AcceptanceTester $I, \Codeception\Example $example)
	{
		$answer = '<b>Bold</b><svg id=r7xraw onload=go()></svg><script>go()</script>';
		$answer = strpos($example['field'], 'json') ? json_encode(array('English' => $answer), JSON_HEX_TAG) : $answer;
		$member = $this->haveMemberWithField($I, 12, 'array ('.$example['field'].')', $answer);

		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->amOnPage('/usersettings.php');
		$I->seeInSource('<b>Bold</b>');
		$this->seeNoScript($I);

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_EDIT.$member);
		$I->see('Field r7xraw');
		$I->see(strpos($example['field'], "'string'") ? "Unknown 'type'" : '<b>Bold</b>');
		$this->seeNoScript($I);

		$I->seeInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => $answer));
	}

	public function aTextThatReadsLikeAListIsShownAsAText(AcceptanceTester $I)
	{
		$text = '{"English":"Tea\u003Csvg id=r7xraw onload=go()\u003E\u003C/svg\u003E &quot;"}';
		$member = $this->haveMemberWithField($I, 12, "array ('type' => 'textarea', 'readonly' => 1, 'data' => 'json', 'multilan' => true)", json_encode(array('English' => $text)));

		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->amOnPage('/usersettings.php');
		$I->seeInSource('{"English":"Tea');
		$this->seeNoScript($I);

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_EDIT.$member);
		$I->seeInSource('{"English":"Tea');
		$this->seeNoScript($I);
	}

	private function seeNoScript(AcceptanceTester $I)
	{
		$I->dontSeeElement('[onload="go()"]');
		$I->dontSeeInSource('<script>go()');
	}

	/**
	 * @example { "type": 2, "value": "one|" }
	 * @example { "type": 3, "value": "" }
	 * @example { "type": 10, "value": "" }
	 */
	public function aChoiceIsOfferedToMembersWithoutScript(AcceptanceTester $I, \Codeception\Example $example)
	{
		$this->haveMemberWithField($I, $example['type'], $example['value'].'Bold<img src=&quot;x&quot; alt=&quot;a onerror=alert(1) id=r7xraw b&quot;>');

		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->amOnPage('/usersettings.php');
		$I->seeInSource('Bold');
		$I->dontSeeElement('#r7xraw[onerror]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $type the field's EUF_* type
	 * @param string $choices the choices it offers, or a plugin's declaration of it, as stored
	 * @param string $value the member's own value, as stored
	 * @return int user_id of a member with a field of $type
	 */
	private function haveMemberWithField(AcceptanceTester $I, $type, $choices = '', $value = '')
	{
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD '.self::COLUMN.' TEXT');

		$I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'       => substr(self::COLUMN, 5),
			'user_extended_struct_text'       => 'Field r7xraw',
			'user_extended_struct_type'       => $type,
			'user_extended_struct_values'     => $choices,
			'user_extended_struct_write'      => 253,
			'user_extended_struct_applicable' => 253,
		)));

		$member = $I->haveMember(self::MEMBER, self::MEMBER);
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $member, self::COLUMN => $value));

		return $member;
	}
}
