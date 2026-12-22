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
	/** Goes by the login name delete() gives, because a bounced mail or an administrator may have changed the status since. */
	const DELETED_ACCOUNTS = "user_loginname LIKE 'Deleted-Login-%' AND user_loginname = CONCAT('Deleted-Login-', user_id)";

	/**
	 * @return bool true while an account its owner deleted before 1.0.2 still holds something of what {@see user_user::delete()} clears now, whatever the installed version
	 */
	public function upgrade_required()
	{
		return e107::getDb()->count('user', '(*)', "WHERE ".self::DELETED_ACCOUNTS." AND (user_xup != '' OR user_class != '' OR user_admin != 0 OR user_perms != '')") > 0;
	}

	/**
	 * Clear from accounts their owners deleted before 1.0.2 what {@see user_user::delete()} clears now, so that a new sign-up with the same social login is possible again.
	 *
	 * Closes them again too, except where an administrator set the status to active, banned or not activated.
	 *
	 * @param mixed $var unused
	 * @return void
	 */
	public function upgrade_post($var = null)
	{
		e107::getDb()->update('user', "user_xup='', user_class='', user_admin=0, user_perms='' WHERE ".self::DELETED_ACCOUNTS);

		$us = e107::getUserSession();
		$password = $us->HashPassword($us->generateRandomString("#??????????#"), 'Deleted-Login');
		e107::getDb()->update('user', "user_ban=".USER_TEMPORARY_ACCOUNT.", user_email='', user_password='".e107::getDb()->escape($password)."' WHERE ".self::DELETED_ACCOUNTS." AND user_ban IN (".implode(', ', array(USER_EMAIL_BOUNCED, USER_BOUNCED_RESET, USER_TEMPORARY_ACCOUNT)).")");
	}
}
