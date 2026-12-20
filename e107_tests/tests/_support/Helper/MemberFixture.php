<?php

namespace Helper;

/** Members the browser can log in as, and their sessions, seeded straight into the database and removed by the Db module after the test. */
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
		return $this->db()->haveInDatabase('e107_user', \Test\Rows::member($name, array_merge(array(
			'user_password'     => \Test\Password::hash($password),
			'user_join'         => time(),
			'user_lastvisit'    => time() - 86400,
			'user_currentvisit' => time() - 86400,
			'user_xup'          => '',
		), $row)));
	}

	/**
	 * @param int $userId
	 * @param string $fill the character its 32-character handle repeats
	 * @param int $started
	 * @param int $seen
	 * @return string the handle of the session seeded into e107_user_session
	 */
	public function haveAccountSession($userId, $fill, $started, $seen)
	{
		$handle = str_repeat($fill, 32);

		$this->db()->haveInDatabase('e107_user_session', array(
			'user_session_handle'  => $handle,
			'user_session_user'    => $userId,
			'user_session_started' => $started,
			'user_session_seen'    => $seen,
			'user_session_ip'      => '',
			'user_session_agent'   => '',
		));

		return $handle;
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
