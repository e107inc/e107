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
 * A trigger that refuses to delete a passkey named {@see StuckPasskeyTrigger::PASSKEY_NAME}, for a test of a delete that fails.
 */
final class StuckPasskeyTrigger
{
	const PASSKEY_NAME = 'Stuck';

	/**
	 * @param string $trigger
	 * @param string $table the passkey table, prefix included
	 * @return string the CREATE TRIGGER statement, which needs MySQL 5.5 or MariaDB 5.5 for SIGNAL
	 */
	public static function createStatement($trigger, $table)
	{
		return 'CREATE TRIGGER `'.$trigger.'` BEFORE DELETE ON `'.$table."` FOR EACH ROW BEGIN IF OLD.passkey_name = '".self::PASSKEY_NAME."' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stuck'; END IF; END";
	}

	/**
	 * @param string $trigger
	 * @return string
	 */
	public static function dropStatement($trigger)
	{
		return 'DROP TRIGGER IF EXISTS `'.$trigger.'`';
	}
}
