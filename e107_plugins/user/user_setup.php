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
	 * @return bool true while an account its owner deleted before 1.0.2 still holds its social login, whatever the installed version
	 */
	public function upgrade_required()
	{
		return $this->ofDeletedAccounts(e107::getDb()->createQueryBuilder()->select('user_id')->from('user'))
			->where('user_xup', '!=', '')
			->count() > 0;
	}

	/**
	 * Clear from accounts their owners deleted before 1.0.2 what {@see user_user::delete()} clears now, so that a new sign-up with the same social login is possible again.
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
	}

	/**
	 * @param \e107\Database\QueryBuilder $query
	 * @return \e107\Database\QueryBuilder
	 */
	private function ofDeletedAccounts($query)
	{
		return $query->where('user_ban', 5)->whereLike('user_loginname', 'Deleted-Login-%');
	}
}
