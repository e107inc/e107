<?php

/** Regression test: usersettings.php deletes the signed-in account only when its own confirmation code is posted back from the form the deletion link opens, and refuses every deletion where members may not delete their own accounts. */
class UsersettingsDeleteLinkCest
{
	const MEMBER_PASS = 'Member1Pass!';
	const PHOTO_SESS = '-upload-ap_0000004_face.jpg';
	const REAL_CODE = 'AbfNV29gPW3_hQX4-JRY5cKSZ6dLT07eMU18fNV29gPW3_hQX4-JRY5cKSZ6dLT07eMU18fNV2Yz';
	const REQUEST_SESS = 'disabled-request-sess-marker';
	const CONFIRM = array('delete_account_confirm' => 1);

	/** Let members delete their own accounts for every method; the disabled cases turn it off themselves. */
	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('del_accu', 1);
	}

	/** Put back every preference the method changed. */
	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	/** A single space, which equals an empty user_sess under a PAD SPACE collation, must not delete the account even when the confirmation it opens is posted back. */
	public function aSpaceInTheLinkDoesNotDeleteTheAccount(AcceptanceTester $I)
	{
		$I->wantTo('Refuse an account deletion whose confirmed del value is a single space');
		$this->accountSurvives($I, 'spacelink', '', '/usersettings.php?del=%20', self::CONFIRM);
	}

	/** A member who uploaded a photo carries a guessable value in user_sess, and that value must not delete the account even when the confirmation it opens is posted back. */
	public function aPhotoValueInTheLinkDoesNotDeleteTheAccount(AcceptanceTester $I)
	{
		$I->wantTo('Refuse an account deletion whose confirmed del value is the member photo-upload value');
		$this->accountSurvives($I, 'photolink', self::PHOTO_SESS, '/usersettings.php?del=' . rawurlencode(self::PHOTO_SESS), self::CONFIRM);
	}

	/** The real confirmation code the email link carries still deletes the account once the member confirms on the page it opens. */
	public function theRealConfirmationCodeStillDeletesTheAccount(AcceptanceTester $I)
	{
		$I->wantTo('Still delete the account when I confirm on the page my confirmation link opens');

		$id = $this->haveSignedInMember($I, 'reallink', self::REAL_CODE);

		$I->amOnPage('/usersettings.php?del=' . self::REAL_CODE);
		$I->click('#usersettings-delete-confirm button[name=delete_account_confirm]');

		$I->seeInDatabase('e107_user', array('user_id' => $id, 'user_ban' => 5));
		$I->dontSeeInDatabase('e107_user', array('user_id' => $id, 'user_name' => 'reallink'));
	}

	/** Opening the real deletion link but never confirming on the page it renders leaves the account intact. */
	public function aRealCodeGetWithoutConfirmationLeavesTheAccountIntact(AcceptanceTester $I)
	{
		$I->wantTo('Leave the account intact when its own deletion link is opened but never confirmed');
		$this->accountSurvives($I, 'getonly', self::REAL_CODE, '/usersettings.php?del=' . self::REAL_CODE);
	}

	/** With account removal turned off, even a confirmed deletion carrying a valid token and the real code is refused. */
	public function aDisabledSiteRefusesEvenAConfirmedDeletion(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a confirmed deletion when members may not delete their own accounts');

		$I->haveSitePrefUntilAfter('del_accu', 0);
		$this->accountSurvives($I, 'disabledlink', self::REAL_CODE, '/usersettings.php?del=' . self::REAL_CODE, self::CONFIRM);

		$I->see('members cannot delete their own accounts');
	}

	/** With account removal turned off, the removal request itself is refused on the server rather than arming a code. */
	public function aDisabledSiteRefusesTheRemovalRequest(AcceptanceTester $I)
	{
		$I->wantTo('Refuse the account-removal request itself when members may not delete their own accounts');

		$I->haveSitePrefUntilAfter('del_accu', 0);
		$id = $this->haveSignedInMember($I, 'disabledrequest', self::REQUEST_SESS);
		$sessBefore = $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $id));

		$this->postFromTheSettingsPage($I, '/usersettings.php', array('delete_account' => 1));

		$I->see('members cannot delete their own accounts');
		$I->assertSame($sessBefore, $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $id)),
			'the refused request does not arm a confirmation code');
	}

	/** Sign $name in, open $url as that member (posting $fields from the settings page when there are any), and assert the identity columns of the row are untouched. */
	private function accountSurvives(AcceptanceTester $I, $name, $sess, $url, array $fields = array())
	{
		$id = $this->haveSignedInMember($I, $name, $sess);
		$before = $this->snapshot($I, $id);

		if(empty($fields))
		{
			$I->amOnPage($url);
		}
		else
		{
			$this->postFromTheSettingsPage($I, $url, $fields);
		}

		$I->assertSame($before, $this->snapshot($I, $id), 'the account row is untouched');
		$I->seeInDatabase('e107_user', array('user_id' => $id, 'user_name' => $name, 'user_ban' => 0));
	}

	/** Post $fields to $url with the e-token the settings page hands this session, as one of its forms would. */
	private function postFromTheSettingsPage(AcceptanceTester $I, $url, array $fields)
	{
		$I->amOnPage('/usersettings.php');
		$I->sendPostRequest($url, $fields + array('e-token' => $I->grabToken()));
	}

	/** Seed a member with the given user_sess and an example.test address, sign it in, and return its user_id. */
	private function haveSignedInMember(AcceptanceTester $I, $name, $sess)
	{
		$id = $I->haveMember($name, self::MEMBER_PASS, array(
			'user_email' => $name . '@example.test',
			'user_sess'  => $sess,
		));

		$I->loginAsMember($name, self::MEMBER_PASS);

		return $id;
	}

	/** The four identity columns a deletion would rewrite. */
	private function snapshot(AcceptanceTester $I, $id)
	{
		return array(
			'user_name'      => $I->grabFromDatabase('e107_user', 'user_name', array('user_id' => $id)),
			'user_loginname' => $I->grabFromDatabase('e107_user', 'user_loginname', array('user_id' => $id)),
			'user_ban'       => $I->grabFromDatabase('e107_user', 'user_ban', array('user_id' => $id)),
			'user_password'  => $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id)),
		);
	}
}
