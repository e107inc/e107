<?php

/** A signature is stored only for a member signature_access covers, at signup as well as on usersettings.php, and at signup only while the form asks for one. */
class SignatureAccessCest
{
	const PASSWORD = 'Signature1Member!';

	const SIGNATURE = 'signature access probe';

	/** e_UC_MAINADMIN, a class no member below belongs to. */
	const MAIN_ADMINS = 250;

	/** e_UC_MEMBER */
	const MEMBERS = 253;

	/** @var int */
	private $userId;

	public function _before(AcceptanceTester $I)
	{
		$this->userId = $I->haveMember('signatureaccess', self::PASSWORD, array('user_join' => 1262304000));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aMemberTheClassLeavesOutSavesNoSignature(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signature_access', self::MAIN_ADMINS);

		$this->saveSignature($I);

		$this->seeSignature($I, '');
	}

	public function aMemberTheClassCoversSavesTheirSignature(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signature_access', self::MEMBERS);

		$this->saveSignature($I);

		$this->seeSignature($I, self::SIGNATURE);
	}

	public function signupStoresNoSignatureWhileItAsksForNone(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_option_signature', 0);

		$I->assertSame('', $this->signatureAfterSigningUpAs($I, 'signatureunasked'));
	}

	public function signupStoresNoSignatureForANewcomerTheClassLeavesOut(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_option_signature', 1);
		$I->haveSitePrefUntilAfter('signature_access', self::MAIN_ADMINS);

		$I->assertSame('', $this->signatureAfterSigningUpAs($I, 'signaturebarred'));
	}

	public function signupStoresTheSignatureOfANewcomerWhoStartsInTheClass(AcceptanceTester $I)
	{
		$I->haveUserClass(31, 'fixture_signers');
		$I->haveSitePrefUntilAfter('signup_option_signature', 1);
		$I->haveSitePrefUntilAfter('initial_user_classes', '31');
		$I->haveSitePrefUntilAfter('init_class_stage', 1);
		$I->haveSitePrefUntilAfter('user_new_period', 0);
		$I->haveSitePrefUntilAfter('signature_access', 31);

		$I->assertSame(self::SIGNATURE, $this->signatureAfterSigningUpAs($I, 'signaturestarter'));
		$I->assertSame('31', $I->grabFromDatabase('e107_user', 'user_class', array('user_loginname' => 'signaturestarter')));
	}

	public function signupStoresTheSignatureItAskedFor(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_option_signature', 1);

		$I->assertSame(self::SIGNATURE, $this->signatureAfterSigningUpAs($I, 'signatureasked'));
	}

	private function saveSignature(AcceptanceTester $I)
	{
		$I->loginAsMember('signatureaccess', self::PASSWORD);
		$I->saveUserSettings('signatureaccess@example.com', array('signature' => self::SIGNATURE));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $signature
	 */
	private function seeSignature(AcceptanceTester $I, $signature)
	{
		$I->assertSame($signature, $I->grabFromDatabase('e107_user', 'user_signature', array('user_id' => $this->userId)));
		$I->assertSame('0', (string) $I->grabFromDatabase('e107_user', 'user_hideemail', array('user_id' => $this->userId)),
			'the rest of the form was not saved, so the signature proves nothing');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name login name to sign up with
	 * @return string the signature stored for that member
	 */
	private function signatureAfterSigningUpAs(AcceptanceTester $I, $name)
	{
		$I->signUpOnOpenSite($name, self::PASSWORD, array('signature' => self::SIGNATURE));
		$I->seeInDatabase('e107_user', array('user_loginname' => $name));

		return $I->grabFromDatabase('e107_user', 'user_signature', array('user_loginname' => $name));
	}
}
