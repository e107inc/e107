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
 * What the passkey browser Cests share: the tables and the probe the suite's site lacks, a site that can use passkeys, the form that adds one, and the probe's counts.
 */
trait PasskeyBrowser
{
	use PasskeyTables;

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
