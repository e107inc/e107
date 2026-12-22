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
 * Members holding passkeys, seeded straight into the database and removed by the Db module after the test, for a Cest of either suite.
 */
trait MembersWithPasskeys
{
	/**
	 * A member with no password, joined an hour ago unless $row says otherwise, holding one passkey for each name in $passkeys.
	 *
	 * @param \Codeception\Actor $I
	 * @param string $name login name, display name and the local part of the address
	 * @param string[] $passkeys
	 * @param array $row columns to set differently
	 * @return int user_id
	 */
	private function haveMemberWithPasskeys(\Codeception\Actor $I, $name, array $passkeys, array $row = array())
	{
		$row = Rows::member($name, array_merge(array('user_join' => time() - 3600), $row));
		$id = $I->haveInDatabase('e107_user', $row);

		foreach($passkeys as $passkey)
		{
			$I->haveInDatabase('e107_passkey', Rows::passkey($id, $row['user_join'], $passkey));
		}

		return $id;
	}
}
