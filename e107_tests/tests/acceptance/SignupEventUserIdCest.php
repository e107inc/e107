<?php

/**
 * The userpartial and userfull events a plugin hears carry the new account's user_id, and a signup gets the initial classes, beside the ones the member chose, at the stage the site sets.
 */
class SignupEventUserIdCest
{
	const PROBE_FILE = 'e107_tests_signup_event_probe.php';

	/** A plugin folder holding only the e_event.php listener this test writes. */
	const PLUGIN = 'e107tests_signup_event';

	const NAME = 'signupeventcest';

	const PASSWORD = 'signup-event-cest-password';

	/** CONTACT PEOPLE in the test site, a class that takes members. */
	const INITIAL_CLASS = '2';

	/** NEWSLETTER in the test site, the class the signup form offers every visitor. */
	const OFFERED_CLASS = '3';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->writeAppFile('e107_plugins/'.self::PLUGIN.'/e_event.php', $this->listenerSource());
		$I->haveSitePrefUntilAfter('e_event_list/'.self::PLUGIN, self::PLUGIN);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropSignedUpMember(self::NAME);
		$I->removeAppPath('e107_plugins/'.self::PLUGIN);
	}

	public function aSignupNeedingNoVerificationTellsListenersTheNewUserId(AcceptanceTester $I)
	{
		$I->haveSignupOpen(0);

		$I->signUpAs(self::NAME, self::PASSWORD);

		$I->assertSame(array('userfull' => $this->newUserId($I)), $this->heardUserIds($I));
	}

	public function aSignupAwaitingTheAdminTellsListenersTheNewUserId(AcceptanceTester $I)
	{
		$I->haveSignupOpen(2);

		$I->signUpAs(self::NAME, self::PASSWORD);

		$I->assertSame(array('userpartial' => $this->newUserId($I)), $this->heardUserIds($I));
	}

	public function aSignupNeedingNoVerificationKeepsTheChosenClassBesideTheInitialOne(AcceptanceTester $I)
	{
		$I->haveSignupOpen(0);
		$I->haveSitePrefUntilAfter('signup_option_class', 1);
		$I->haveSitePrefUntilAfter('initial_user_classes', self::INITIAL_CLASS);

		$I->signUpAs(self::NAME, self::PASSWORD);

		$this->seeClassesOfTheNewAccount($I);
	}

	public function aSignupAwaitingEmailVerificationGetsTheInitialClassWhenTheSiteGivesItAtSignup(AcceptanceTester $I)
	{
		$I->haveSignupOpen(1);
		$I->haveSitePrefUntilAfter('init_class_stage', 1);
		$I->haveSitePrefUntilAfter('signup_option_class', 1);
		$I->haveSitePrefUntilAfter('initial_user_classes', self::INITIAL_CLASS);

		$I->signUpAs(self::NAME, self::PASSWORD);

		$this->seeClassesOfTheNewAccount($I);
	}

	public function aSignupAwaitingEmailVerificationWaitsForItWhenTheSiteGivesTheInitialClassOnVerification(AcceptanceTester $I)
	{
		$I->haveSignupOpen(1);
		$I->haveSitePrefUntilAfter('init_class_stage', 2);
		$I->haveSitePrefUntilAfter('initial_user_classes', self::INITIAL_CLASS);

		$I->signUpAs(self::NAME, self::PASSWORD);

		$I->assertNotContains(self::INITIAL_CLASS, $this->classesOfTheNewAccount($I));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seeClassesOfTheNewAccount(AcceptanceTester $I)
	{
		$classes = $this->classesOfTheNewAccount($I);

		$I->assertContains(self::INITIAL_CLASS, $classes);
		$I->assertContains(self::OFFERED_CLASS, $classes);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string[]
	 */
	private function classesOfTheNewAccount(AcceptanceTester $I)
	{
		return explode(',', (string) $I->grabFromDatabase('e107_user', 'user_class', array('user_loginname' => self::NAME)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string
	 */
	private function newUserId(AcceptanceTester $I)
	{
		$id = (string) $I->grabFromDatabase('e107_user', 'user_id', array('user_loginname' => self::NAME));
		$I->assertNotEmpty($id, 'the signup must have created the account');

		return $id;
	}

	/**
	 * @param AcceptanceTester $I
	 * @return array event name => the user_id its data carried, '' for none
	 */
	private function heardUserIds(AcceptanceTester $I)
	{
		$heard = $I->grabProbeJson();

		return is_array($heard) ? $heard : array();
	}

	/**
	 * @return string
	 */
	private function listenerSource()
	{
		$class = self::PLUGIN.'_event';

		return <<<PHP
<?php

class $class
{
	public function config()
	{
		return array(
			array('name' => 'userfull', 'function' => 'heard'),
			array('name' => 'userpartial', 'function' => 'heard'),
		);
	}

	public function heard(\$data, \$event)
	{
		\$_SESSION['e107tests_signup_event'][\$event] = isset(\$data['user_id']) ? (string) \$data['user_id'] : '';
	}
}
PHP;
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
// Fixture for SignupEventUserIdCest.
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

echo "PROBE_OK\n".json_encode(isset($_SESSION['e107tests_signup_event']) ? $_SESSION['e107tests_signup_event'] : array());
PHP;
	}
}
