<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * What the passkey browser Cests share: the tables and the probe the suite's site lacks, a site that can use passkeys, an account with a passkey, signing out, the Security panel, the Users list's Remove passkeys, and the probe's counts.
 */
trait PasskeyBrowser
{
	use PasskeyTables;

	/** @var int[] the accounts this test added a passkey for */
	private $passkeyAccounts = array();

	/**
	 * Switches passkeys on, with the address the browser is on as the Site URL until the test ends.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function haveASiteThatCanUsePasskeys(\WebDriverTester $I)
	{
		$I->amOnPage('/');
		$I->haveSitePrefUntilAfter('siteurl', $this->origin($I).'/');
		$I->haveSitePrefUntilAfter('passkeys', 1);
	}

	/**
	 * @param \WebDriverTester $I
	 * @return string scheme, host and port of the page the browser is on
	 */
	private function origin(\WebDriverTester $I)
	{
		return (string) $I->executeJS('return location.origin;');
	}

	/**
	 * Fills the list's form to add a passkey and sends it.
	 *
	 * @param \WebDriverTester $I
	 * @param string $name
	 * @param string $password
	 * @return void
	 */
	private function addAPasskeyNamed(\WebDriverTester $I, $name, $password)
	{
		$I->fillField('#passkey-add input[name=passkey_name]', $name);
		$I->fillField('#passkey-add input[name=passkey_password]', $password);
		$I->click('#passkey-add button[type=submit]');
	}

	/**
	 * Makes a member named $name, signs them in and adds a passkey on their Passkeys page, a virtual authenticator answering.
	 *
	 * @param \WebDriverTester $I
	 * @param string $name
	 * @param array<string, mixed> $row more for the member's user row
	 * @return int the member's id
	 */
	private function amSignedInAsAMemberWithAPasskey(\WebDriverTester $I, $name, array $row = array())
	{
		$member = (int) $I->haveForumMember($name);
		$this->passkeyAccounts[] = $member;

		if(!empty($row))
		{
			$I->updateInDatabase('e107_user', $row, array('user_id' => $member));
		}

		$I->amSignedInAs($name);
		$I->haveVirtualAuthenticator();
		$this->addAPasskey($I, \Helper\ForumFixture::MEMBER_PASS);

		return $member;
	}

	/**
	 * Signs the suite's main administrator in and adds a passkey on their Passkeys page, a virtual authenticator answering.
	 *
	 * @param \WebDriverTester $I
	 * @return int the administrator's id
	 */
	private function amSignedInAsTheAdministratorWithAPasskey(\WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->haveVirtualAuthenticator();
		$this->passkeyAccounts[] = 1;
		$this->addAPasskey($I, \Helper\AdminLogin::ADMIN_PASS);

		return 1;
	}

	/**
	 * Removes the passkeys of each account this test added one for.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function forgetTheAddedPasskeys(\WebDriverTester $I)
	{
		foreach($this->passkeyAccounts as $account)
		{
			$I->probe('act=forget&user='.$account);
		}

		$this->passkeyAccounts = array();
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $password
	 * @return void
	 */
	private function addAPasskey(\WebDriverTester $I, $password)
	{
		$I->amOnPage(PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('#passkey-add', 10);
		$this->addAPasskeyNamed($I, 'Phone', $password);
		$I->waitForElement('.alert-success', 15);
		$I->see('Passkey Phone added.', '.alert-success');
		$I->see('Never', '.passkey-list');
	}

	/**
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function signOut(\WebDriverTester $I)
	{
		$I->amOnPage('/index.php?logout');
		$I->click('form button[type=submit]');
		$I->waitForJS('return location.search.indexOf("logout") === -1;', 10);
	}

	/**
	 * Opens Admin > Preferences on its Security panel, once the panel has finished sliding in.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function amOnTheSecurityPanel(\WebDriverTester $I)
	{
		$I->amOnPage('/e107_admin/prefs.php');
		$I->click("a.e-nav-pane[href='#core-prefs-security']");
		$I->waitForElementVisible('#core-prefs-security', 10);
		$I->waitForEffectsEnded('#core-prefs-security', 10);
	}

	/**
	 * Opens the member's row menu on the Users list the browser is on and chooses Remove passkeys, as an administrator would, which asks {@see RemovePasskeysText::question()}.
	 *
	 * @param \WebDriverTester $I
	 * @param int $member
	 * @return void
	 */
	private function chooseRemovePasskeys(\WebDriverTester $I, $member)
	{
		$item = 'li.user-action-removepasskeys a[data-action-user="'.$member.'"]';
		$I->click('#user-action-indicator-'.$member);
		$I->waitForElementVisible($item, 10);
		$I->click($item);
	}

	/**
	 * The page asks the authenticator as it loads, and the browser posts its answer.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function waitToLeaveTheSignInPage(\WebDriverTester $I)
	{
		$I->assertNotFalse(Poll::until(function () use ($I) { return strpos($I->grabFromCurrentUrl(), 'passkey') === false; }, 15), 'the browser left the sign-in page');
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $what 'count', 'used' or 'sessions'
	 * @param int $account
	 * @return int as the probe counts it
	 */
	private function probedCount(\WebDriverTester $I, $what, $account)
	{
		if(!preg_match('/^PROBE_OK '.$what.' (\d+)$/m', $I->probe('act='.$what.'&user='.$account), $count))
		{
			throw new \RuntimeException('The probe did not count '.$what.'.');
		}

		return (int) $count[1];
	}
}
