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
 * The passkey probe, the passkey and user_session tables the suites' site lacks, and a site that can use passkeys at the address the probe was asked at, for a Cest of either suite.
 */
trait PasskeyTables
{
	/** @var string[] the tables this test made */
	private $madeTables = array();

	/**
	 * Installs the probe at $probe and makes the passkey and user_session tables; {@see PasskeyTables::dropThePasskeyTables()} drops them.
	 *
	 * @param \Codeception\Actor $I
	 * @param string $probe the probe's path under the app root
	 * @return void
	 */
	private function haveThePasskeyTables(\Codeception\Actor $I, $probe)
	{
		$I->haveProbe($probe, PasskeyProbe::source(__CLASS__));
		$this->madeTables = $I->haveCoreTables(array('passkey', 'user_session'));
	}

	/**
	 * @param \Codeception\Actor $I
	 * @return void
	 */
	private function dropThePasskeyTables(\Codeception\Actor $I)
	{
		$I->dropCoreTables($this->madeTables);
		$this->madeTables = array();
	}

	/**
	 * Installs the probe at $probe and makes the tables as {@see PasskeyTables::haveThePasskeyTables()} does, then switches passkeys on with an https Site URL at the address the probe was asked at, until the test ends.
	 *
	 * @param \Codeception\Actor $I
	 * @param string $probe the probe's path under the app root
	 * @return void
	 */
	private function haveASiteThatCanUsePasskeysWithTheProbeAt(\Codeception\Actor $I, $probe)
	{
		$this->haveThePasskeyTables($I, $probe);
		$I->haveSitePrefUntilAfter('siteurl', $this->probedSiteUrl($I, 'https'));
		$I->haveSitePrefUntilAfter('passkeys', 1);
	}

	/**
	 * Opens $path to read the address it is at.
	 *
	 * @param \Codeception\Actor $I
	 * @param string $path below the site's address
	 * @return string $path below the folder the site is served from, as its pages write it
	 */
	private function addressOf(\Codeception\Actor $I, $path)
	{
		$I->amOnPage($path);

		return $I->grabFromCurrentUrl();
	}

	/**
	 * @param \Codeception\Actor $I
	 * @param int $userId
	 * @return int $userId, whose account now holds one passkey made for example.org and always asks for a passkey
	 */
	private function haveAnAccountThatAlwaysAsks(\Codeception\Actor $I, $userId)
	{
		$join = $I->grabFromDatabase('e107_user', 'user_join', array('user_id' => $userId));
		$I->haveInDatabase('e107_passkey', array('passkey_required' => 1) + Rows::passkey($userId, $join, 'Phone'));

		return (int) $userId;
	}

	/**
	 * @param \Codeception\Actor $I
	 * @param string $scheme
	 * @return string a Site URL with $scheme at the host the probe was asked at and the site's path below it
	 */
	private function probedSiteUrl(\Codeception\Actor $I, $scheme)
	{
		if(!preg_match('/^PROBE_OK address (\S+)$/m', $I->probe('act=address'), $address))
		{
			throw new \RuntimeException('The probe did not name its address.');
		}

		return $scheme.'://'.$address[1];
	}
}
