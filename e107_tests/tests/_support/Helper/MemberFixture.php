<?php

namespace Helper;

/** Members the browser can log in as, seeded straight into e107_user and removed by the Db module after the test. */
class MemberFixture extends AppFixture
{
	/**
	 * @param string $name login name, display name and the local part of the address
	 * @param string $password stored as a cheap bcrypt hash, which UserHandler reads as PASSWORD_E107_PHP
	 * @param array $row columns to set differently
	 * @return int user_id
	 */
	public function haveMember($name, $password, array $row = array())
	{
		return $this->db()->haveInDatabase('e107_user', array_merge(array(
			'user_name'         => $name,
			'user_loginname'    => $name,
			'user_login'        => $name,
			'user_password'     => \Test\Password::hash($password),
			'user_email'        => $name.'@example.com',
			'user_join'         => time(),
			'user_ban'          => 0,
			'user_lastvisit'    => time() - 86400,
			'user_currentvisit' => time() - 86400,
			'user_class'        => '253',
			'user_admin'        => 0,
			'user_perms'        => '',
			'user_prefs'        => '',
			'user_signature'    => '',
			'user_realm'        => '',
			'user_xup'          => '',
		), $row));
	}

	/**
	 * Seed an administrator with $perms whose password is its login name, and sign it into the admin area, past the re-authentication prompt.
	 *
	 * @param string $name login name and password
	 * @param string $perms user_perms
	 * @param array $row columns to set differently
	 * @return int user_id
	 */
	public function loginAsDelegatedAdmin($name, $perms, array $row = array())
	{
		$id = $this->haveMember($name, $name, array_merge(array(
			'user_join'  => 1262304000,
			'user_class' => '',
			'user_admin' => 1,
			'user_perms' => $perms,
		), $row));

		$this->getModule('\Helper\AdminLogin')->loginAsAdmin($name, $name);
		$this->browser()->dontSeeElement('input[name=authpass]');

		return $id;
	}

	/**
	 * Open signup to visitors for this test alone, with no flood or per-address limit and mail that goes nowhere; {@see ForumFixture::restoreSitePrefs()} puts the preferences back.
	 *
	 * @param int $verification user_reg_veri: 0 none, 1 by email, 2 by an admin
	 * @return void
	 */
	public function haveSignupOpen($verification)
	{
		$this->app()->resetFloodProtection();
		$prefs = $this->getModule('\Helper\ForumFixture');

		foreach(array('antiflood1' => 0, 'user_reg' => 1, 'user_reg_veri' => $verification, 'signup_maxip' => 1000, 'mailer' => 'sendmail', 'sendmail' => '/bin/false', 'mail_log_options' => '0,0') as $name => $value)
		{
			$prefs->haveSitePrefUntilAfter($name, $value);
		}
	}

	/**
	 * Sign up through the front-end form as a visitor of age; remove the account with {@see MemberFixture::dropSignedUpMember()}.
	 *
	 * @param string $name login name and the local part of the address
	 * @param string $password
	 * @return void
	 */
	public function signUpAs($name, $password)
	{
		$browser = $this->browser();
		$browser->amOnPage('/signup.php');
		$browser->selectOption('coppa', '1');
		$browser->click('newver');

		$browser->fillField('loginname', $name);
		$browser->fillField('email', $name.'@example.com');
		$browser->fillField('password1', $password);
		$browser->fillField('password2', $password);
		$browser->click('register');
	}

	/**
	 * @param string $name login name of an account {@see MemberFixture::signUpAs()} created
	 * @return void
	 */
	public function dropSignedUpMember($name)
	{
		$this->db()->_getDriver()->deleteQueryByCriteria('e107_user', array('user_loginname' => $name));
	}

	/**
	 * Log in through the front-end form from a fresh cookie jar, and prove it with {@see MemberFixture::seeSignedInAs()}.
	 *
	 * @param string $name login name
	 * @param string $password
	 * @return void
	 */
	public function loginAsMember($name, $password)
	{
		$this->app()->resetAllCookies();

		$browser = $this->browser();
		$browser->amOnPage('/login.php');
		$browser->fillField('username', $name);
		$browser->fillField('userpass', $password);
		$browser->click('userlogin');

		$this->seeSignedInAs($name);
	}

	/**
	 * Sign up a visitor on a site that takes the account at once: no verification, code, flood window or limit per address. {@see ForumFixture::restoreSitePrefs()} puts the preferences back; the account stays, since the site wrote it.
	 *
	 * @param string $name login name and the local part of the address
	 * @param string $password
	 * @param array $fields further form fields
	 * @return void
	 */
	public function signUpOnOpenSite($name, $password, array $fields = array())
	{
		foreach (array('user_reg' => 1, 'auth_method' => 'e107', 'user_reg_veri' => 0, 'signcode' => 0, 'use_coppa' => 0, 'antiflood1' => 0, 'signup_maxip' => 100) as $pref => $value)
		{
			$this->getModule('\Helper\ForumFixture')->haveSitePrefUntilAfter($pref, $value);
		}

		$this->app()->resetAllCookies();
		$this->browser()->amOnPage('/signup.php');
		$this->browser()->seeElement('input[name=loginname]');
		$this->app()->sendPostRequest('/signup.php', $fields + array(
			'loginname'     => $name,
			'email'         => $name.'@example.com',
			'email_confirm' => $name.'@example.com',
			'password1'     => $password,
			'password2'     => $password,
			'hideemail'     => '1',
			'e-token'       => $this->getModule('\Helper\AdminLogin')->grabToken(),
			'register'      => 'Register',
		));
	}

	/**
	 * Save the settings form as the member signed in, changing nothing but what $fields and $files say; user_hideemail becomes 0, which shows the save went through.
	 *
	 * @param string $email the member's stored address, since another one asks for the password first
	 * @param array $fields further form fields
	 * @param array $files as $_FILES would hold them, for {@see Acceptance::sendPostRequestWithFiles()}
	 * @return void
	 */
	public function saveUserSettings($email, array $fields = array(), array $files = array())
	{
		$this->browser()->amOnPage('/usersettings.php');
		$this->app()->sendPostRequestWithFiles('/usersettings.php', $fields + array(
			'email'          => $email,
			'hideemail'      => '0',
			'password1'      => '',
			'password2'      => '',
			'e-token'        => $this->getModule('\Helper\AdminLogin')->grabToken(),
			'updatesettings' => 'Update Settings',
		), $files);
	}

	/**
	 * Prove the browser holds a session ({@see SitelinkFixture::seeStillSignedIn()}) and that its account is $name.
	 *
	 * @param string $name login name
	 * @return void
	 */
	public function seeSignedInAs($name)
	{
		$this->getModule('\Helper\SitelinkFixture')->seeStillSignedIn();
		$this->browser()->seeInSource($name);
	}

	/**
	 * Sign in a visitor whose signature is empty while the signature is required and force_userupdate is on: a member seeded under the name given, or the administrator when none is.
	 *
	 * @param string|null $name
	 * @param string|null $password
	 * @return void
	 */
	public function amSignedInWithAnIncompleteProfile($name = null, $password = null)
	{
		$this->app()->resetAllCookies();

		$prefs = $this->getModule('\Helper\ForumFixture');
		$prefs->haveSitePrefUntilAfter('signup_option_signature', 2);
		$prefs->haveSitePrefUntilAfter('force_userupdate', 1);

		if($name === null)
		{
			$this->getModule('\Helper\AdminLogin')->loginAsAdmin();
		}
		else
		{
			$this->haveMember($name, $password);
			$this->loginAsMember($name, $password);
		}
	}
}
