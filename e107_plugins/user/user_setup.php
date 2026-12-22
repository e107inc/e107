<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

if (!defined('e107_INIT')) { exit; }

class user_setup
{
	const DELETED_ACCOUNTS = "user_ban=5 AND user_loginname LIKE 'Deleted-Login-%'";

	/**
	 * @return bool true while an account its owner deleted before 1.0.2 still holds its social login, whatever the installed version
	 */
	public function upgrade_required()
	{
		return e107::getDb()->count('user', '(*)', "WHERE ".self::DELETED_ACCOUNTS." AND user_xup != ''") > 0;
	}

	/**
	 * Clear from accounts their owners deleted before 1.0.2 what {@see user_user::delete()} clears now, so that a new sign-up with the same social login is possible again.
	 *
	 * @param mixed $var unused
	 * @return void
	 */
	public function upgrade_post($var = null)
	{
		e107::getDb()->update('user', "user_xup='', user_class='', user_admin=0, user_perms='' WHERE ".self::DELETED_ACCOUNTS);
	}
}
