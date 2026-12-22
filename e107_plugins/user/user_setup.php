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
	/**
	 * @return bool true while an account its owner deleted before 1.0.2 still holds something of what {@see user_user::delete()} clears now, whatever the installed version
	 */
	public function upgrade_required()
	{
		return $this->ofDeletedAccounts(e107::getDb()->createQueryBuilder()->select('user_id')->from('user'))
			->where(function($left)
			{
				$left->where('user_xup', '!=', '')->orWhere('user_class', '!=', '')->orWhere('user_admin', '!=', 0)->orWhere('user_perms', '!=', '');
			})
			->count() > 0;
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
		$this->ofDeletedAccounts(e107::getDb()->createQueryBuilder()->update('user'))
			->set('user_xup', '')
			->set('user_class', '')
			->set('user_admin', 0)
			->set('user_perms', '')
			->execute();

		$us = e107::getUserSession();
		$password = $us->HashPassword($us->generateRandomString("#??????????#"), 'Deleted-Login');
		$this->ofDeletedAccounts(e107::getDb()->createQueryBuilder()->update('user'))
			->whereIn('user_ban', array(USER_EMAIL_BOUNCED, USER_BOUNCED_RESET, USER_TEMPORARY_ACCOUNT))
			->set('user_ban', USER_TEMPORARY_ACCOUNT)
			->set('user_email', '')
			->set('user_password', $password)
			->execute();
	}

	/**
	 * Goes by the login name delete() gives, because a bounced mail or an administrator may have changed the status since.
	 *
	 * @param \e107\Database\QueryBuilder $query
	 * @return \e107\Database\QueryBuilder
	 */
	private function ofDeletedAccounts($query)
	{
		return $query->whereLike('user_loginname', 'Deleted-Login-%')->where($query->raw("user_loginname = CONCAT('Deleted-Login-', user_id)"));
	}
}
