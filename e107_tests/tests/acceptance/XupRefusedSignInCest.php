<?php

/**
 * A provider sign-in signs in, announces and updates only the account the sign-in accepted, from that provider's profile, and leaves an account it refused a guest with its profile as it was.
 */
class XupRefusedSignInCest
{
	const ROUTE = '/index.php?route=system/xup/login&provider=';

	const PASSWORD = 'CorrectHorse1';

	const IDENTIFIER = 'e107tests_refused';

	const PROVIDER_NAME = 'e107tests provider name';

	const OTHER_PROVIDER_NAME = 'e107tests other provider name';

	const NOT_CONNECTED = 'User already exists but is not connected through this social login provider';

	const NOT_ACTIVATED = 'You have not activated your account';

	/** @var string */
	private $back;

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('social');
		$I->haveSocialLogin(array('Steam' => array(), 'PaypalOpenID' => array()));
		$I->haveSocialLoginPref('xup_login_update_username', 1);
		$this->back = $I->grabSiteUrl();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropSocialLogin();
		$I->dropPluginProbe();
	}

	public function aLinkedMemberInGoodStandingIsSignedInAndSynchronised(AcceptanceTester $I)
	{
		$id = $this->haveLinkedMember($I, 'xupactive', 'Steam', 0);

		$this->signInThrough($I, 'Steam');

		$I->assertSame(array('id' => $id, 'name' => self::PROVIDER_NAME), $I->grabSignedInMember());
		$I->assertSame(self::PROVIDER_NAME, $this->storedName($I, $id));
	}

	public function aLinkedMemberAwaitingVerificationStaysAGuest(AcceptanceTester $I)
	{
		$id = $this->haveLinkedMember($I, 'xupunverified', 'Steam', 2);

		$messages = $this->signInThrough($I, 'Steam');

		$I->assertSame(0, $this->signedInId($I));
		$I->assertSame('xupunverified', $this->storedName($I, $id));
		$I->assertNotFalse(strpos($messages, self::NOT_ACTIVATED), $messages);
		$I->assertFalse(strpos($messages, self::NOT_CONNECTED), 'A linked account is connected');
	}

	public function aBannedLinkedMemberStaysAGuest(AcceptanceTester $I)
	{
		$id = $this->haveLinkedMember($I, 'xupbanned', 'Steam', 1);

		$messages = $this->signInThrough($I, 'Steam');

		$I->assertSame(0, $this->signedInId($I));
		$I->assertSame('xupbanned', $this->storedName($I, $id));
		$I->assertFalse(strpos($messages, self::NOT_CONNECTED), 'A linked account is connected');
	}

	public function aLinkedMemberAPluginRefusesStaysAGuest(AcceptanceTester $I)
	{
		$id = $this->haveLinkedMember($I, 'xupvetoed', 'Steam', 0);
		$I->haveSignInsRefusedByAPlugin();

		$messages = $this->signInThrough($I, 'Steam');

		$I->assertSame(0, $this->signedInId($I));
		$I->assertSame('xupvetoed', $this->storedName($I, $id));
		$I->assertSame(0, $I->grabAnnouncedSocialSignIns());
		$I->assertFalse(strpos($messages, self::NOT_CONNECTED), 'A linked account is connected');
	}

	public function anAccountTheIdentityIsNotLinkedToIsToldSo(AcceptanceTester $I)
	{
		$I->haveMember('xupunlinked', self::PASSWORD, array('user_name' => self::PROVIDER_NAME));

		$messages = $this->signInThrough($I, 'Steam');

		$I->assertSame(0, $this->signedInId($I));
		$I->assertNotFalse(strpos($messages, self::NOT_CONNECTED), $messages);
	}

	public function anIdentityThatResemblesTheLinkedOneIsNotConnected(AcceptanceTester $I)
	{
		$this->haveLinkedMember($I, self::PROVIDER_NAME, 'Steam', 0);

		$messages = $this->signInThrough($I, 'Steam', '#'.self::IDENTIFIER);

		$I->assertSame(0, $this->signedInId($I));
		$I->assertNotFalse(strpos($messages, self::NOT_CONNECTED), $messages);
	}

	public function anIdentityThatResemblesALinkedOneMaySignUpAsItself(AcceptanceTester $I)
	{
		$id = $this->haveLinkedMember($I, 'xupresembled', 'Steam', 0);

		$this->signInThrough($I, 'Steam', strtoupper(self::IDENTIFIER), self::OTHER_PROVIDER_NAME);

		$member = $I->grabSignedInMember();
		$I->assertSame(self::OTHER_PROVIDER_NAME, $member['name']);
		$I->assertNotSame($id, $member['id']);
	}

	public function anotherConnectedProviderNeitherSignsInNorUpdatesItsAccount(AcceptanceTester $I)
	{
		$otherId = $this->haveLinkedMember($I, 'xupotherbanned', 'Steam', 1);
		$id = $this->haveLinkedMember($I, 'xupactive', 'PaypalOpenID', 0);
		$I->haveProviderConnected('Steam', self::IDENTIFIER, self::OTHER_PROVIDER_NAME);

		$this->signInThrough($I, 'PaypalOpenID');

		$I->assertSame(array('id' => $id, 'name' => self::PROVIDER_NAME), $I->grabSignedInMember());
		$I->assertSame('xupotherbanned', $this->storedName($I, $otherId));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param string $provider
	 * @param int $ban user_ban
	 * @return int user_id
	 */
	private function haveLinkedMember(AcceptanceTester $I, $name, $provider, $ban)
	{
		return $I->haveMember($name, self::PASSWORD, array(
			'user_xup' => $provider.'_'.self::IDENTIFIER,
			'user_ban' => $ban,
		));
	}

	/**
	 * Sign in as the site's own sign-in buttons send a visitor, naming a page to come back to.
	 *
	 * @param AcceptanceTester $I
	 * @param string $provider
	 * @param string $identifier
	 * @param string $displayName
	 * @return string the messages the sign-in left for that page
	 */
	private function signInThrough(AcceptanceTester $I, $provider, $identifier = self::IDENTIFIER, $displayName = self::PROVIDER_NAME)
	{
		$I->haveProviderConnected($provider, $identifier, $displayName);
		$I->stopFollowingRedirects();
		$I->amOnPage(self::ROUTE.$provider.'&back='.rawurlencode($this->back));
		$I->startFollowingRedirects();

		return $I->grabQueuedMessages();
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int
	 */
	private function signedInId(AcceptanceTester $I)
	{
		$member = $I->grabSignedInMember();

		return $member['id'];
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $id
	 * @return string
	 */
	private function storedName(AcceptanceTester $I, $id)
	{
		return (string) $I->grabFromDatabase('e107_user', 'user_name', array('user_id' => $id));
	}
}
