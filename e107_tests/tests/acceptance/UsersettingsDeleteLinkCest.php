<?php

/** Regression test: usersettings.php?del=<v> must not delete the signed-in account unless <v> is the account's real confirmation code. */
class UsersettingsDeleteLinkCest
{
	const MEMBER_PASS = 'Member1Pass!';
	const PHOTO_SESS = '-upload-ap_0000004_face.jpg';
	const REAL_CODE = 'AbfNV29gPW3_hQX4-JRY5cKSZ6dLT07eMU18fNV29gPW3_hQX4-JRY5cKSZ6dLT07eMU18fNV2Yz';

	/** A single space, which equals an empty user_sess under a PAD SPACE collation, must not delete the account. */
	public function aSpaceInTheLinkDoesNotDeleteTheAccount(AcceptanceTester $I)
	{
		$I->wantTo('Refuse an account deletion whose del value is a single space');
		$this->delLeavesTheAccountIntact($I, 'spacelink', '', '/usersettings.php?del=%20');
	}

	/** A member who uploaded a photo carries a guessable value in user_sess, and that value must not delete the account. */
	public function aPhotoValueInTheLinkDoesNotDeleteTheAccount(AcceptanceTester $I)
	{
		$I->wantTo('Refuse an account deletion whose del value is the member photo-upload value');
		$this->delLeavesTheAccountIntact($I, 'photolink', self::PHOTO_SESS, '/usersettings.php?del=' . rawurlencode(self::PHOTO_SESS));
	}

	/** The real confirmation code the email link carries still deletes the account, so the fix does not refuse every link. */
	public function theRealConfirmationCodeStillDeletesTheAccount(AcceptanceTester $I)
	{
		$I->wantTo('Still delete the account when the del value is the account confirmation code');

		$id = $this->haveSignedInMember($I, 'reallink', self::REAL_CODE);

		$I->amOnPage('/usersettings.php?del=' . self::REAL_CODE);

		$I->seeInDatabase('e107_user', array('user_id' => $id, 'user_ban' => 5));
		$I->dontSeeInDatabase('e107_user', array('user_id' => $id, 'user_name' => 'reallink'));
	}

	/** Sign $name in, fire $link as that member, and assert the four identity columns of the row are untouched. */
	private function delLeavesTheAccountIntact(AcceptanceTester $I, $name, $sess, $link)
	{
		$id = $this->haveSignedInMember($I, $name, $sess);

		$before = $this->snapshot($I, $id);
		$I->amOnPage($link);
		$after = $this->snapshot($I, $id);

		$I->assertSame($before, $after, 'the account row is untouched by the del link');
		$I->seeInDatabase('e107_user', array('user_id' => $id, 'user_name' => $name, 'user_ban' => 0));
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
