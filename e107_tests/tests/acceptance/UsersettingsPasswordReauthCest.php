<?php

/**
 * Regression tests for GHSA-9qgj-v67f-r22q: usersettings.php saved a new account
 * password without ever asking for the current one, while the same page already
 * refused an email change until the current password was given.
 *
 * A member changing their own password now goes through the confirmation stage
 * that email and login-name changes already used, so a stolen session no longer
 * converts into a credential the thief knows.
 *
 * The stage-2 controls matter as much as the refusals: the confirmation form is
 * where the fix does its work, and the hashes it applies are now carried in the
 * session rather than through the form, so a change that silently dropped the
 * new password would look exactly like a change that was refused.
 */
class UsersettingsPasswordReauthCest
{
	const MEMBER = 'reauthmember';
	const MEMBER_PASS = 'Member1Pass!';
	const NEW_PASS = 'BrandNewPass1!';
	const ADMIN_SET_PASS = 'AdminSetPass1!';
	// LAN_USET_41, the success message, and USER_ERR_04, which reaches the page only
	// once a validation error has been compiled into the response.
	const SAVED_MARKER = 'Settings updated and saved into database.';
	const TOO_SHORT_MARKER = 'Value too short';

	public function _before(AcceptanceTester $I)
	{
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * The finding itself.
	 */
	public function aPasswordChangeWithoutTheCurrentPasswordIsRefused(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a self-service password change that carries no current password');

		$userId = $this->haveMember($I, 'norefuse');
		$I->loginAsMember('norefuse', self::MEMBER_PASS);
		$before = $this->grabHash($I, $userId);

		$this->postSettings($I, 'norefuse', array(
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));

		$I->assertSame($before, $this->grabHash($I, $userId), 'the stored password is untouched');
		$I->assertStringContainsString('currentpassword', $I->grabResponseBody(),
			'the confirmation form is rendered instead');
	}

	/**
	 * The unfixed code hashed the new password and skipped the email
	 * re-authentication in the same breath, so sending both in one request was
	 * cheaper than sending the email change on its own.
	 */
	public function aPasswordChangeDoesNotWaiveTheEmailConfirmation(AcceptanceTester $I)
	{
		$I->wantTo('Keep the email confirmation when a password change rides along');

		$userId = $this->haveMember($I, 'combined');
		$I->loginAsMember('combined', self::MEMBER_PASS);
		$before = $this->grabHash($I, $userId);

		$this->postSettings($I, 'combined', array(
			'email'     => 'attacker@evil.test',
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));

		$I->assertSame('combined@example.test', $this->grabEmail($I, $userId), 'the email is untouched');
		$I->assertSame($before, $this->grabHash($I, $userId), 'the password is untouched');
		$I->assertStringContainsString('currentpassword', $I->grabResponseBody(),
			'the confirmation form is rendered instead');
	}

	/**
	 * The waiver survived in one shape: a validation error riding along dropped the
	 * confirmation without dropping the email change, so the recovery address moved
	 * on a submission the member was answered with an error.
	 */
	public function aValidationErrorDoesNotWaiveTheEmailConfirmation(AcceptanceTester $I)
	{
		$I->wantTo('Keep the email confirmation when a validation error rides along with the password');

		$I->haveSitePrefUntilAfter('displayname_class', 253);
		$userId = $this->haveMember($I, 'errored');
		$I->loginAsMember('errored', self::MEMBER_PASS);
		$before = $this->grabHash($I, $userId);

		$this->postSettings($I, 'errored', array(
			'username'  => 'a',
			'email'     => 'attacker@evil.test',
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));

		$body = $I->grabResponseBody();
		$I->assertSame('errored@example.test', $this->grabEmail($I, $userId), 'the email is untouched');
		$I->assertSame($before, $this->grabHash($I, $userId), 'the password is untouched');
		$I->assertStringContainsString(self::TOO_SHORT_MARKER, $body,
			'the member is told what is wrong with the field');
		$I->assertStringNotContainsString(self::SAVED_MARKER, $body,
			'and is not told the settings were saved');
	}


	/**
	 * @example {"member": "byname", "pref": "allowEmailLogin", "value": 0}
	 * @example {"member": "bymdfive", "pref": "passwordEncoding", "value": 0}
	 */
	public function anEmailChangeAsksForTheCurrentPasswordHoweverMembersSignIn(AcceptanceTester $I, \Codeception\Example $example)
	{
		$member = $example['member'];
		$I->haveSitePrefUntilAfter($example['pref'], $example['value']);
		$userId = $this->haveMember($I, $member);
		$I->loginAsMember($member, self::MEMBER_PASS);

		$this->postSettings($I, $member, array('email' => $member . '-new@example.test'));

		$I->assertSame($member . '@example.test', $this->grabEmail($I, $userId), 'the email is untouched');

		$this->confirmWith($I, self::MEMBER_PASS);

		$I->assertSame($member . '-new@example.test', $this->grabEmail($I, $userId), 'and changes once confirmed');
	}

	public function aLoginNameChangeAsksForTheCurrentPasswordWhereItIsStoredAsMd5(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('passwordEncoding', 0);
		$userId = $this->haveMember($I, 'oldlogin', array('user_admin' => 1, 'user_perms' => '4'));
		$I->loginAsMember('oldlogin', self::MEMBER_PASS);

		$this->postSettings($I, 'oldlogin', array('loginname' => 'newlogin'));

		$I->seeInDatabase('e107_user', array('user_id' => $userId, 'user_loginname' => 'oldlogin'));

		$this->confirmWith($I, self::MEMBER_PASS);

		$I->seeInDatabase('e107_user', array('user_id' => $userId, 'user_loginname' => 'newlogin'));
	}

	/**
	 * Refusing everything would pass both tests above. This is the same change,
	 * carried through the confirmation stage, and it has to land.
	 */
	public function aConfirmedPasswordChangeIsSaved(AcceptanceTester $I)
	{
		$I->wantTo('Save a password change once the current password is confirmed');

		$userId = $this->haveMember($I, 'confirmed');
		$I->loginAsMember('confirmed', self::MEMBER_PASS);

		$this->postSettings($I, 'confirmed', array(
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));
		$this->confirmWith($I, self::MEMBER_PASS);

		$I->assertTrue(password_verify(self::NEW_PASS, $this->grabHash($I, $userId)),
			'the new password is the stored credential');

		$I->loginAsMember('confirmed', self::NEW_PASS);
	}

	public function aConfirmedPasswordChangeTellsTheMemberWhereToReviewTheirPasskeys(AcceptanceTester $I)
	{
		$userId = $this->haveMember($I, 'withpasskeys');
		$join = (int) $I->grabFromDatabase('e107_user', 'user_join', array('user_id' => $userId));
		$I->haveInDatabase('e107_passkey', \Test\Rows::passkey($userId, $join, 'Phone'));
		$I->haveInDatabase('e107_passkey', \Test\Rows::passkey($userId, $join, 'Laptop'));
		$I->haveSitePrefUntilAfter('passkeys', 1);
		$I->loginAsMember('withpasskeys', self::MEMBER_PASS);

		$this->postSettings($I, 'withpasskeys', array(
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));
		$this->confirmWith($I, self::MEMBER_PASS);

		$body = $I->grabResponseBody();
		$I->assertStringContainsString(self::SAVED_MARKER, $body);
		$I->amOnPage('/index.php?passkeys');
		$I->seeCurrentSiteUrlEquals('/index.php?passkeys');
		$I->assertStringContainsString("<div class='passkey-password-notice'>Your account also has 2 passkeys. If you changed your password because someone else may have got in, review them: <a href='".$I->grabFromCurrentUrl()."'>Manage passkeys</a></div>", $body);
	}

	public function aPasswordChangeLeavesAnAccountAskingForAPasskeyAndSaysSo(AcceptanceTester $I)
	{
		$userId = $this->haveMember($I, 'alwaysasks');
		$I->haveInDatabase('e107_passkey', \Test\Rows::passkey($userId, (int) $I->grabFromDatabase('e107_user', 'user_join', array('user_id' => $userId)), 'Phone'));
		$I->loginAsMember('alwaysasks', self::MEMBER_PASS);
		$I->updateInDatabase('e107_passkey', array('passkey_required' => 1), array('passkey_user_id' => $userId));
		$I->haveSitePrefUntilAfter('passkeys', 1);

		$this->postSettings($I, 'alwaysasks', array(
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));
		$this->confirmWith($I, self::MEMBER_PASS);

		$body = $I->grabResponseBody();
		$I->assertStringContainsString(self::SAVED_MARKER, $body);
		$I->assertStringContainsString("<div class='passkey-password-notice'>Your account also has a passkey and always asks for it: your new password alone does not sign you in.", $body);
		$I->seeInDatabase('e107_passkey', array('passkey_user_id' => $userId, 'passkey_required' => 1));
	}

	public function aSettingsChangeThatLeavesThePasswordSaysNothingOfPasskeys(AcceptanceTester $I)
	{
		$userId = $this->haveMember($I, 'keptpassword');
		$I->haveInDatabase('e107_passkey', \Test\Rows::passkey($userId, (int) $I->grabFromDatabase('e107_user', 'user_join', array('user_id' => $userId)), 'Phone'));
		$I->haveSitePrefUntilAfter('passkeys', 1);
		$I->loginAsMember('keptpassword', self::MEMBER_PASS);

		$this->postSettings($I, 'keptpassword', array('signature' => 'a new signature'));

		$body = $I->grabResponseBody();
		$I->assertStringContainsString(self::SAVED_MARKER, $body);
		$I->assertStringNotContainsString('passkey-password-notice', $body);
	}

	/**
	 * The email address is the account-recovery address, so a confirmation that
	 * saved the password but dropped the email change would be a quiet
	 * half-completion.
	 */
	public function aConfirmedEmailAndPasswordChangeAreBothSaved(AcceptanceTester $I)
	{
		$I->wantTo('Save an email and a password change together once confirmed');

		$userId = $this->haveMember($I, 'both');
		$I->loginAsMember('both', self::MEMBER_PASS);

		$this->postSettings($I, 'both', array(
			'email'     => 'both-new@example.test',
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));
		$this->confirmWith($I, self::MEMBER_PASS);

		$I->assertSame('both-new@example.test', $this->grabEmail($I, $userId));
		$I->assertTrue(password_verify(self::NEW_PASS, $this->grabHash($I, $userId)));
	}

	/**
	 * Getting the current password wrong saves nothing, and the member can type it
	 * again rather than starting the change over.
	 */
	public function aWrongCurrentPasswordSavesNothing(AcceptanceTester $I)
	{
		$I->wantTo('Save nothing when the confirmation carries the wrong password');

		$userId = $this->haveMember($I, 'wrongpass');
		$I->loginAsMember('wrongpass', self::MEMBER_PASS);
		$before = $this->grabHash($I, $userId);

		$this->postSettings($I, 'wrongpass', array(
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));
		list($action, $fields) = $this->confirmationForm($I);
		$fields['currentpassword'] = 'NotTheCurrentPassword!';
		$I->sendPostRequest($action, $fields);

		$I->assertSame($before, $this->grabHash($I, $userId), 'nothing was saved');

		$fields['currentpassword'] = self::MEMBER_PASS;
		$I->sendPostRequest($action, $fields);

		$I->assertTrue(password_verify(self::NEW_PASS, $this->grabHash($I, $userId)),
			'and the second attempt completes the change');
	}


	/**
	 * The confirmation says whether a password is right, as the sign-in form does, so guesses made there count towards the same ban.
	 */
	public function aWrongCurrentPasswordCountsAsAFailedLogin(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$this->haveMember($I, 'countedguess');
		$I->loginAsMember('countedguess', self::MEMBER_PASS);
		$failures = array('gen_type' => 'failed_login', 'gen_chardata' => 'User attempted to login with incorrect password ::: User name: countedguess');

		$this->postSettings($I, 'countedguess', array('email' => 'countedguess-new@example.test'));
		list($action, $fields) = $this->confirmationForm($I);
		$fields['currentpassword'] = 'NotTheCurrentPassword!';
		$I->sendPostRequest($action, $fields);
		$I->see('Incorrect Password');
		$I->dontSee("details don't match any registered user");
		$I->sendPostRequest($action, $fields);
		$I->seeNumRecords(2, 'e107_generic', $failures);

		$fields['currentpassword'] = '';
		$I->sendPostRequest($action, $fields);
		$I->see('Incorrect Password');
		$I->seeNumRecords(2, 'e107_generic', $failures);

		$fields['currentpassword'] = self::MEMBER_PASS;
		$I->sendPostRequest($action, $fields);
		$I->seeNumRecords(2, 'e107_generic', $failures);

		$I->updateInDatabase('e107_generic', array('gen_datestamp' => 1), $failures);
	}


	/**
	 * The confirmation page has nowhere to show a validation error, so a submission
	 * that has one is answered with the errors and saves nothing.
	 */
	public function anInvalidFieldIsReportedInsteadOfTheConfirmation(AcceptanceTester $I)
	{
		$I->wantTo('Report a validation error rather than ask to confirm a change that cannot be saved');

		$I->haveSitePrefUntilAfter('displayname_class', 253);
		$userId = $this->haveMember($I, 'baddata');
		$I->loginAsMember('baddata', self::MEMBER_PASS);
		$before = $this->grabHash($I, $userId);

		$this->postSettings($I, 'baddata', array(
			'username'  => 'x',
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));

		$body = $I->grabResponseBody();
		$I->assertStringNotContainsString('currentpassword', $body,
			'the confirmation form is not offered');
		$I->assertStringContainsString(self::TOO_SHORT_MARKER, $body,
			'the member is told what is wrong with the field');
		$I->assertStringNotContainsString(self::SAVED_MARKER, $body,
			'and is not told the settings were saved');
		$I->assertSame($before, $this->grabHash($I, $userId), 'and the password is untouched');
	}


	/**
	 * A password change the member walked away from must not be applied to some
	 * later confirmation. Both submissions here carry a second field as well, so
	 * both confirmations round-trip a payload of the same shape; nothing the
	 * confirmation form carries can be relied on to tell them apart.
	 */
	public function anAbandonedPasswordChangeIsNotAppliedToALaterConfirmation(AcceptanceTester $I)
	{
		$I->wantTo('Drop a password change the member abandoned at the confirmation');

		$userId = $this->haveMember($I, 'abandoned');
		$I->loginAsMember('abandoned', self::MEMBER_PASS);

		$this->postSettings($I, 'abandoned', array(
			'signature' => 'walked away from this one',
			'password1' => self::NEW_PASS,
			'password2' => self::NEW_PASS,
		));
		list($abandonedAction, $abandonedFields) = $this->confirmationForm($I);

		$this->postSettings($I, 'abandoned', array('email' => 'abandoned-new@example.test'));
		$this->confirmWith($I, self::MEMBER_PASS);

		$I->assertSame('abandoned-new@example.test', $this->grabEmail($I, $userId));
		$I->assertFalse(password_verify(self::NEW_PASS, $this->grabHash($I, $userId)),
			'the abandoned password did not ride in on the email confirmation');
		$I->assertTrue(password_verify(self::MEMBER_PASS, $this->grabHash($I, $userId)),
			'and the account still has the password it started with');

		// Now go back to the confirmation that was walked away from and submit it. The
		// change it was rendered for is gone, so it has to say so rather than report a
		// success that rehashes the password the account already has.
		$abandonedFields['currentpassword'] = self::MEMBER_PASS;
		$I->sendPostRequest($abandonedAction, $abandonedFields);

		$I->assertStringNotContainsString(self::SAVED_MARKER, $I->grabResponseBody(),
			'the stale confirmation is not reported as a successful update');
		$I->assertTrue(password_verify(self::MEMBER_PASS, $this->grabHash($I, $userId)),
			'and it still has the password it started with');
	}

	/**
	 * BC control. An email change on its own took the confirmation route before
	 * this fix and still does, and stage 2 must still re-derive the password
	 * hashes from the password it was given.
	 */
	public function aConfirmedEmailChangeStillCompletes(AcceptanceTester $I)
	{
		$I->wantTo('Still complete an email-only change through the confirmation form');

		$userId = $this->haveMember($I, 'emailonly');
		$I->loginAsMember('emailonly', self::MEMBER_PASS);

		$this->postSettings($I, 'emailonly', array('email' => 'emailonly-new@example.test'));
		$this->confirmWith($I, self::MEMBER_PASS);

		$I->assertSame('emailonly-new@example.test', $this->grabEmail($I, $userId));

		$I->loginAsMember('emailonly', self::MEMBER_PASS);
	}

	/**
	 * BC control. An administrator resetting somebody else's password does not
	 * know it, so the confirmation must not be asked of them.
	 */
	public function anAdministratorCanStillSetAnotherUsersPassword(AcceptanceTester $I)
	{
		$I->wantTo('Let an administrator set another account password without knowing it');

		$userId = $this->haveMember($I, 'adminset');

		$I->loginAsAdmin();
		$I->amOnPage('/usersettings.php?' . $userId);
		$I->seeInCurrentUrl('/e107_admin/users.php?mode=main&action=edit&id=' . $userId);
		$I->submitForm("//form[.//input[@name='user_loginname']]", array('user_password_' . $userId => self::ADMIN_SET_PASS), 'etrigger_submit');

		$I->assertTrue(password_verify(self::ADMIN_SET_PASS, $this->grabHash($I, $userId)),
			'the administrator-supplied password is the stored credential');
	}

	public function anAdministratorSettingTheirOwnPasswordIsStillAsked(AcceptanceTester $I)
	{
		$I->wantTo('Ask an administrator to confirm a password change to their own account');

		$I->loginAsAdmin();

		$adminId = $I->grabFromDatabase('e107_user', 'user_id', array('user_loginname' => 'admin'));
		$before  = $this->grabHash($I, $adminId);

		$this->postSettings($I, 'admin', array(
			'email'     => $this->grabEmail($I, $adminId),
			'password1' => self::ADMIN_SET_PASS,
			'password2' => self::ADMIN_SET_PASS,
		));

		$I->assertSame($before, $this->grabHash($I, $adminId), 'the stored password is untouched');
		$I->assertStringContainsString('currentpassword', $I->grabResponseBody(),
			'the confirmation form is rendered instead');
	}


	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $row columns to set differently
	 * @return int
	 */
	private function haveMember(AcceptanceTester $I, $name, array $row = array())
	{
		return $I->haveMember($name, self::MEMBER_PASS, $row + array(
			'user_name'     => self::MEMBER,
			'user_email'    => $name . '@example.test',
			'user_class'    => '',
		));
	}

	/**
	 * Post an ordinary settings update, carrying only the fields under test.
	 *
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $fields
	 */
	private function postSettings(AcceptanceTester $I, $name, array $fields)
	{
		$post = array(
			'email'          => $name . '@example.test',
			'hideemail'      => '1',
			'password1'      => '',
			'password2'      => '',
			'e-token'        => $this->grabToken($I, '/usersettings.php'),
			'updatesettings' => 'Update Settings',
		);

		$I->sendPostRequest('/usersettings.php', array_merge($post, $fields));
	}

	/**
	 * Read back the confirmation form the last response rendered: its own action, and
	 * the fields a browser would submit to it.
	 *
	 * @param AcceptanceTester $I
	 * @return array the action URL, then the fields
	 */
	private function confirmationForm(AcceptanceTester $I)
	{
		$form = $this->confirmationFormMarkup($I);

		$action = array();
		$I->assertNotEmpty(preg_match("#<form method='post' action='([^']*)'>#", $form, $action),
			'the confirmation form declares an action');

		$matches = array();
		preg_match_all("#<input type='hidden' name='([^']+)' value='([^']*)' />#", $form, $matches, PREG_SET_ORDER);

		$fields = array();
		foreach ($matches as $match)
		{
			$fields[$match[1]] = $match[2];
		}

		$I->assertArrayHasKey('e-token', $fields, 'the confirmation form carries an e-token');
		$fields['SaveValidatedInfo'] = '1';

		return array($action[1], $fields);
	}

	/**
	 * The whole <form> the confirmation was rendered into, so the caller submits exactly
	 * the fields it offered rather than a list of names fixed at the time of writing.
	 *
	 * @param AcceptanceTester $I
	 * @return string
	 */
	private function confirmationFormMarkup(AcceptanceTester $I)
	{
		$body = $I->grabResponseBody();

		$field = strpos($body, "name='currentpassword'");
		$I->assertNotFalse($field, 'the confirmation form is rendered');

		$open = strrpos((string) substr($body, 0, $field), "<form method='post'");
		$I->assertNotFalse($open, 'the current-password field sits inside a form');

		$close = strpos($body, '</form>', $open);
		$I->assertNotFalse($close, 'that form is closed');

		return (string) substr($body, $open, $close - $open);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $password
	 */
	private function confirmWith(AcceptanceTester $I, $password)
	{
		list($action, $fields) = $this->confirmationForm($I);
		$fields['currentpassword'] = $password;

		$I->sendPostRequest($action, $fields);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $path
	 * @return string
	 */
	private function grabToken(AcceptanceTester $I, $path)
	{
		$I->amOnPage($path);

		return $I->grabToken();
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $userId
	 * @return string
	 */
	private function grabHash(AcceptanceTester $I, $userId)
	{
		return $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $userId));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $userId
	 * @return string
	 */
	private function grabEmail(AcceptanceTester $I, $userId)
	{
		return $I->grabFromDatabase('e107_user', 'user_email', array('user_id' => $userId));
	}
}
