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
 * The passkey probe, and the passkey and user_session tables the suites' site lacks, for a Cest of either suite.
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
}
